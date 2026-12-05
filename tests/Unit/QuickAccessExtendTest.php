<?php

namespace Tests\Unit;

use App\Models\ClientAccessGrant;
use App\Models\Staff;
use App\Services\CrmAccess\CrmAccessDeniedException;
use App\Services\CrmAccess\CrmAccessService;
use App\Support\StaffClientVisibility;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QuickAccessExtendTest extends TestCase
{
    private const STAFF_ID = 91001;

    private const ADMIN_ID = 91002;

    private string $previousTimezone = 'UTC';

    protected function setUp(): void
    {
        parent::setUp();
        // Grant times are stored as UTC. SQLite has no time zone, so read them back as UTC too.
        $this->previousTimezone = date_default_timezone_get();
        date_default_timezone_set('UTC');
        $this->ensureSchema();
        config([
            'crm_access.strict_allocation' => true,
            'crm_access.quick_grant_minutes' => 15,
            'crm_access.quick_grant_max_extensions' => 2,
            'crm_access.exempt_staff_ids' => [],
            'crm_access.exempt_role_ids' => [1, 17],
            'crm.super_admin_only_client_file_ids' => [],
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-05 06:00:00', 'UTC'));
        DB::table('client_access_grants')->where('admin_id', self::ADMIN_ID)->delete();
        DB::table('admins')->where('id', self::ADMIN_ID)->delete();
        DB::table('admins')->insert([
            'id' => self::ADMIN_ID,
            'type' => 'client',
            'client_id' => 'EXTEND01',
            'user_id' => 1,
            'first_name' => 'Extend',
            'last_name' => 'Client',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        date_default_timezone_set($this->previousTimezone);
        parent::tearDown();
    }

    public function test_last_minute_extend_adds_fifteen_minutes_to_the_same_grant(): void
    {
        $grant = $this->openQuickGrant(40);
        $originalEnd = $grant->ends_at->copy();

        $updated = (new CrmAccessService)->extendQuickGrant($this->staff(), self::ADMIN_ID);

        $this->assertSame($grant->id, $updated->id);
        $this->assertSame(1, (int) $updated->quick_extension_count);
        $this->assertSame(15, (int) $originalEnd->diffInMinutes($updated->ends_at));
        $this->assertSame(1, ClientAccessGrant::query()->where('admin_id', self::ADMIN_ID)->count());
    }

    public function test_extend_is_refused_before_the_last_minute(): void
    {
        $grant = $this->openQuickGrant(90);
        $originalEnd = $grant->ends_at->format('Y-m-d H:i:s');

        try {
            (new CrmAccessService)->extendQuickGrant($this->staff(), self::ADMIN_ID);
            $this->fail('Extend before the last minute should be refused.');
        } catch (CrmAccessDeniedException $e) {
            $this->assertSame('Extend is only available in the last minute.', $e->getMessage());
        }

        $fresh = $grant->fresh();
        $this->assertSame(0, (int) $fresh->quick_extension_count);
        $this->assertSame($originalEnd, $fresh->ends_at->format('Y-m-d H:i:s'));
    }

    public function test_extend_button_can_be_used_only_twice(): void
    {
        $grant = $this->openQuickGrant(30);
        $service = new CrmAccessService;
        $staff = $this->staff();

        $first = $service->extendQuickGrant($staff, self::ADMIN_ID);
        $this->assertSame(1, (int) $first->quick_extension_count);

        Carbon::setTestNow($first->ends_at->copy()->subSeconds(20));
        $second = $service->extendQuickGrant($staff, self::ADMIN_ID);
        $this->assertSame(2, (int) $second->quick_extension_count);
        $this->assertSame(15, (int) $first->ends_at->diffInMinutes($second->ends_at));

        Carbon::setTestNow($second->ends_at->copy()->subSeconds(20));
        try {
            $service->extendQuickGrant($staff, self::ADMIN_ID);
            $this->fail('A third extend should be refused.');
        } catch (CrmAccessDeniedException $e) {
            $this->assertSame('This access cannot be extended again.', $e->getMessage());
        }

        $this->assertSame(2, (int) $second->fresh()->quick_extension_count);
    }

    public function test_a_second_click_in_the_same_last_minute_does_not_use_both_extends(): void
    {
        $this->openQuickGrant(25);
        $service = new CrmAccessService;
        $staff = $this->staff();

        $first = $service->extendQuickGrant($staff, self::ADMIN_ID);

        try {
            $service->extendQuickGrant($staff, self::ADMIN_ID);
            $this->fail('The second click in the same minute should wait for the next last minute.');
        } catch (CrmAccessDeniedException $e) {
            $this->assertSame('Extend is only available in the last minute.', $e->getMessage());
        }

        $this->assertSame(1, (int) $first->fresh()->quick_extension_count);
    }

    public function test_expired_access_cannot_be_extended(): void
    {
        $this->openQuickGrant(-5);

        try {
            (new CrmAccessService)->extendQuickGrant($this->staff(), self::ADMIN_ID);
            $this->fail('An ended grant should not extend.');
        } catch (CrmAccessDeniedException $e) {
            $this->assertSame('This file is not on a 15-minute timer.', $e->getMessage());
        }
    }

    public function test_a_longer_non_quick_grant_is_left_unchanged(): void
    {
        $quick = $this->openQuickGrant(30);
        $supervisorEnd = Carbon::now('UTC')->addDay();
        ClientAccessGrant::query()->create([
            'staff_id' => self::STAFF_ID,
            'admin_id' => self::ADMIN_ID,
            'record_type' => 'client',
            'grant_type' => 'supervisor_approved',
            'access_type' => 'supervisor_approved',
            'status' => 'active',
            'starts_at' => Carbon::now('UTC'),
            'ends_at' => $supervisorEnd,
            'requested_at' => Carbon::now('UTC'),
            'quick_extension_count' => 0,
        ]);

        $this->assertNull(StaffClientVisibility::quickAccessEndsAt(self::ADMIN_ID, $this->staff()));

        try {
            (new CrmAccessService)->extendQuickGrant($this->staff(), self::ADMIN_ID);
            $this->fail('A file kept open by a longer grant should not take a quick extend.');
        } catch (CrmAccessDeniedException $e) {
            $this->assertSame('This file is not on a 15-minute timer.', $e->getMessage());
        }

        $this->assertSame(0, (int) $quick->fresh()->quick_extension_count);
    }

    public function test_timer_shows_extend_only_when_an_extension_is_still_available(): void
    {
        $withButton = view('crm.partials.quick-access-timer', [
            'quickAccessEndsAt' => '2026-12-05T06:15:00+00:00',
            'quickAccessExtensionsUsed' => 1,
            'quickAccessAdminId' => self::ADMIN_ID,
            'quickAccessExtendUrl' => '/crm/access/quick/extend',
        ])->render();

        $this->assertStringContainsString('id="crm-quick-access-extend"', $withButton);
        $this->assertStringContainsString('Extend 15 minutes', $withButton);
        $this->assertStringContainsString('hidden', $withButton);
        $this->assertStringContainsString('left <= 60000', $withButton);
        $this->assertStringContainsString('Save your work', $withButton);
        $this->assertMatchesRegularExpression('/#crm-quick-access-timer\s*\{[^}]*z-index:\s*900/s', $withButton);

        $usedUp = view('crm.partials.quick-access-timer', [
            'quickAccessEndsAt' => '2026-12-05T06:15:00+00:00',
            'quickAccessExtensionsUsed' => 2,
            'quickAccessAdminId' => self::ADMIN_ID,
            'quickAccessExtendUrl' => '/crm/access/quick/extend',
        ])->render();

        $this->assertStringNotContainsString('id="crm-quick-access-extend"', $usedUp);
        $this->assertStringContainsString('OK, I\'ll save', $usedUp);
    }

    private function staff(): Staff
    {
        $staff = new Staff(['role' => 13, 'status' => 1]);
        $staff->id = self::STAFF_ID;

        return $staff;
    }

    private function openQuickGrant(int $secondsLeft): ClientAccessGrant
    {
        $now = Carbon::now('UTC');

        return ClientAccessGrant::query()->create([
            'staff_id' => self::STAFF_ID,
            'admin_id' => self::ADMIN_ID,
            'record_type' => 'client',
            'grant_type' => 'quick',
            'access_type' => 'quick',
            'status' => 'active',
            'starts_at' => $now->copy()->subMinutes(14),
            'ends_at' => $now->copy()->addSeconds($secondsLeft),
            'requested_at' => $now->copy()->subMinutes(14),
            'quick_extension_count' => 0,
        ]);
    }

    private function ensureSchema(): void
    {
        if (! Schema::hasTable('admins')) {
            Schema::create('admins', function (Blueprint $table) {
                $table->id();
                $table->string('type')->nullable();
                $table->string('client_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('client_matters')) {
            Schema::create('client_matters', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->unsignedBigInteger('sel_migration_agent')->nullable();
                $table->unsignedBigInteger('sel_person_responsible')->nullable();
                $table->unsignedBigInteger('sel_person_assisting')->nullable();
            });
        }

        if (! Schema::hasTable('client_access_grants')) {
            Schema::create('client_access_grants', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('staff_id');
                $table->unsignedBigInteger('admin_id');
                $table->string('record_type', 10);
                $table->string('grant_type', 20);
                $table->string('access_type', 20);
                $table->string('status', 20)->default('pending');
                $table->string('quick_reason_code', 50)->nullable();
                $table->unsignedTinyInteger('quick_extension_count')->default(0);
                $table->timestamp('requested_at')->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->timestamps();
            });
        } elseif (! Schema::hasColumn('client_access_grants', 'quick_extension_count')) {
            Schema::table('client_access_grants', function (Blueprint $table) {
                $table->unsignedTinyInteger('quick_extension_count')->default(0);
            });
        }
    }
}
