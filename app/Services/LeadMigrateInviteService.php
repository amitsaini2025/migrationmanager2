<?php

namespace App\Services;

use App\Mail\LeadMigrateInviteMail;
use App\Mail\LeadMigrateInviteReceptionMail;
use App\Models\Admin;
use App\Models\Branch;
use App\Models\CheckinHistory;
use App\Models\CheckinLog;
use App\Models\ClientContact;
use App\Models\ClientEmail;
use App\Models\Lead;
use App\Models\LeadMigrateInvite;
use App\Models\Staff;
use App\Services\Sms\UnifiedSmsManager;
use App\Support\BranchOffice;
use App\Support\LeadMigrateInviteChannels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class LeadMigrateInviteService
{
    public function __construct(
        private UnifiedSmsManager $smsManager,
        private ClientReferenceService $clientReferenceService,
        private PublicLeadInquiryService $publicLeadInquiryService,
        private OfficeVisitNotificationService $officeVisitNotifications,
        private LeadEnquiryProfileService $enquiryProfile,
    ) {}

    /**
     * @return array{success: bool, message: string}
     */
    public function sendInvite(string $channel, ?string $email, ?string $phone, ?int $sentBy): array
    {
        if (! in_array($channel, LeadMigrateInviteChannels::channels(), true)) {
            return [
                'success' => false,
                'message' => 'Please choose Lead email or Lead contact number.',
            ];
        }

        if ($channel === LeadMigrateInviteChannels::CHANNEL_EMAIL) {
            return $this->sendEmailInvite($email, $sentBy);
        }

        return $this->sendSmsInvite($phone, $sentBy);
    }

    /**
     * @return array{success: bool, message: string}
     */
    private function sendEmailInvite(?string $email, ?int $sentBy): array
    {
        $email = Admin::sanitizeEmailAddress($email);
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'Please enter a valid lead email address.',
            ];
        }

        if (Admin::emailIsTaken($email, null, true, $this->inviteOfficeId($sentBy))) {
            return [
                'success' => false,
                'message' => 'Email already exist in our crm. Pls try other.',
            ];
        }

        $plainToken = LeadMigrateInvite::generateToken();
        $invite = LeadMigrateInvite::query()->create([
            'token_hash' => LeadMigrateInvite::hashToken($plainToken),
            'channel' => LeadMigrateInviteChannels::CHANNEL_EMAIL,
            'sent_to_email' => $email,
            'sent_to_phone' => null,
            'sent_to_phone_e164' => null,
            'sent_by' => $sentBy,
            'source' => LeadMigrateInviteChannels::SOURCE_EMAIL,
            'expires_at' => now()->addHours((int) config('lead_migrate_invite.token_ttl_hours', 168)),
        ]);

        $url = route('public.lead-migrate-invite.show', ['token' => $plainToken]);

        try {
            $this->sendInviteMailable($email, new LeadMigrateInviteMail($url));
        } catch (\Throwable $e) {
            Log::error('Failed to send migrate lead invite email', [
                'invite_id' => $invite->id,
                'error' => $e->getMessage(),
            ]);
            $invite->update(['invalidated_at' => now()]);

            return [
                'success' => false,
                'message' => 'Failed to send the invite email. Please try again.',
            ];
        }

        $this->invalidateUnusedForContact(
            LeadMigrateInviteChannels::CHANNEL_EMAIL,
            $email,
            null,
            (int) $invite->id,
        );

        return [
            'success' => true,
            'message' => 'Migration invite link sent to '.$email,
        ];
    }

    /**
     * @return array{success: bool, message: string}
     */
    private function sendSmsInvite(?string $phone, ?int $sentBy): array
    {
        $national = LeadMigrateInviteChannels::normalizeAustralianMobile($phone);
        if ($national === null) {
            return [
                'success' => false,
                'message' => 'Please enter a valid Australian mobile number (e.g. 04XX XXX XXX).',
            ];
        }

        if (Admin::phoneIsTaken($national, null, true, $this->inviteOfficeId($sentBy))) {
            return [
                'success' => false,
                'message' => 'Contact number already exist in our crm. Pls try other.',
            ];
        }

        $destination = LeadMigrateInviteChannels::smsDestinationFromNational($national);
        $plainToken = LeadMigrateInvite::generateToken();
        $invite = LeadMigrateInvite::query()->create([
            'token_hash' => LeadMigrateInvite::hashToken($plainToken),
            'channel' => LeadMigrateInviteChannels::CHANNEL_SMS,
            'sent_to_email' => null,
            'sent_to_phone' => $national,
            'sent_to_phone_e164' => $destination,
            'sent_by' => $sentBy,
            'source' => LeadMigrateInviteChannels::SOURCE_SMS,
            'expires_at' => now()->addHours((int) config('lead_migrate_invite.token_ttl_hours', 168)),
        ]);

        $url = route('public.lead-migrate-invite.show', ['token' => $plainToken]);
        $message = LeadMigrateInviteChannels::smsText($url);

        try {
            $result = $this->smsManager->sendSms($destination, $message, 'notification', [
                'sender_id' => $sentBy,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to send migrate lead invite SMS', [
                'invite_id' => $invite->id,
                'error' => $e->getMessage(),
            ]);
            $invite->update(['invalidated_at' => now()]);

            return [
                'success' => false,
                'message' => 'Failed to send the invite SMS. Please try again.',
            ];
        }

        if (! ($result['success'] ?? false)) {
            $invite->update(['invalidated_at' => now()]);

            return [
                'success' => false,
                'message' => (string) ($result['message'] ?? 'Failed to send the invite SMS. Please try again.'),
            ];
        }

        $this->invalidateUnusedForContact(
            LeadMigrateInviteChannels::CHANNEL_SMS,
            null,
            $national,
            (int) $invite->id,
        );

        return [
            'success' => true,
            'message' => 'Migration invite link sent to '.$national,
        ];
    }

    private function sendInviteMailable(string $email, LeadMigrateInviteMail $mailable): void
    {
        try {
            Mail::mailer('failover')->to($email)->send($mailable);
        } catch (\Throwable $e) {
            Log::warning('Migrate lead invite SES/failover send failed; retrying via Zoho', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            Mail::mailer('zoho')->to($email)->send($mailable);
        }
    }

    public function findUsableByToken(string $token): ?LeadMigrateInvite
    {
        if ($token === '') {
            return null;
        }

        $invite = LeadMigrateInvite::query()
            ->where('token_hash', LeadMigrateInvite::hashToken($token))
            ->first();

        if (! $invite || ! $invite->isUsable()) {
            return null;
        }

        return $invite;
    }

    public function findByToken(string $token): ?LeadMigrateInvite
    {
        if ($token === '') {
            return null;
        }

        return LeadMigrateInvite::query()
            ->where('token_hash', LeadMigrateInvite::hashToken($token))
            ->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function submit(LeadMigrateInvite $invite, array $payload, ?string $ip = null, ?string $userAgent = null): Admin
    {
        $result = DB::transaction(function () use ($invite, $payload, $ip, $userAgent): array {
            $locked = LeadMigrateInvite::query()
                ->where('id', $invite->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || ! $locked->isUsable()) {
                throw ValidationException::withMessages([
                    'token' => ['This migration link has expired or has already been used.'],
                ]);
            }

            $email = Admin::sanitizeEmailAddress((string) ($payload['email'] ?? ''));
            $phoneNational = LeadMigrateInviteChannels::normalizeAustralianMobile(
                (string) ($payload['phone'] ?? '')
            );

            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    'email' => ['A valid email address is required.'],
                ]);
            }

            if ($phoneNational === null || $phoneNational === '') {
                throw ValidationException::withMessages([
                    'phone' => ['A valid Australian mobile number is required.'],
                ]);
            }

            $inviteOfficeId = $this->inviteOfficeId($locked->sent_by !== null ? (int) $locked->sent_by : null);

            if (Admin::emailIsTaken($email, null, true, $inviteOfficeId)) {
                throw ValidationException::withMessages([
                    'email' => ['Email already exist in our crm. Pls try other.'],
                ]);
            }

            if (Admin::phoneIsTaken($phoneNational, null, true, $inviteOfficeId)) {
                throw ValidationException::withMessages([
                    'phone' => ['Contact number already exist in our crm. Pls try other.'],
                ]);
            }

            $payload['email'] = $email;
            $payload['phone'] = $phoneNational;

            $admin = $this->createLeadFromPayload($locked, $payload);
            $visit = $this->createWaitingOfficeVisit($admin, $locked);

            $locked->update([
                'lead_id' => $admin->id,
                'submitted_payload' => $payload,
                'used_at' => now(),
                'submitted_at' => now(),
                'ip_address' => $ip,
                'user_agent' => $userAgent,
            ]);

            return [
                'admin' => $admin,
                'visit' => $visit,
            ];
        });

        if ($result['visit'] instanceof CheckinLog) {
            $this->notifyReceptionOfWaitingVisit($result['admin'], $result['visit']);
        }

        return $result['admin'];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createLeadFromPayload(LeadMigrateInvite $invite, array $payload): Admin
    {
        $firstName = trim((string) ($payload['first_name'] ?? ''));
        $lastName = trim((string) ($payload['last_name'] ?? ''));
        $email = (string) $payload['email'];
        $phone = (string) $payload['phone'];
        $assigneeStaffId = $this->resolveAssigneeStaffId($invite->sent_by);

        $ref = $this->clientReferenceService->generateClientReference($firstName !== '' ? $firstName : 'Lead');

        $adminData = array_merge([
            'user_id' => $assigneeStaffId,
            'password' => Hash::make('LEAD_PLACEHOLDER'),
            'client_counter' => $ref['client_counter'],
            'client_id' => $ref['client_id'],
            'status' => LeadFollowUpNoteService::adminsStatusForLeadStatus('new'),
            'lead_status' => 'new',
            'followup_date' => null,
            'type' => 'lead',
            'is_archived' => 0,
            'is_deleted' => null,
            'verified' => 0,
            'cp_status' => 0,
            'cp_code_verify' => 0,
            'australian_study' => 0,
            'specialist_education' => 0,
            'regional_study' => 0,
            'is_company' => 0,
            'first_name' => $firstName !== '' ? $firstName : 'Unknown',
            'last_name' => $lastName,
            'gender' => null,
            'phone' => $phone,
            'email' => $email,
            'country_passport' => null,
            'visa_type' => null,
            'manual_form_fill' => 1,
            'source' => $invite->source,
            'created_at' => now(),
            'updated_at' => now(),
        ], $this->enquiryProfile->adminAttributesFromPayload($payload));

        if (Schema::hasColumn('admins', 'office_id')) {
            $adminData['office_id'] = BranchOffice::defaultOfficeIdForStaff(
                Staff::query()->find($assigneeStaffId)
            );
        }

        $adminId = DB::table('admins')->insertGetId($adminData);
        $admin = Admin::query()->findOrFail($adminId);

        ClientContact::create([
            'admin_id' => $assigneeStaffId,
            'client_id' => $admin->id,
            'contact_type' => PublicLeadInquiryService::FORM_CONTACT_TYPE,
            'phone' => $phone,
            'country_code' => '+61',
            'is_verified' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ClientEmail::create([
            'admin_id' => $assigneeStaffId,
            'client_id' => $admin->id,
            'email_type' => PublicLeadInquiryService::FORM_EMAIL_TYPE,
            'email' => $email,
            'is_verified' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->enquiryProfile->syncRelatedRecords($admin, $assigneeStaffId, $payload);

        $lead = Lead::query()->find($admin->id);
        if ($lead) {
            app(LeadFollowUpNoteService::class)->syncNotesForLead($lead, null);
        }

        return $admin->fresh() ?? $admin;
    }

    /**
     * Create an In Person Waiting row for the new migrate-lead (additive; does not change Create In Person).
     */
    private function createWaitingOfficeVisit(Admin $lead, LeadMigrateInvite $invite): ?CheckinLog
    {
        if (! Schema::hasTable('checkin_logs')) {
            return null;
        }

        $officeId = $this->resolveDefaultOfficeId();
        if ($officeId === null) {
            Log::warning('Migrate lead invite: skipped Waiting check-in because no office/branch was found', [
                'lead_id' => $lead->id,
                'invite_id' => $invite->id,
            ]);

            return null;
        }

        $assigneeStaffId = $this->resolveAssigneeStaffId($invite->sent_by);
        $purpose = trim((string) config('lead_migrate_invite.visit_purpose', 'Migration Client Enquiry'));

        $visit = CheckinLog::create([
            'client_id' => $lead->id,
            'user_id' => $assigneeStaffId,
            'visit_purpose' => $purpose !== '' ? $purpose : 'Migration Client Enquiry',
            'office' => $officeId,
            'contact_type' => 'Lead',
            'status' => 0,
            'date' => now()->toDateString(),
        ]);

        if (Schema::hasTable('checkin_histories')) {
            CheckinHistory::create([
                'subject' => 'Check-in created via migrate lead enquiry form',
                'created_by' => $assigneeStaffId,
                'checkin_id' => $visit->id,
            ]);
        }

        $sender = Staff::query()->find($invite->sent_by) ?? Staff::query()->find($assigneeStaffId);
        if ($sender instanceof Staff) {
            $receiverIds = array_unique(array_filter([
                $assigneeStaffId,
                (int) config('constants.reception_user_id', 0),
            ]));

            foreach ($receiverIds as $receiverId) {
                if ($receiverId <= 0) {
                    continue;
                }

                try {
                    $this->officeVisitNotifications->upsert(
                        $visit,
                        (int) $receiverId,
                        OfficeVisitNotificationService::ACTION_CHECKED_IN,
                        $sender,
                    );
                } catch (\Throwable $e) {
                    Log::warning('Migrate lead invite: office visit notification failed', [
                        'checkin_id' => $visit->id,
                        'receiver_id' => $receiverId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return $visit;
    }

    private function notifyReceptionOfWaitingVisit(Admin $lead, CheckinLog $visit): void
    {
        $email = $this->resolveReceptionEmail();
        if ($email === null) {
            Log::warning('Migrate lead invite: reception staff email missing; skipped waiting email', [
                'lead_id' => $lead->id,
                'checkin_id' => $visit->id,
                'reception_user_id' => (int) config('constants.reception_user_id', 0),
            ]);

            return;
        }

        $waitingUrl = $this->officeVisitNotifications->visitUrl($visit);

        try {
            $this->sendReceptionMailable($email, new LeadMigrateInviteReceptionMail($lead, $visit, $waitingUrl));
        } catch (\Throwable $e) {
            Log::error('Migrate lead invite: failed to email reception about waiting visit', [
                'lead_id' => $lead->id,
                'checkin_id' => $visit->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function sendReceptionMailable(string $email, LeadMigrateInviteReceptionMail $mailable): void
    {
        try {
            Mail::mailer('failover')->to($email)->send($mailable);
        } catch (\Throwable $e) {
            Log::warning('Migrate lead reception SES/failover send failed; retrying via Zoho', [
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            Mail::mailer('zoho')->to($email)->send($mailable);
        }
    }

    /**
     * Same reception staff as the rest of CRM (constants.reception_user_id → staff.email).
     */
    private function resolveReceptionEmail(): ?string
    {
        $receptionUserId = (int) config('constants.reception_user_id', 0);
        if ($receptionUserId <= 0) {
            return null;
        }

        $email = trim((string) (Staff::query()->whereKey($receptionUserId)->value('email') ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email;
        }

        return null;
    }

    private function inviteOfficeId(?int $sentBy): ?int
    {
        $staff = $sentBy !== null ? Staff::query()->find($sentBy) : null;

        return BranchOffice::defaultOfficeIdForStaff($staff);
    }

    private function resolveDefaultOfficeId(): ?int
    {
        $configured = config('lead_migrate_invite.default_office_id');
        if ($configured !== null && $configured !== '') {
            $officeId = (int) $configured;
            if ($officeId > 0 && Branch::query()->whereKey($officeId)->exists()) {
                return $officeId;
            }
        }

        if (! Schema::hasTable('branches')) {
            return null;
        }

        $first = Branch::query()->orderBy('id')->value('id');

        return $first ? (int) $first : null;
    }

    private function resolveAssigneeStaffId(?int $sentBy): int
    {
        if ($sentBy !== null && Staff::query()->whereKey($sentBy)->exists()) {
            return $sentBy;
        }

        return $this->publicLeadInquiryService->resolveDefaultAssigneeStaffId();
    }

    private function invalidateUnusedForContact(
        string $channel,
        ?string $email,
        ?string $phone,
        int $exceptId,
    ): void {
        $query = LeadMigrateInvite::query()
            ->where('channel', $channel)
            ->whereNull('used_at')
            ->whereNull('invalidated_at')
            ->where('id', '!=', $exceptId);

        if ($channel === LeadMigrateInviteChannels::CHANNEL_EMAIL && $email !== null) {
            $query->whereRaw('LOWER(TRIM(sent_to_email)) = ?', [Admin::normalizeEmailForUniqueness($email)]);
        }

        if ($channel === LeadMigrateInviteChannels::CHANNEL_SMS && $phone !== null) {
            $query->where('sent_to_phone', $phone);
        }

        $query->update(['invalidated_at' => now()]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function publicFormRules(): array
    {
        return array_merge([
            'first_name' => ['required', 'string', 'max:70'],
            'last_name' => ['required', 'string', 'max:70'],
            'phone' => ['required', 'string', 'max:25'],
            'email' => ['required', 'email', 'max:150'],
        ], LeadEnquiryProfileService::detailRules());
    }
}
