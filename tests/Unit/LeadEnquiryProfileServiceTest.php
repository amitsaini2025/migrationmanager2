<?php

namespace Tests\Unit;

use App\Services\LeadEnquiryProfileService;
use App\Support\LeadSources;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LeadEnquiryProfileServiceTest extends TestCase
{
    #[Test]
    public function detail_rules_include_migrate_enquiry_optional_fields(): void
    {
        $rules = LeadEnquiryProfileService::detailRules();

        foreach (['dob', 'marital_status', 'gender', 'address', 'city', 'address_line_1', 'address_suburb', 'address_state', 'address_postcode', 'address_country', 'current_visa', 'visa_expiry', 'qualification', 'qualification_name', 'qualification_type', 'qualification_date', 'occupation', 'has_job_experience', 'job_experience_years', 'ielts_passed', 'ielts_score', 'pte_passed', 'pte_score', 'source'] as $key) {
            $this->assertArrayHasKey($key, $rules);
        }

        $this->assertContains('required', $rules['dob']);
        $this->assertContains('required', $rules['marital_status']);
        $this->assertContains('required', $rules['gender']);
        $this->assertContains('required', $rules['source']);
        $this->assertContains('required_if:has_job_experience,yes', $rules['job_experience_years']);
        $this->assertContains('required_if:ielts_passed,yes', $rules['ielts_score']);
        $this->assertContains('required_if:pte_passed,yes', $rules['pte_score']);
        $this->assertSame(LeadSources::options(), LeadEnquiryProfileService::heardAboutOptions());
        $this->assertContains('Google Ads', LeadEnquiryProfileService::heardAboutOptions());
        $this->assertContains('Walk-in', LeadEnquiryProfileService::heardAboutOptions());
        $this->assertContains('Google', LeadEnquiryProfileService::acceptedSourceValues());
        $this->assertContains('Walk-In', LeadEnquiryProfileService::acceptedSourceValues());
    }

    #[Test]
    public function admin_attributes_map_city_and_dates(): void
    {
        $service = new LeadEnquiryProfileService;
        $attrs = $service->adminAttributesFromPayload([
            'dob' => '1990-05-01',
            'marital_status' => 'Single',
            'gender' => 'Female',
            'address' => '12 Example St',
            'city' => 'Melbourne, VIC',
            'source' => 'Google',
        ]);

        $this->assertSame('1990-05-01', $attrs['dob']);
        $this->assertSame('Single', $attrs['marital_status']);
        $this->assertSame('Female', $attrs['gender']);
        $this->assertSame('12 Example St', $attrs['address']);
        $this->assertSame('Melbourne, VIC', $attrs['city']);
        $this->assertSame('Google Ads', $attrs['source']);
        $this->assertSame('+61', $attrs['country_code']);
        $this->assertNull($attrs['country']);
    }

    #[Test]
    public function admin_attributes_fall_back_address_to_city_when_address_omitted(): void
    {
        $service = new LeadEnquiryProfileService;
        $attrs = $service->adminAttributesFromPayload([
            'city' => 'Melbourne, VIC',
        ]);

        $this->assertSame('Melbourne, VIC', $attrs['city']);
        $this->assertSame('Melbourne, VIC', $attrs['address']);
    }

    #[Test]
    public function suburb_and_state_from_city_splits_on_comma(): void
    {
        $service = new LeadEnquiryProfileService;

        $this->assertSame(
            ['suburb' => 'Melbourne', 'state' => 'VIC'],
            $service->suburbAndStateFromCity('Melbourne, VIC')
        );
        $this->assertSame(
            ['suburb' => 'Melbourne', 'state' => 'VIC'],
            $service->suburbAndStateFromCity('Melbourne, VIC, Australia')
        );
        $this->assertSame(
            ['suburb' => 'Melbourne', 'state' => null],
            $service->suburbAndStateFromCity('Melbourne')
        );
        $this->assertSame(
            ['suburb' => null, 'state' => null],
            $service->suburbAndStateFromCity('   ')
        );
    }

    #[Test]
    public function qual_state_from_type_maps_enquiry_type_to_status(): void
    {
        $service = new LeadEnquiryProfileService;

        $this->assertSame('completed', $service->qualStateFromType('completed'));
        $this->assertSame('enrolled', $service->qualStateFromType('pursuing'));
        $this->assertNull($service->qualStateFromType(null));
        $this->assertNull($service->qualStateFromType(''));
        $this->assertNull($service->qualStateFromType('withdrew'));
    }

    #[Test]
    public function crm_source_from_heard_about_maps_to_edit_dropdown_options(): void
    {
        $service = new LeadEnquiryProfileService;

        $this->assertSame('Google Ads', $service->crmSourceFromHeardAbout('Google'));
        $this->assertSame('WhatsApp', $service->crmSourceFromHeardAbout('Whatsapp'));
        $this->assertSame('Walk-in', $service->crmSourceFromHeardAbout('Walk-In'));
        $this->assertSame('Other', $service->crmSourceFromHeardAbout('Others'));
        $this->assertSame('Partner/Agent', $service->crmSourceFromHeardAbout('Agent'));
        $this->assertSame('Referral', $service->crmSourceFromHeardAbout('Friends & Relatives'));
        $this->assertSame('WhatsApp', $service->crmSourceFromHeardAbout('WhatsApp'));
        $this->assertSame('Google Ads', $service->crmSourceFromHeardAbout('Google Ads'));
        $this->assertNull($service->crmSourceFromHeardAbout(null));

        foreach (LeadEnquiryProfileService::heardAboutOptions() as $option) {
            $this->assertSame($option, $service->crmSourceFromHeardAbout($option));
        }

        foreach (array_keys(LeadEnquiryProfileService::heardAboutToCrmSourceMap()) as $legacy) {
            $mapped = $service->crmSourceFromHeardAbout($legacy);
            $this->assertNotNull($mapped);
            $this->assertTrue(
                LeadSources::isConfiguredOption($mapped),
                "Expected CRM Source option for legacy [{$legacy}], got [{$mapped}]"
            );
        }
    }
}
