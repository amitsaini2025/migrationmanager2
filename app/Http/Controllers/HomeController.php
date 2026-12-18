<?php

namespace App\Http\Controllers;

use App\Services\BansalAppointmentSync\BansalApiClient;
use App\Support\BansalSchedulingServiceType;
use App\Support\CrmLocalAppointmentCalendar;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
// use App\Models\WebsiteSetting; // removed website settings dependency
// Website content models removed - tables dropped in migration 2025_12_23_180714
// Models deleted: Slider, OurService, Testimonial, HomeContent
// Tables dropped: sliders, our_services, testimonials, home_contents

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\View;

class HomeController extends Controller
{
    public function __construct(Request $request)
    {
        // Share safe defaults instead of WebsiteSetting
        $siteData = (object) [
            'phone' => env('APP_PHONE', ''),
            'ofc_timing' => env('APP_OFFICE_TIMING', ''),
            'email' => env('APP_EMAIL', ''),
            'logo' => env('APP_LOGO', 'logo.png'),
        ];
        View::share('siteData', $siteData);
    }

    public function sicaptcha(Request $request)
    {
        $code = $request->code;

        $im = imagecreatetruecolor(50, 24);
        $bg = imagecolorallocate($im, 37, 37, 37); // background color blue
        $fg = imagecolorallocate($im, 255, 241, 70); // text color white
        imagefill($im, 0, 0, $bg);
        imagestring($im, 5, 5, 5, $code, $fg);
        header('Cache-Control: no-cache, must-revalidate');
        header('Content-type: image/png');
        imagepng($im);
        // GdImage is freed when $im goes out of scope (imagedestroy() deprecated in PHP 8.4+)

    }

    public static function hextorgb($hexstring)
    {
        $integar = hexdec($hexstring);

        return ['red' => 0xFF & ($integar >> 0x10),
            'green' => 0xFF & ($integar >> 0x8),
            'blue' => 0xFF & $integar,
        ];
    }

    public function refresh_captcha()
    {
        $vals = [
            'img_path' => public_path().'/captcha/',
            'img_url' => asset('captcha'),
            'expiration' => 7200,
            'word_lenght' => 6,
            'font_size' => 15,
            'img_width' => '110',
            'img_height' => '40',
            'colors' => ['background' => [255, 175, 2], 'border' => [255, 175, 2],	'text' => [255, 255, 255],	'grid' => [255, 255, 255]],
        ];

        $cap = $this->create_captcha($vals);
        $captcha = $cap['image'];
        session()->put('captchaWord', $cap['word']);
        echo $cap['image'];
    }

