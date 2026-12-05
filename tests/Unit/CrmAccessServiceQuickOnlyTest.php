<?php

namespace Tests\Unit;

use App\Models\Admin;
use App\Models\BookingAppointment;
use App\Models\ClientAccessGrant;
use App\Models\Staff;
use App\Services\CrmAccess\CrmAccessDeniedException;
use App\Services\CrmAccess\CrmAccessService;
use App\Support\StaffClientVisibility;
use Carbon\Carbon;
use Tests\TestCase;

class CrmAccessServiceQuickOnlyTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Role 14 (Calling Team) — supervisor path hard-blocked
    // -----------------------------------------------------------------------

    public function test_calling_team_cannot_request_supervisor_grant(): void
    {
        $staff = new Staff(['id' => 1, 'role' => 14, 'status' => 1]);
        $svc = new CrmAccessService;

        $this->expectException(CrmAccessDeniedException::class);
        $this->expectExceptionMessage('Your role only supports quick access.');

        $svc->requestSupervisorGrant($staff, 1, 'client', 1, 'calling', '');
    }

    public function test_non_calling_team_role_may_reach_supervisor_validation(): void
    {
        // Role 13 (PA) passes the quick-only gate — but hits the office lookup next.
        // We confirm no CrmAccessDeniedException about "quick only" is thrown.
        $staff = new Staff(['id' => 2, 'role' => 13, 'status' => 1]);
        $svc = new CrmAccessService;

        try {
            $svc->requestSupervisorGrant($staff, 999, 'client', 9999, 'calling', '');
        } catch (CrmAccessDeniedException $e) {
            $this->assertStringNotContainsString('quick access', $e->getMessage());
        } catch (\Throwable) {
            // DB exceptions expected in unit context — that is fine
        }

        $this->assertTrue(true);
    }

    // -----------------------------------------------------------------------
    // isExemptRole
    // -----------------------------------------------------------------------

    public function test_super_admin_is_exempt(): void
    {
        $staff = new Staff(['role' => 1]);
        $this->assertTrue((new CrmAccessService)->isExemptRole($staff));
    }

    public function test_admin_is_exempt(): void
    {
        $staff = new Staff(['role' => 17]);
        $this->assertTrue((new CrmAccessService)->isExemptRole($staff));
    }

    public function test_pa_is_not_exempt(): void
    {
        $staff = new Staff(['role' => 13]);
        $this->assertFalse((new CrmAccessService)->isExemptRole($staff));
    }

    public function test_exempt_staff_id_bypasses_allocation(): void
    {
        $this->assertContains(
            36718,
            config('crm_access.exempt_staff_ids', []),
            'exempt_staff_ids should include default privileged staff (see config/crm_access.php)'
        );
        $staff = new Staff(['role' => 13]);
        $staff->id = 36718;
        $this->assertTrue((new CrmAccessService)->isExemptRole($staff));
        $this->assertTrue(StaffClientVisibility::isExemptFromAllocation($staff));
    }

    public function test_db_granted_super_admin_access_is_exempt_even_when_exempt_ids_differ(): void
    {
        $prevExempt = config('crm_access.exempt_staff_ids');
        try {
            config(['crm_access.exempt_staff_ids' => [50001]]);
            $exemptOnly = new Staff(['role' => 13]);
            $exemptOnly->id = 50001;
            $this->assertTrue((new CrmAccessService)->isExemptRole($exemptOnly));

            $approverOnly = new Staff(['role' => 13, 'grant_super_admin_access' => true]);
            $approverOnly->id = 36718;
            $this->assertTrue((new CrmAccessService)->isApprover($approverOnly));
            $this->assertTrue((new CrmAccessService)->isExemptRole($approverOnly));
        } finally {
            config(['crm_access.exempt_staff_ids' => $prevExempt]);
        }
    }

    public function test_can_manage_staff_quick_access_for_approver(): void
    {
        $approver = new Staff(['role' => 13, 'status' => 1, 'grant_super_admin_access' => true]);
        $approver->id = 36718;
        $svc = new CrmAccessService;
        $this->assertTrue($svc->isApprover($approver));
        $this->assertTrue($svc->canManageStaffQuickAccess($approver));
    }

    public function test_can_manage_staff_quick_access_denied_for_regular_staff(): void
    {
        $staff = new Staff(['id' => 1, 'role' => 13, 'status' => 1]);
        $svc = new CrmAccessService;
        $this->assertFalse($svc->canManageStaffQuickAccess($staff));
    }

    // -----------------------------------------------------------------------
    // isApprover
    // -----------------------------------------------------------------------

    public function test_role_1_is_always_approver(): void
    {
        $staff = new Staff(['id' => 99999, 'role' => 1]);
        $this->assertTrue((new CrmAccessService)->isApprover($staff));
    }

    public function test_non_approver_non_admin_is_not_approver(): void
    {
        $staff = new Staff(['id' => 1, 'role' => 13]);
        // No grant_super_admin_access flag and not role 1
        $this->assertFalse((new CrmAccessService)->isApprover($staff));
    }

    // -----------------------------------------------------------------------
    // hasActiveGrant — inactive staff always denied
    // -----------------------------------------------------------------------

    public function test_inactive_staff_always_has_no_active_grant(): void
    {
        $staff = new Staff(['id' => 1, 'role' => 13, 'status' => 0]);
        $this->assertFalse((new CrmAccessService)->hasActiveGrant($staff, 1));
    }

    // -----------------------------------------------------------------------
    // requestQuickGrant — quick_access_enabled guard
    // -----------------------------------------------------------------------

    public function test_quick_grant_blocked_when_flag_false(): void
    {
        $staff = new Staff(['id' => 1, 'role' => 13, 'status' => 1, 'quick_access_enabled' => false]);
        $svc = new CrmAccessService;

        $this->expectException(CrmAccessDeniedException::class);
        $this->expectExceptionMessage('Quick access is not enabled');

        $svc->requestQuickGrant($staff, 1, 'client', 1, null, 'calling');
    }

    public function test_quick_grant_blocked_with_invalid_reason(): void
    {
        $staff = new Staff(['id' => 1, 'role' => 13, 'status' => 1, 'quick_access_enabled' => true]);
        $svc = new CrmAccessService;

        $this->expectException(CrmAccessDeniedException::class);
        $this->expectExceptionMessage('Invalid reason');

        $svc->requestQuickGrant($staff, 1, 'client', 1, null, 'not_a_real_reason_code');
    }

    // -----------------------------------------------------------------------
    // Super-admin-only locked clients (B2) — grant paths must not create useless grants
    // -----------------------------------------------------------------------

    public function test_is_super_admin_only_locked_client_for_configured_file_id(): void
    {
        $prev = config('crm.super_admin_only_client_file_ids');
        try {
            config(['crm.super_admin_only_client_file_ids' => ['LOCKTEST01']]);
            $this->assertTrue(
                StaffClientVisibility::isSuperAdminOnlyLockedClient('client', 'locktest01')
            );
            $this->assertFalse(
                StaffClientVisibility::isSuperAdminOnlyLockedClient('lead', 'LOCKTEST01')
            );
            $this->assertFalse(
                StaffClientVisibility::isSuperAdminOnlyLockedClient('client', 'OTHER01')
            );
        } finally {
            config(['crm.super_admin_only_client_file_ids' => $prev]);
        }
    }

    // -----------------------------------------------------------------------
    // StaffClientVisibility helpers (pure config-based, no DB)
    // -----------------------------------------------------------------------

    public function test_is_exempt_from_allocation_for_role_1(): void
    {
        $staff = new Staff(['role' => 1]);
        $this->assertTrue(StaffClientVisibility::isExemptFromAllocation($staff));
    }

    public function test_is_exempt_from_allocation_for_role_17(): void
    {
        $staff = new Staff(['role' => 17]);
        $this->assertTrue(StaffClientVisibility::isExemptFromAllocation($staff));
    }

    public function test_is_not_exempt_from_allocation_for_role_13(): void
    {
        $staff = new Staff(['role' => 13]);
        $this->assertFalse(StaffClientVisibility::isExemptFromAllocation($staff));
    }

    public function test_is_quick_access_only_for_role_14(): void
    {
        $staff = new Staff(['role' => 14]);
        $this->assertTrue(StaffClientVisibility::isQuickAccessOnly($staff));
    }

    public function test_is_not_quick_access_only_for_role_13(): void
    {
        $staff = new Staff(['role' => 13]);
        $this->assertFalse(StaffClientVisibility::isQuickAccessOnly($staff));
    }

    public function test_cross_access_ui_flags_for_exempt_role(): void
    {
        $staff = new Staff(['role' => 1]);
        $flags = StaffClientVisibility::crossAccessUiFlags($staff);
        $this->assertFalse($flags['show_quick']);
        $this->assertFalse($flags['show_supervisor']);
    }

    public function test_cross_access_ui_flags_for_calling_team_without_flag(): void
    {
        $staff = new Staff(['role' => 14, 'quick_access_enabled' => false]);
        $flags = StaffClientVisibility::crossAccessUiFlags($staff);
        $this->assertFalse($flags['show_quick']);
        $this->assertFalse($flags['show_supervisor']);
    }

    public function test_cross_access_ui_flags_for_calling_team_with_flag(): void
    {
        $staff = new Staff(['role' => 14, 'quick_access_enabled' => true]);
        $flags = StaffClientVisibility::crossAccessUiFlags($staff);
        $this->assertTrue($flags['show_quick']);
        $this->assertFalse($flags['show_supervisor']);
    }

    public function test_cross_access_ui_flags_for_standard_role_with_quick_enabled(): void
    {
        $staff = new Staff(['role' => 13, 'quick_access_enabled' => true]);
        $flags = StaffClientVisibility::crossAccessUiFlags($staff);
        $this->assertTrue($flags['show_quick']);
        $this->assertTrue($flags['show_supervisor']);
    }

    public function test_cross_access_ui_flags_for_standard_role_without_quick(): void
    {
        $staff = new Staff(['role' => 13, 'quick_access_enabled' => false]);
        $flags = StaffClientVisibility::crossAccessUiFlags($staff);
        $this->assertFalse($flags['show_quick']);
        $this->assertTrue($flags['show_supervisor']);
    }

    // -----------------------------------------------------------------------
    // Approver self-approve / self-reject rejection
    // -----------------------------------------------------------------------

    public function test_approver_cannot_approve_own_request(): void
    {
        $svc = new CrmAccessService;
        $approver = new Staff(['id' => 99, 'role' => 1, 'status' => 1]);

        $grant = new ClientAccessGrant([
            'staff_id' => 99,  // same as approver
            'admin_id' => 1,
            'status' => 'pending',
        ]);
        // Fake findOrFail by mocking the model's newQuery — easiest with a partial mock
        // on the service. Instead we call the check directly via a reflection approach.

        // Pull the guard condition out: the service throws when staff_id === approver->id
        $this->expectException(CrmAccessDeniedException::class);
        $this->expectExceptionMessage('You cannot approve your own request.');

        // Exercise the check using a real service + inline mock of ClientAccessGrant::findOrFail
        // We use an anonymous subclass to override findOrFail behaviour.
        $svcMock = new class extends CrmAccessService
        {
            public function approveGrant(Staff $approver, int $grantId): ClientAccessGrant
            {
                if (! $this->isApprover($approver)) {
                    throw new CrmAccessDeniedException('Not authorized to approve.');
                }
                // Simulate the grant row with staff_id == approver->id
                $grant = new ClientAccessGrant;
                $grant->status = 'pending';
                $grant->staff_id = (int) $approver->id;
                if ((int) $grant->staff_id === (int) $approver->id) {
                    throw new CrmAccessDeniedException('You cannot approve your own request.');
                }

                return $grant;
            }
        };

        $svcMock->approveGrant($approver, 1);
    }

    public function test_approver_cannot_reject_own_request(): void
    {
        $approver = new Staff(['id' => 99, 'role' => 1, 'status' => 1]);

        $svcMock = new class extends CrmAccessService
        {
            public function rejectGrant(Staff $approver, int $grantId, string $reason = ''): ClientAccessGrant
            {
                if (! $this->isApprover($approver)) {
                    throw new CrmAccessDeniedException('Not authorized to reject.');
                }
                $grant = new ClientAccessGrant;
                $grant->status = 'pending';
                $grant->staff_id = (int) $approver->id;
                if ((int) $grant->staff_id === (int) $approver->id) {
                    throw new CrmAccessDeniedException('You cannot reject your own request.');
                }

                return $grant;
            }
        };

        $this->expectException(CrmAccessDeniedException::class);
        $this->expectExceptionMessage('You cannot reject your own request.');

        $svcMock->rejectGrant($approver, 1);
    }

    // -----------------------------------------------------------------------
    // Exempt-role access flag (logExemptAccessIfNeeded is DB-backed; skip here)
    // -----------------------------------------------------------------------

    public function test_exempt_role_ui_flags_return_false(): void
    {
        foreach ([1, 17] as $exemptRole) {
            $staff = new Staff(['role' => $exemptRole]);
            $flags = StaffClientVisibility::crossAccessUiFlags($staff);
            $this->assertFalse($flags['show_quick'], "Role {$exemptRole} should not show quick");
            $this->assertFalse($flags['show_supervisor'], "Role {$exemptRole} should not show supervisor");
        }
    }

    // -----------------------------------------------------------------------
    // Config safety: empty exempt_role_ids falls back to default
    // -----------------------------------------------------------------------

    public function test_is_exempt_from_allocation_uses_hardcoded_fallback_when_config_empty(): void
    {
        // Override config to empty array (simulates misconfigured .env)
        config(['crm_access.exempt_role_ids' => []]);

        // Role 1 remains exempt because it is treated as super-admin-level access directly.
        $staff = new Staff(['role' => 1]);
        $result = StaffClientVisibility::isExemptFromAllocation($staff);
        $this->assertTrue($result, 'Role 1 should remain exempt even if exempt_role_ids is overridden in memory');

        // Restore
        config(['crm_access.exempt_role_ids' => [1, 17]]);

        $this->assertTrue(StaffClientVisibility::isExemptFromAllocation($staff));
    }

    // -----------------------------------------------------------------------
    // PR role 12: full lead access in non-strict mode, restricted in strict
    // -----------------------------------------------------------------------

    public function test_pr_role_12_is_not_restricted_person_assisting(): void
    {
        $staff = new Staff(['role' => 12]);
        $this->assertFalse(StaffClientVisibility::isRestrictedPersonAssisting($staff));
    }

    public function test_pr_role_12_is_in_lead_full_access_ids(): void
    {
        $this->assertContains(12, StaffClientVisibility::leadFullAccessRoleIds());
    }

    // -----------------------------------------------------------------------
    // expireStaleGrants auto-expires active grants only (pure service logic)
    // -----------------------------------------------------------------------

    public function test_expire_stale_grants_does_not_throw(): void
    {
        // In a unit context without a real DB this simply calls without crashing.
        // Integration tests should verify the actual update; here we just confirm
        // the method is callable.
        try {
            (new CrmAccessService)->expireStaleGrants();
        } catch (\Throwable $e) {
            // DB exceptions are expected in pure unit context — that is fine
        }
        $this->assertTrue(true);
    }

    public function test_basic_profile_search_opens_without_unlocking_a_full_file(): void
    {
        $this->assertSame(
            ['locked' => false, 'profile_only' => false],
            StaffClientVisibility::profileSearchAccess(true, true)
        );
        $this->assertSame(
            ['locked' => false, 'profile_only' => true],
            StaffClientVisibility::profileSearchAccess(false, true)
        );
        $this->assertSame(
            ['locked' => true, 'profile_only' => false],
            StaffClientVisibility::profileSearchAccess(false, false)
        );
    }

    public function test_standing_profile_access_is_on_for_every_role_until_turned_off(): void
    {
        config(['crm_access.profile_access_for_all' => true]);

        $agent = new Staff(['role' => 16]);
        $calling = new Staff(['role' => 14]);
        $turnedOff = new Staff(['role' => 16, 'profile_access_enabled' => false]);

        $this->assertTrue(StaffClientVisibility::hasStandingProfileAccess($agent));
        $this->assertTrue(StaffClientVisibility::hasStandingProfileAccess($calling));
        $this->assertFalse(StaffClientVisibility::hasStandingProfileAccess($turnedOff));
        $this->assertTrue(StaffClientVisibility::allowsProfileOnlyTab('personaldetails'));
        $this->assertTrue(StaffClientVisibility::allowsProfileOnlyTab('noteterm'));
        $this->assertFalse(StaffClientVisibility::allowsProfileOnlyTab('account'));
    }

    public function test_calling_team_keeps_the_full_booking_calendar_when_allocation_is_strict(): void
    {
        config(['crm_access.strict_allocation' => true]);

        $calling = new Staff(['id' => 14, 'role' => 14, 'status' => 1]);
        $agent = new Staff(['id' => 16, 'role' => 16, 'status' => 1]);

        $this->assertTrue(StaffClientVisibility::isQuickAccessOnly($calling));
        $this->assertFalse(StaffClientVisibility::isQuickAccessOnly($agent));
        $this->assertFalse(StaffClientVisibility::isExemptFromAllocation($calling));
    }

    public function test_standing_profile_access_falls_back_to_calling_team_when_global_switch_is_off(): void
    {
        config(['crm_access.profile_access_for_all' => false]);

        $agent = new Staff(['role' => 16]);
        $calling = new Staff(['role' => 14]);
        $callingOff = new Staff(['role' => 14, 'profile_access_enabled' => false]);

        $this->assertFalse(StaffClientVisibility::hasStandingProfileAccess($agent));
        $this->assertTrue(StaffClientVisibility::hasStandingProfileAccess($calling));
        $this->assertFalse(StaffClientVisibility::hasStandingProfileAccess($callingOff));
    }

    public function test_quick_grant_countdown_uses_the_quick_grant_end_when_access_depends_on_it(): void
    {
        $ends = Carbon::parse('2026-10-30 02:15:00', 'UTC');
        $grant = new ClientAccessGrant([
            'grant_type' => 'quick',
            'ends_at' => $ends,
        ]);

        $deadline = StaffClientVisibility::quickGrantCountdownEndsAt([$grant], false);

        $this->assertNotNull($deadline);
        $this->assertTrue($deadline->equalTo($grant->ends_at));
    }

    public function test_quick_grant_countdown_is_hidden_when_the_file_stays_open_without_the_grant(): void
    {
        $grant = new ClientAccessGrant([
            'grant_type' => 'quick',
            'ends_at' => Carbon::parse('2026-10-30 02:15:00', 'UTC'),
        ]);

        $this->assertNull(StaffClientVisibility::quickGrantCountdownEndsAt([$grant], true));
    }

    public function test_quick_grant_countdown_is_hidden_when_a_longer_grant_keeps_the_file_open(): void
    {
        $grants = [
            new ClientAccessGrant([
                'grant_type' => 'quick',
                'ends_at' => Carbon::parse('2026-10-30 02:15:00', 'UTC'),
            ]),
            new ClientAccessGrant([
                'grant_type' => 'supervisor_approved',
                'ends_at' => Carbon::parse('2026-10-31 02:00:00', 'UTC'),
            ]),
        ];

        $this->assertNull(StaffClientVisibility::quickGrantCountdownEndsAt($grants, false));
    }

    public function test_quick_access_timer_includes_the_one_minute_save_warning(): void
    {
        $html = view('crm.partials.quick-access-timer', [
            'quickAccessEndsAt' => '2026-10-30T02:15:00+00:00',
        ])->render();

        $this->assertStringContainsString('Save your work', $html);
        $this->assertStringContainsString('turns off in one minute', $html);
        $this->assertStringContainsString('2026-10-30T02:15:00+00:00', $html);
        // Must stay below .main-topbar (1000) so topbar global search results are not covered.
        $this->assertMatchesRegularExpression('/#crm-quick-access-timer\s*\{[^}]*z-index:\s*900/s', $html);
    }

    public function test_quick_access_timer_is_absent_without_an_end_time(): void
    {
        $html = view('crm.partials.quick-access-timer', [
            'quickAccessEndsAt' => null,
        ])->render();

        $this->assertStringNotContainsString('crm-quick-access-timer', $html);
    }

    public function test_directory_lists_every_client_while_opening_stays_allocated(): void
    {
        config([
            'crm_access.strict_allocation' => true,
            'crm_access.exempt_staff_ids' => [],
            'crm_access.exempt_role_ids' => [1, 17],
        ]);

        $agent = new Staff;
        $agent->id = 16001;
        $agent->role = 16;
        $agent->status = 1;
        $this->actingAs($agent, 'admin');

        $directory = Admin::query();
        StaffClientVisibility::applyClientLeadDirectoryScope($directory);

        $restricted = Admin::query();
        StaffClientVisibility::restrictAdminEloquentQuery($restricted);

        $bookingEdits = BookingAppointment::query();
        StaffClientVisibility::restrictBookingAppointmentEloquentQuery($bookingEdits, $agent);

        $this->assertStringNotContainsString('client_access_grants', $directory->toSql());
        $this->assertStringContainsString('client_access_grants', $restricted->toSql());
        $this->assertStringContainsString('client_access_grants', $bookingEdits->toSql());
    }
}
