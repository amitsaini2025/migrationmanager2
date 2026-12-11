<?php

namespace Tests\Unit\Services\Sms;

use App\Services\Sms\CellcastProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

class CellcastPhoneFormatTest extends TestCase
{
    private CellcastProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.cellcast.api_key' => 'test-key',
            'services.cellcast.base_url' => 'https://cellcast.test/api',
            'services.cellcast.timeout' => 5,
            'services.cellcast.sender_id' => 'BANSAL',
        ]);

        $this->provider = new CellcastProvider;
    }

    #[Test]
    public function a_plus_61_number_with_a_trunk_zero_is_sent_without_that_zero(): void
    {
        Http::fake([
            'https://cellcast.test/api/send-sms' => Http::response([
                'meta' => ['code' => 200, 'status' => 'SUCCESS'],
                'msg' => 'Queued',
                'data' => [],
            ], 200),
        ]);

        $result = $this->provider->sendSms('+610420505924', 'Hello');

        $this->assertTrue($result['success']);
        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://cellcast.test/api/send-sms'
                && $request['numbers'] === ['+61420505924'];
        });
    }

    #[Test]
    public function a_correct_australian_mobile_is_sent_unchanged(): void
    {
        Http::fake([
            'https://cellcast.test/api/send-sms' => Http::response([
                'meta' => ['code' => 200, 'status' => 'SUCCESS'],
                'msg' => 'Queued',
                'data' => [],
            ], 200),
        ]);

        $result = $this->provider->sendSms('+61420505924', 'Hello');

        $this->assertTrue($result['success']);
        Http::assertSent(function (Request $request) {
            return $request['numbers'] === ['+61420505924'];
        });
    }

    #[Test]
    public function a_non_australian_number_is_sent_unchanged(): void
    {
        Http::fake([
            'https://cellcast.test/api/send-sms' => Http::response([
                'meta' => ['code' => 200, 'status' => 'SUCCESS'],
                'msg' => 'Queued',
                'data' => [],
            ], 200),
        ]);

        $result = $this->provider->sendSms('+14155552671', 'Hello');

        $this->assertTrue($result['success']);
        Http::assertSent(function (Request $request) {
            return $request['numbers'] === ['+14155552671'];
        });
    }

    #[Test]
    public function a_local_mobile_is_still_rejected_before_send(): void
    {
        Http::fake();

        $result = $this->provider->sendSms('0420505924', 'Hello');

        $this->assertFalse($result['success']);
        $this->assertSame('Invalid phone number format', $result['message']);
        Http::assertNothingSent();
    }

    #[Test]
    public function formatting_only_strips_one_australian_trunk_zero(): void
    {
        $this->assertSame('+61420505924', $this->format('+610420505924'));
        $this->assertSame('+61420505924', $this->format('+61 0420 505 924'));
        $this->assertSame('+61420505924', $this->format('610420505924'));
        $this->assertSame('+61420505924', $this->format('+61420505924'));
        $this->assertSame('+61420505924', $this->format('0420505924'));
        $this->assertSame('+61298765432', $this->format('+610298765432'));
        $this->assertSame('+14155552671', $this->format('+14155552671'));
        $this->assertSame('+447911123456', $this->format('+447911123456'));
        $this->assertSame('+6104205059241', $this->format('+6104205059241'));
    }

    private function format(string $phone): string
    {
        $method = new ReflectionMethod(CellcastProvider::class, 'formatPhoneNumber');
        $method->setAccessible(true);

        return $method->invoke($this->provider, $phone);
    }
}
