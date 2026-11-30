<?php

namespace Tests\Unit;

use App\Services\AddressAutocompleteService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AddressAutocompleteServiceTest extends TestCase
{
    #[Test]
    public function map_place_result_builds_client_address_fields(): void
    {
        $service = new AddressAutocompleteService;

        $mapped = $service->mapPlaceResultToAddressFields([
            'formatted_address' => '123 Main St, Sydney NSW 2000, Australia',
            'address_components' => [
                ['long_name' => '123', 'short_name' => '123', 'types' => ['street_number']],
                ['long_name' => 'Main Street', 'short_name' => 'Main St', 'types' => ['route']],
                ['long_name' => 'Sydney', 'short_name' => 'Sydney', 'types' => ['locality', 'political']],
                ['long_name' => 'New South Wales', 'short_name' => 'NSW', 'types' => ['administrative_area_level_1', 'political']],
                ['long_name' => '2000', 'short_name' => '2000', 'types' => ['postal_code']],
                ['long_name' => 'Australia', 'short_name' => 'AU', 'types' => ['country', 'political']],
            ],
        ]);

        $this->assertSame('123 Main Street', $mapped['address_line_1']);
        $this->assertSame('Sydney', $mapped['suburb']);
        $this->assertSame('NSW', $mapped['state']);
        $this->assertSame('2000', $mapped['zip']);
        $this->assertSame('Australia', $mapped['country']);
        $this->assertStringContainsString('123 Main Street', $mapped['address']);
    }

    #[Test]
    public function map_place_result_supports_unit_numbers(): void
    {
        $service = new AddressAutocompleteService;

        $mapped = $service->mapPlaceResultToAddressFields([
            'formatted_address' => '5/123 Main St, Sydney NSW 2000, Australia',
            'address_components' => [
                ['long_name' => '5', 'short_name' => '5', 'types' => ['subpremise']],
                ['long_name' => '123', 'short_name' => '123', 'types' => ['street_number']],
                ['long_name' => 'Main Street', 'short_name' => 'Main St', 'types' => ['route']],
                ['long_name' => 'Sydney', 'short_name' => 'Sydney', 'types' => ['locality']],
                ['long_name' => 'NSW', 'short_name' => 'NSW', 'types' => ['administrative_area_level_1']],
                ['long_name' => '2000', 'short_name' => '2000', 'types' => ['postal_code']],
                ['long_name' => 'Australia', 'short_name' => 'AU', 'types' => ['country']],
            ],
        ]);

        $this->assertSame('5/123 Main Street', $mapped['address_line_1']);
    }
}
