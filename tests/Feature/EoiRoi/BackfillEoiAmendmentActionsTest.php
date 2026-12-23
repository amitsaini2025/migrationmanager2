<?php

namespace Tests\Feature\EoiRoi;

use App\Events\NotificationCountUpdated;
use App\Models\Admin;
use App\Models\ClientEoiReference;
use App\Models\ClientMatter;
use App\Models\Note;
use App\Models\Notification;
use App\Models\Staff;
use App\Services\EoiClientConfirmationNotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BackfillEoiAmendmentActionsTest extends TestCase
{
    protected Admin $client;

    protected Staff $verifier;

    protected Staff $personAssisting;

    protected ClientEoiReference $eoi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createEoiSchema();

        Event::fake([NotificationCountUpdated::class]);

        $this->client = Admin::factory()->create([
            'type' => 'client',
            'first_name' => 'John',
            'last_name' => 'Son',
        ]);

        $this->verifier = Staff::create([
            'first_name' => 'Verifier',
            'last_name' => 'Staff',
            'email' => 'verifier-backfill@test.com',
            'password' => Hash::make('password'),
            'status' => 1,
        ]);

        $this->personAssisting = Staff::create([
            'first_name' => 'PA',
            'last_name' => 'Staff',
            'email' => 'pa-backfill@test.com',
            'password' => Hash::make('password'),
            'status' => 1,
        ]);

        ClientMatter::create([
            'client_id' => $this->client->id,
            'client_unique_matter_no' => 'EOI_1',
            'matter_status' => 1,
            'sel_person_assisting' => $this->personAssisting->id,
        ]);

        $this->eoi = ClientEoiReference::factory()->create([
            'client_id' => $this->client->id,
            'EOI_number' => 'E0099999999',
            'staff_verified' => true,
            'checked_by' => $this->verifier->id,
            'client_confirmation_status' => 'amendment_requested',
            'client_confirmation_notes' => 'Legacy amendment note',
        ]);
    }

    public function test_backfill_command_creates_missing_action_and_notification(): void
    {
        $exitCode = Artisan::call('eoi:backfill-amendment-actions', [
            '--eoi-id' => $this->eoi->id,
        ]);

        $this->assertSame(0, $exitCode, Artisan::output());

        $this->assertDatabaseHas('notes', [
            'client_id' => $this->client->id,
            'assigned_to' => $this->personAssisting->id,
            'task_group' => 'EOI/ROI Amendment',
            'is_action' => 1,
        ]);

        $this->assertDatabaseHas('notifications', [
            'sender_id' => $this->client->id,
            'receiver_id' => $this->verifier->id,
            'notification_type' => 'eoi_amendment',
        ]);
    }

    public function test_backfill_is_idempotent(): void
    {
        EoiClientConfirmationNotificationService::backfillAmendmentRequest($this->eoi);

        $firstActionCount = Note::where('client_id', $this->client->id)
            ->where('task_group', 'EOI/ROI Amendment')
            ->count();
        $firstNotificationCount = Notification::where('notification_type', 'eoi_amendment')
            ->where('receiver_id', $this->verifier->id)
            ->count();

        $result = EoiClientConfirmationNotificationService::backfillAmendmentRequest($this->eoi);

        $this->assertSame('skipped', $result['action']);
        $this->assertSame('skipped', $result['notification']);
        $this->assertSame($firstActionCount, Note::where('client_id', $this->client->id)
            ->where('task_group', 'EOI/ROI Amendment')
            ->count());
        $this->assertSame($firstNotificationCount, Notification::where('notification_type', 'eoi_amendment')
            ->where('receiver_id', $this->verifier->id)
            ->count());
    }

    public function test_dry_run_does_not_persist_records(): void
    {
        $exitCode = Artisan::call('eoi:backfill-amendment-actions', [
            '--eoi-id' => $this->eoi->id,
            '--dry-run' => true,
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertSame(0, Note::where('client_id', $this->client->id)->count());
        $this->assertSame(0, Notification::where('notification_type', 'eoi_amendment')->count());
    }

    private function createEoiSchema(): void
    {
        if (! Schema::hasTable('admins')) {
            Schema::create('admins', function (Blueprint $table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->string('type')->nullable();
                $table->string('country')->nullable();
                $table->string('state')->nullable();
                $table->string('city')->nullable();
                $table->string('address')->nullable();
                $table->string('zip')->nullable();
                $table->integer('status')->nullable();
                $table->date('dob')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('staff')) {
            Schema::create('staff', function (Blueprint $table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->unsignedInteger('role')->nullable();
                $table->unsignedInteger('status')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('matters')) {
            Schema::create('matters', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->string('nick_name')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('client_matters')) {
            Schema::create('client_matters', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->unsignedBigInteger('sel_matter_id')->nullable();
                $table->string('client_unique_matter_no')->nullable();
                $table->unsignedTinyInteger('matter_status')->nullable();
                $table->unsignedBigInteger('sel_person_responsible')->nullable();
                $table->unsignedBigInteger('sel_person_assisting')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('client_eoi_references')) {
            Schema::create('client_eoi_references', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->string('EOI_number')->nullable();
                $table->string('EOI_subclass')->nullable();
                $table->string('EOI_occupation')->nullable();
                $table->unsignedBigInteger('anzsco_occupation_id')->nullable();
                $table->integer('EOI_point')->nullable();
                $table->string('EOI_state')->nullable();
                $table->date('EOI_submission_date')->nullable();
                $table->string('EOI_ROI')->nullable();
                $table->text('EOI_password')->nullable();
                $table->text('eoi_subclasses')->nullable();
                $table->text('eoi_states')->nullable();
                $table->date('eoi_invitation_date')->nullable();
                $table->date('eoi_nomination_date')->nullable();
                $table->string('eoi_status')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->text('sheet_comments')->nullable();
                $table->boolean('staff_verified')->nullable();
                $table->timestamp('confirmation_date')->nullable();
                $table->unsignedBigInteger('checked_by')->nullable();
                $table->string('client_confirmation_status')->nullable();
                $table->timestamp('client_last_confirmation')->nullable();
                $table->text('client_confirmation_notes')->nullable();
                $table->string('client_confirmation_token')->nullable();
                $table->timestamp('confirmation_email_sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notes')) {
            Schema::create('notes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->unsignedBigInteger('lead_id')->nullable();
                $table->string('unique_group_id')->nullable();
                $table->string('title')->nullable();
                $table->text('description')->nullable();
                $table->string('type')->nullable();
                $table->integer('pin')->nullable();
                $table->dateTime('action_date')->nullable();
                $table->integer('is_action')->nullable();
                $table->unsignedBigInteger('assigned_to')->nullable();
                $table->string('status')->nullable();
                $table->string('task_group')->nullable();
                $table->unsignedBigInteger('matter_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sender_id')->nullable();
                $table->unsignedBigInteger('receiver_id')->nullable();
                $table->unsignedBigInteger('module_id')->nullable();
                $table->string('url')->nullable();
                $table->string('notification_type')->nullable();
                $table->text('message')->nullable();
                $table->unsignedTinyInteger('receiver_status')->nullable();
                $table->unsignedTinyInteger('sender_status')->nullable();
                $table->unsignedTinyInteger('seen')->nullable();
                $table->timestamps();
            });
        }
    }
}
