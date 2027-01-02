<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Services\OfficeCheckInLeadWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class OfficeCheckInLeadWebhookController extends Controller
{
    public function __construct(
        protected OfficeCheckInLeadWebhookService $leads
    ) {}

    /**
     * Create one lead from the Bansal CRM office check-in form.
     * POST /api/webhooks/bansalcrm/leads
     */
    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->authorizeRequest($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 401);
        }

        $payload = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'phone' => 'required|string|max:50',
            'email' => 'required|string|max:255',
            'dob' => 'nullable|date',
            'gender' => 'nullable|string|max:50',
            'marital_status' => 'nullable|string|max:100',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:255',
            'state' => 'nullable|string|max:255',
            'country' => 'nullable|string|max:255',
            'source' => 'nullable|string|max:255',
            'visa_type' => 'nullable|string|max:255',
            'visa_expiry' => 'nullable|date',
            'qualification' => 'nullable|string|max:255',
            'qualification_field' => 'nullable|string|max:130',
            'qualification_type' => 'nullable|string|max:20',
            'qualification_date' => 'nullable|date',
            'comments_note' => 'nullable|string|max:5000',
            'office_id' => 'nullable|integer',
            'office' => 'nullable|string|max:50',
            'location' => 'nullable|string|max:50',
            'branch' => 'nullable|string|max:50',
        ]);

        try {
            $result = $this->leads->receive($payload);

            return response()->json([
                'success' => true,
                'created' => $result['created'],
                'reason' => $result['reason'],
            ], $result['created'] ? 201 : 200);
        } catch (Throwable $e) {
            Log::error('Office check-in lead webhook failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Sync failed',
            ], 500);
        }
    }

    protected function authorizeRequest(Request $request): bool
    {
        $token = config('services.office_checkin_lead_webhook.token');

        if ($token === null || $token === '') {
            Log::warning('Office check-in lead webhook rejected: OFFICE_CHECKIN_LEAD_WEBHOOK_TOKEN not configured');

            return false;
        }

        $provided = $request->bearerToken()
            ?? $request->header('X-Webhook-Token')
            ?? $request->query('token');

        return is_string($provided) && hash_equals((string) $token, $provided);
    }
}
