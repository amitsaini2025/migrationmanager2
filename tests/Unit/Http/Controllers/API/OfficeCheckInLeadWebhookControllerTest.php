<?php

namespace Tests\Unit\Http\Controllers\API;

use App\Http\Controllers\API\OfficeCheckInLeadWebhookController;
use App\Services\OfficeCheckInLeadWebhookService;
use Illuminate\Http\Request;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OfficeCheckInLeadWebhookControllerTest extends TestCase
{
    #[Test]
    public function it_rejects_a_request_when_the_token_is_not_configured(): void
    {
        config(['services.office_checkin_lead_webhook.token' => '']);

        $leads = Mockery::mock(OfficeCheckInLeadWebhookService::class);
        $leads->shouldNotReceive('receive');

        $controller = new OfficeCheckInLeadWebhookController($leads);
        $request = Request::create('/api/webhooks/bansalcrm/leads', 'POST', $this->payload());
        $request->headers->set('Authorization', 'Bearer anything');

        $response = $controller($request);

        $this->assertSame(401, $response->getStatusCode());
    }

    #[Test]
    public function it_rejects_a_request_with_the_wrong_token(): void
    {
        config(['services.office_checkin_lead_webhook.token' => 'expected-token']);

        $leads = Mockery::mock(OfficeCheckInLeadWebhookService::class);
        $leads->shouldNotReceive('receive');

        $controller = new OfficeCheckInLeadWebhookController($leads);
        $request = Request::create('/api/webhooks/bansalcrm/leads', 'POST', $this->payload());
        $request->headers->set('Authorization', 'Bearer wrong-token');

        $response = $controller($request);

        $this->assertSame(401, $response->getStatusCode());
    }

    #[Test]
    public function it_creates_a_lead_when_the_token_matches_and_the_person_is_new(): void
    {
        config(['services.office_checkin_lead_webhook.token' => 'expected-token']);

        $leads = Mockery::mock(OfficeCheckInLeadWebhookService::class);
        $leads->shouldReceive('receive')
            ->once()
            ->with(Mockery::on(function (array $payload): bool {
                return $payload['email'] === 'ada@example.com'
                    && $payload['phone'] === '0412345678';
            }))
            ->andReturn([
                'created' => true,
                'reason' => null,
            ]);

        $controller = new OfficeCheckInLeadWebhookController($leads);
        $request = Request::create('/api/webhooks/bansalcrm/leads', 'POST', $this->payload());
        $request->headers->set('Authorization', 'Bearer expected-token');

        $response = $controller($request);

        $this->assertSame(201, $response->getStatusCode());
        $this->assertTrue($response->getData(true)['created']);
    }

    #[Test]
    public function it_skips_insert_when_the_phone_or_email_already_exists(): void
    {
        config(['services.office_checkin_lead_webhook.token' => 'expected-token']);

        $leads = Mockery::mock(OfficeCheckInLeadWebhookService::class);
        $leads->shouldReceive('receive')
            ->once()
            ->andReturn([
                'created' => false,
                'reason' => 'exists',
            ]);

        $controller = new OfficeCheckInLeadWebhookController($leads);
        $request = Request::create('/api/webhooks/bansalcrm/leads', 'POST', $this->payload());
        $request->headers->set('X-Webhook-Token', 'expected-token');

        $response = $controller($request);
        $body = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($body['success']);
        $this->assertFalse($body['created']);
        $this->assertSame('exists', $body['reason']);
    }

    /**
     * @return array<string, string>
     */
    private function payload(): array
    {
        return [
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'phone' => '0412345678',
            'email' => 'ada@example.com',
        ];
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