    /**
     * Get date/time backend settings (office hours, duration, disabled days)
     * Returns appointment configuration for calendar initialization
     * Now uses external API: https://www.bansalimmigration.com.au/api/crm
     */
    public function getdatetimebackend(Request $request)
    {
        // Get new input parameters
        $id = $request->id; // 1=>consultation, 2=>paid-consultation, 3=>overseas-enquiry
        $enquiry_item = $request->enquiry_item; // 1=>permanent-residency, 2=>temporary-residency, etc.
        $inperson_address = $request->inperson_address; // 1=>Adelaide, 2=>melbourne
        $slot_overwrite = $request->slot_overwrite ?? 0; // 0 or 1

        Log::info('getdatetimebackend called', [
            'id' => $id,
            'enquiry_item' => $enquiry_item,
            'inperson_address' => $inperson_address,
            'slot_overwrite' => $slot_overwrite,
        ]);

        // Map id to specific_service
        $specific_service_map = [
            1 => 'consultation',
            2 => 'paid-consultation',
            3 => 'overseas-enquiry',
        ];
        $specific_service = $specific_service_map[$id] ?? 'consultation';

        // Map inperson_address to location
        $location_map = [
            1 => 'adelaide',
            2 => 'melbourne',
        ];
        $location = $location_map[$inperson_address] ?? 'adelaide';

        $service_type = BansalSchedulingServiceType::fromEnquiryItem($enquiry_item, $location);

        // Prepare request data for external API
        $requestData = [
            'specific_service' => $specific_service,
            'service_type' => $service_type,
            'location' => $location,
            'slot_overwrite' => $slot_overwrite,
            'include_crm_extra_slots' => 1,
        ];
        [$isPaid, $preferredLanguage] = BansalSchedulingServiceType::melbourneApiExtras(
            $request,
            $location,
            (int) ($id ?? 1)
        );
        if ($isPaid !== null) {
            $requestData['is_paid'] = $isPaid;
        }
        if ($preferredLanguage !== null) {
            $requestData['preferred_language'] = $preferredLanguage;
        }

        try {
            // Get API configuration
            $baseUrl = 'https://www.bansalimmigration.com.au/api/crm';
            $apiToken = config('services.bansal_api.token');
            $timeout = config('services.bansal_api.timeout', 30);

            if (empty($apiToken)) {
                Log::error('Bansal API token not configured');

                return $this->crmCalendarFallback($id, $location, $slot_overwrite);
            }

            // Make API call to external Bansal API
            $response = Http::timeout($timeout)
                ->withToken($apiToken)
                ->acceptJson()
                ->post("{$baseUrl}/appointments/get-datetime-backend", $requestData);

            $data = $response->json();
            $websiteRejectedCalendar = $response->failed()
                || ! is_array($data)
                || (array_key_exists('success', $data) && ! $data['success']);

            if ($websiteRejectedCalendar) {
                Log::error('Bansal API get-datetime-backend Error', [
                    'method' => 'getdatetimebackend',
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'request_data' => $requestData,
                ]);

                return $this->crmCalendarFallback($id, $location, $slot_overwrite);
            }

            if (! isset($data['disabledatesarray']) && isset($data['disableddatesarray'])) {
                $data['disabledatesarray'] = $data['disableddatesarray'];
            }

            // Return the response from external API
            return json_encode($data);

        } catch (RequestException $e) {
            $response = $e->response;
            $responseBody = $response?->json();
            $message = null;

            if (is_array($responseBody)) {
                $message = $responseBody['message']
                    ?? ($responseBody['error']['message'] ?? null);
            }

            $message = $message ?: $response?->body() ?: $e->getMessage();

            Log::error('Bansal API get-datetime-backend Request Error', [
                'method' => 'getdatetimebackend',
                'message' => $message,
                'request_data' => $requestData,
                'exception' => $e->getMessage(),
            ]);

            return $this->crmCalendarFallback($id, $location, $slot_overwrite);
        } catch (\Exception $e) {
            Log::error('Bansal API get-datetime-backend Exception', [
                'method' => 'getdatetimebackend',
                'message' => $e->getMessage(),
                'request_data' => $requestData,
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->crmCalendarFallback($id, $location, $slot_overwrite);
        }
    }

    /**
     * Get disabled date/time slots for selected date
     * Now uses external API: https://www.bansalimmigration.com.au/api/crm
     */
    public function getdisableddatetime(Request $request)
    {
        // Get input parameters
        $service_id = $request->service_id; // 1=>consultation, 2=>paid-consultation, 3=>overseas-enquiry
        $enquiry_item = $request->enquiry_item; // 1=>permanent-residency, 2=>temporary-residency, etc.
        $inperson_address = $request->inperson_address; // 1=>Adelaide, 2=>melbourne
        $sel_date = $request->sel_date; // Date in dd/mm/yyyy format
        $slot_overwrite = $request->slot_overwrite ?? 0; // 0 or 1

        Log::info('getdisableddatetime called', [
            'service_id' => $service_id,
            'enquiry_item' => $enquiry_item,
            'inperson_address' => $inperson_address,
            'sel_date' => $sel_date,
            'slot_overwrite' => $slot_overwrite,
        ]);

        // Map service_id to specific_service
        $specific_service_map = [
            1 => 'consultation',
            2 => 'paid-consultation',
            3 => 'overseas-enquiry',
        ];
        $specific_service = $specific_service_map[$service_id] ?? 'consultation';

        // Map inperson_address to location
        $location_map = [
            1 => 'adelaide',
            2 => 'melbourne',
        ];
        $location = $location_map[$inperson_address] ?? 'adelaide';

        $service_type = BansalSchedulingServiceType::fromEnquiryItem($enquiry_item, $location);

        [$isPaid, $preferredLanguage] = BansalSchedulingServiceType::melbourneApiExtras(
            $request,
            $location,
            (int) ($service_id ?? 1)
        );

        try {
            // Use BansalApiClient to call the website API
            $apiClient = new BansalApiClient;
            // Extra CRM slots come from get-datetime-backend end_time. Do not send
            // include_crm_extra_slots here: the Bansal API puts those times in
            // disabledtimeslotes, and the CRM UI hides anything in that list.
            $response = $apiClient->getDisabledDateTime(
                $specific_service,
                $service_type,
                $location,
                $sel_date,
                $slot_overwrite,
                $isPaid,
                $preferredLanguage
            );

            // Return the response from external API
            return json_encode($response);

        } catch (\Exception $e) {
            Log::error('Bansal API get-disabled-datetime Exception', [
                'method' => 'getdisableddatetime',
                'message' => $e->getMessage(),
                'service_id' => $service_id,
                'enquiry_item' => $enquiry_item,
                'inperson_address' => $inperson_address,
                'sel_date' => $sel_date,
                'slot_overwrite' => $slot_overwrite,
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->crmDisabledTimesFallback($service_id, $location, $sel_date, $slot_overwrite);
        }
    }

    private function crmCalendarFallback(mixed $serviceId, string $location, mixed $slotOverwrite): string
    {
        Log::warning('Using CRM appointment calendar because the Bansal website is unavailable', [
            'service_id' => $serviceId,
            'location' => $location,
        ]);

        return json_encode(CrmLocalAppointmentCalendar::whenWebsiteUnavailable(
            (int) ($serviceId ?? 1),
            $location,
            (int) $slotOverwrite === 1
        ));
    }

    private function crmDisabledTimesFallback(mixed $serviceId, string $location, mixed $selectedDate, mixed $slotOverwrite): string
    {
        Log::warning('Using CRM appointment times because the Bansal website is unavailable', [
            'service_id' => $serviceId,
            'location' => $location,
            'sel_date' => $selectedDate,
        ]);

        return json_encode(CrmLocalAppointmentCalendar::timesWhenWebsiteUnavailable(
            (int) ($serviceId ?? 1),
            $location,
            (string) ($selectedDate ?? ''),
            (int) $slotOverwrite === 1
        ));
    }
}
