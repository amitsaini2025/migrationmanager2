<?php

namespace Tests\Unit;

use App\Http\Controllers\Controller;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class TimeElapsedStringTest extends TestCase
{
    public function test_returns_just_now_for_the_current_timestamp(): void
    {
        $now = (new DateTimeImmutable)->format('Y-m-d H:i:s');

        $this->assertContains(Controller::time_elapsed_string($now), ['just now', '1 second ago']);
    }

    public function test_uses_singular_label_for_one_hour(): void
    {
        $datetime = (new DateTimeImmutable)->modify('-1 hour')->format('Y-m-d H:i:s');

        $this->assertSame('1 hour ago', Controller::time_elapsed_string($datetime));
    }

    public function test_uses_plural_label_for_two_hours(): void
    {
        $datetime = (new DateTimeImmutable)->modify('-2 hours')->format('Y-m-d H:i:s');

        $this->assertSame('2 hours ago', Controller::time_elapsed_string($datetime));
    }

    public function test_full_output_skips_empty_units(): void
    {
        $datetime = (new DateTimeImmutable)->modify('-2 hours')->format('Y-m-d H:i:s');

        $result = Controller::time_elapsed_string($datetime, true);

        $this->assertStringStartsWith('2 hours', $result);
        $this->assertStringEndsWith(' ago', $result);
        $this->assertStringNotContainsString('0 year', $result);
        $this->assertStringNotContainsString('0 month', $result);
        $this->assertStringNotContainsString('0 week', $result);
        $this->assertStringNotContainsString('0 day', $result);
    }
}
