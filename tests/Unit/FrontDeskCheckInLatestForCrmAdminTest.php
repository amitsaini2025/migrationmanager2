<?php

namespace Tests\Unit;

use App\Models\FrontDeskCheckIn;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FrontDeskCheckInLatestForCrmAdminTest extends TestCase
{
    #[Test]
    public function latest_for_crm_admin_returns_newest_check_in_with_reason_or_notes(): void
    {
        $this->createSchema();

        FrontDeskCheckIn::query()->create([
            'lead_id' => 10,
            'visit_reason' => 'payment',
            'visit_notes' => 'Older note',
        ]);
        $latest = FrontDeskCheckIn::query()->create([
            'lead_id' => 10,
            'visit_reason' => 'general_enquiry',
            'visit_notes' => 'Latest note',
        ]);
        FrontDeskCheckIn::query()->create([
            'client_id' => 99,
            'visit_reason' => 'other',
            'visit_notes' => 'Different person',
        ]);

        $found = FrontDeskCheckIn::latestForCrmAdmin(10);

        $this->assertNotNull($found);
        $this->assertSame($latest->id, $found->id);
        $this->assertSame('General Enquiry', $found->visitReasonLabel());
        $this->assertSame('Latest note', $found->visit_notes);
        $this->assertNull(FrontDeskCheckIn::latestForCrmAdmin(0));
    }

    #[Test]
    public function visit_notes_for_checkin_logs_returns_only_linked_non_empty_notes(): void
    {
        $this->createSchema();

        FrontDeskCheckIn::query()->create([
            'visit_notes' => 'Older note',
            'metadata' => ['checkin_log_id' => 15, 'source' => 'public'],
        ]);
        FrontDeskCheckIn::query()->create([
            'visit_notes' => '  test check notes  ',
            'metadata' => ['checkin_log_id' => 15, 'source' => 'public'],
        ]);
        FrontDeskCheckIn::query()->create([
            'visit_notes' => '   ',
            'metadata' => ['checkin_log_id' => 16, 'source' => 'public'],
        ]);
        FrontDeskCheckIn::query()->create([
            'visit_notes' => 'Someone else',
            'metadata' => ['checkin_log_id' => 99, 'source' => 'public'],
        ]);

        $this->assertSame([], FrontDeskCheckIn::visitNotesForCheckinLogs([]));
        $this->assertSame(
            [15 => 'test check notes'],
            FrontDeskCheckIn::visitNotesForCheckinLogs([15, 16, 0])
        );
    }

    private function createSchema(): void
    {
        Schema::dropIfExists('front_desk_check_ins');
        Schema::create('front_desk_check_ins', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('phone_normalized')->nullable();
            $table->string('email')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
            $table->unsignedBigInteger('appointment_id')->nullable();
            $table->boolean('claimed_appointment')->nullable();
            $table->string('visit_reason')->nullable();
            $table->text('visit_notes')->nullable();
            $table->unsignedBigInteger('notified_staff_id')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }
}
