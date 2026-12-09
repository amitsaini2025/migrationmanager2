<?php

namespace Tests\Unit\Services;

use App\Services\OfficeCheckInLeadWebhookService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class OfficeCheckInLeadWebhookServiceTest extends TestCase
{
    #[Test]
    public function phone_lookup_variants_treat_local_and_country_forms_as_the_same_number(): void
    {
        $expected = ['0406660960', '406660960', '61406660960'];
        sort($expected, SORT_STRING);

        foreach (['0406660960', '406660960', '61406660960'] as $phone) {
            $variants = OfficeCheckInLeadWebhookService::phoneLookupVariants($phone);
            sort($variants, SORT_STRING);

            $this->assertSame($expected, $variants);
        }
    }
}
