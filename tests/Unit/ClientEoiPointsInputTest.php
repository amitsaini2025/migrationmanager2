<?php

namespace Tests\Unit;

use App\Models\ClientEoiPointsInput;
use Carbon\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientEoiPointsInputTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-31');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function skilled_from_accepts_client_edit_and_iso_dates(): void
    {
        $this->assertNull(ClientEoiPointsInput::parseSkilledFrom(''));
        $this->assertSame('2026-12-22', ClientEoiPointsInput::parseSkilledFrom('22/12/2026'));
        $this->assertSame('2026-01-05', ClientEoiPointsInput::parseSkilledFrom('5/1/2026'));
        $this->assertSame('2026-12-22', ClientEoiPointsInput::parseSkilledFrom('2026-12-22'));
    }

    #[Test]
    public function skilled_from_rejects_invalid_and_future_dates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ClientEoiPointsInput::parseSkilledFrom('32/12/2026');
    }

    #[Test]
    public function skilled_from_rejects_a_future_date(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The skilled from date cannot be in the future.');
        ClientEoiPointsInput::parseSkilledFrom('01/01/2027');
    }
}
