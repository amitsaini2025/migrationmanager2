<?php

namespace App\Models;

use App\Support\BranchOffice;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Kyslik\ColumnSortable\Sortable;
use Laravel\Sanctum\HasApiTokens;

class Admin extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, Sortable; // Add HasApiTokens

    /** Staff reminder on client/lead detail — never show modal again */
    public const GOOGLE_REVIEW_REMINDER_NOT_INTERESTED = 'not_interested';

    /** Client has left a review — never show modal again */
    public const GOOGLE_REVIEW_REMINDER_REVIEW_RECEIVED = 'review_received';

    // The authentication guard for admin
    protected $guard = 'admin';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'id',
        // Core Identity
        'first_name', 'last_name', 'email', 'password',
        // Role: deprecated for clients/leads (use type). Column kept for backward compat.
        'role',
        // Type: 'client' or 'lead' for CRM (replaces role=7 for clients/leads)
        'type',
        // CRM reference (unique per client/lead — format: PREFIX+YEAR+COUNTER)
        'client_id', 'client_counter',
        // Contact Information
        'phone', 'country_code',
        // Address
        'country', 'state', 'city', 'address', 'zip',
        // Profile (profile_img removed - use avatar.png)
        'status', 'verified',
        // Lead pipeline (admins.type = lead); clients may ignore
        'lead_status', 'followup_date', 'user_id', 'office_id',
        // Company Lead/Client Flag (company data stored in companies table)
        'is_company',
        // API/Service Tokens
        'service_token', 'token_generated_at',
        // Client Portal (for staff access)
        'cp_status', 'cp_random_code', 'cp_code_verify', 'cp_token_generated_at',
        // EOI Qualification Fields (for immigration points calculation)
        'australian_study', 'australian_study_date', 'specialist_education', 'specialist_education_date', 'regional_study', 'regional_study_date',
        // Verification (staff can verify documents / form details)
        'visa_expiry_verified_at', 'visa_expiry_verified_by',
        'details_verified_at', 'details_verified_by',
        // Archive fields
        'is_archived', 'archived_by', 'archived_on',
        // Legal CRM handoff (0 = not sent, 2 = pending cron, 1 = sent)
        'send_to_legal_crm',
        // Personal
        'gender',
        'marital_status',
        // Client/Lead Tags
        'tagname',
        // Google review staff reminder (client/lead detail)
        'google_review_reminder_status',
        'google_review_reminder_snooze_until',
        // Public inquiry form
        'manual_form_fill',
        'visa_type',
        'source',
        // Timestamps
        'created_at', 'updated_at',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token', 'cp_random_code',
    ];

    protected $casts = [
        'followup_date' => 'datetime',
        'google_review_reminder_snooze_until' => 'datetime',
        'archived_on' => 'datetime',
        'details_verified_at' => 'datetime',
        'visa_expiry_verified_at' => 'datetime',
    ];

    public $sortable = [
        'id',
        'client_id',
        'first_name',
        'last_name',
        'email',
        'status',
        'created_at',
        'updated_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (Admin $admin) {
            if ($admin->email !== null && $admin->email !== '') {
                $admin->email = self::sanitizeEmailAddress($admin->email);
            }

            BranchOffice::assignMelbourneIfOfficeUndefined($admin);
        });
    }

    public function countryData()
    {
        return $this->belongsTo('App\\Models\\Country', 'country');
    }

    // REMOVED: State model has been deleted
    // public function stateData()
    // {
    //     return $this->belongsTo('App\\Models\\State','state');
    // }
    public function usertype()
    {
        return $this->belongsTo('App\\Models\\UserRole', 'role', 'id');
    }

    /**
     * Get full name attribute
     */
    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Get avatar URL (replaces profile_img - uses static avatar.png).
     */
    public function getProfileImgAttribute(): string
    {
        return asset('img/avatar.png');
    }

    /**
     * Get age attribute - calculates from DOB on-the-fly
     * Falls back to stored age if DOB is not available
     * Always returns accurate age when DOB exists
     *
     * @return string|null
     */
    public function getAgeAttribute($value)
    {
        // If DOB exists, calculate age on-the-fly (always accurate)
        if ($this->dob && $this->dob !== null) {
            try {
                $dobDate = Carbon::parse($this->dob);
                $now = Carbon::now();

                // Don't calculate for future dates
                if ($dobDate->isFuture()) {
                    return $value; // Return stored value or null
                }

                $diff = $now->diff($dobDate);

                return $diff->y.' years '.$diff->m.' months';
            } catch (\Exception $e) {
                // If calculation fails, return stored value
                return $value;
            }
        }

        // If no DOB, return stored age value (or null)
        return $value;
    }

    // ============================================================
    // STAFF RELATIONSHIPS (agent_id, created_by, verified_by reference admins or staff)
    // ============================================================

    /**
     * Staff member who archived this client/lead.
     */
    public function archivedByStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'archived_by');
    }

    /**
     * Get the clients assigned to this staff member (as agent)
     */
    public function assignedClients(): HasMany
    {
        return $this->hasMany(Admin::class, 'agent_id');
    }

    /**
     * Get the documents created by this staff member
     */
    public function createdDocuments(): HasMany
    {
        return $this->hasMany(Document::class, 'created_by');
    }

    /**
     * Alias for createdDocuments() - for backward compatibility
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'created_by');
    }

    /**
     * Get DOB verifications done by this staff member
     */
    public function dobVerifications(): HasMany
    {
        return $this->hasMany(Admin::class, 'dob_verified_by');
    }

    /**
     * Get phone verifications done by this staff member
     */
    public function phoneVerifications(): HasMany
    {
        return $this->hasMany(Admin::class, 'phone_verified_by');
    }

    /**
     * Get visa expiry verifications done by this staff member
     */
    public function visaExpiryVerifications(): HasMany
    {
        return $this->hasMany(Admin::class, 'visa_expiry_verified_by');
    }

    /**
     * Staff member who last verified this client/company form details.
     */
    public function detailsVerifiedByStaff()
    {
        return $this->belongsTo(Staff::class, 'details_verified_by');
    }

    /**
     * Get the EOI/ROI references for this client
     * Note: Admins table also stores client records
     */
    public function eoiReferences(): HasMany
    {
        return $this->hasMany(ClientEoiReference::class, 'client_id');
    }

    // ============================================================
    // CLIENT RELATIONSHIPS (For Immigration/EOI Data)
    // ============================================================

    /**
     * Get the partner/spouse details for this client
     * Used for EOI points calculation
     */
    public function partner()
    {
        return $this->hasOne(ClientSpouseDetail::class, 'client_id');
    }

    /**
     * Get the test scores (IELTS, PTE, TOEFL, etc.) for this client
     * Used for English proficiency points calculation
     */
    public function testScores(): HasMany
    {
        return $this->hasMany(ClientTestScore::class, 'client_id');
    }

    /**
     * Get the occupations/skills assessments for this client
     * Used for occupation and work experience points calculation
     */
    public function occupations(): HasMany
    {
        return $this->hasMany(ClientOccupation::class, 'client_id');
    }

    /**
     * Get the qualifications for this client
     * Used for education points calculation
     */
    public function qualifications(): HasMany
    {
        return $this->hasMany(ClientQualification::class, 'client_id');
    }

    /**
     * Get the work experiences for this client
     * Used for employment points calculation
     */
    public function experiences(): HasMany
    {
        return $this->hasMany(ClientExperience::class, 'client_id');
    }

    /**
     * Get the relationships (partner, children, parents, etc.) for this client
     * Used for family member information
     */
    public function relationships(): HasMany
    {
        return $this->hasMany(ClientRelationship::class, 'client_id');
    }

    // ============================================================
    // COMPANY LEAD/CLIENT RELATIONSHIPS
    // ============================================================

    /**
     * Get the client matters for this client.
     */
    public function clientMatters(): HasMany
    {
        return $this->hasMany(ClientMatter::class, 'client_id');
    }

    /**
     * Lead branch. Clients keep branch on each matter.
     */
    public function office(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'office_id');
    }

    /**
     * Get the company data for this admin (if it's a company)
     */
    public function company()
    {
        return $this->hasOne(Company::class, 'admin_id', 'id');
    }

    /**
     * Get companies where this person is the contact person
     */
    public function companiesAsContactPerson()
    {
        return $this->hasMany(Company::class, 'contact_person_id', 'id');
    }

    /**
     * Employer nominations listing this client/lead as the nominated person.
     */
    public function companyNominationsAsNominee(): HasMany
    {
        return $this->hasMany(CompanyNomination::class, 'nominated_client_id', 'id')
            ->orderBy('sort_order');
    }

    /**
     * Check if this is a company
     */
    public function isCompany(): bool
    {
        return (bool) $this->is_company;
    }

    /**
     * Align admins.type with lifecycle: a lead with at least one active client_matter should be a client.
     * Used when matters are created/saved and for one-off backfills (visa sheets read type for is_lead).
     */
    public static function promoteLeadWithActiveMatterToClient(int $adminId): bool
    {
        $admin = static::query()->whereKey($adminId)->first();
        if (! $admin || $admin->type !== 'lead') {
            return false;
        }

        $hasActive = ClientMatter::query()
            ->where('client_id', $adminId)
            ->where('matter_status', 1)
            ->exists();
        if (! $hasActive) {
            return false;
        }

        $admin->type = 'client';
        $admin->lead_status = 'converted';
        if ((string) ($admin->status ?? '') !== '1') {
            $admin->status = '1';
        }

        return $admin->save();
    }

    /**
     * Get display name (company name or personal name)
     * For companies: "Company Name (Contact: Person Name)"
     * For personal: "First Name Last Name"
     */
    public function getDisplayNameAttribute(): string
    {
        if ($this->is_company && $this->company) {
            $companyName = $this->company->company_name ?? 'Unnamed Company';
            if ($this->company->contactPerson) {
                $contactName = trim($this->company->contactPerson->first_name.' '.$this->company->contactPerson->last_name);

                return "{$companyName} (Contact: {$contactName})";
            }

            return $companyName;
        }

        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Get company name or fallback to personal name
     */
    public function getCompanyNameOrPersonalNameAttribute(): string
    {
        if ($this->is_company && $this->company) {
            return $this->company->company_name ?? 'Unnamed Company';
        }

        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Get company name from companies table (for clients with is_company=1).
     */
    public function getCompanyNameAttribute(): ?string
    {
        return $this->company?->company_name;
    }

    /**
     * Get company website from companies table.
     */
    public function getCompanyWebsiteAttribute(): ?string
    {
        return $this->company?->company_website;
    }

    /**
     * Normalize an email for storage/outbound use.
     * Trims whitespace and trailing punctuation (e.g. "user@gmail.com.").
     */
    public static function sanitizeEmailAddress(?string $email): string
    {
        $email = trim((string) $email);
        // Paste / sentence-ending periods and similar punctuation after the address
        $email = rtrim($email, '.,;:');

        return trim($email);
    }

    /**
     * Lowercase + trimmed email for uniqueness comparisons.
     */
    public static function normalizeEmailForUniqueness(?string $email): string
    {
        return strtolower(self::sanitizeEmailAddress($email));
    }

    /**
     * Digits-only phone for uniqueness (ignores spaces, dashes, and other separators).
     */
    public static function normalizePhoneDigitsForUniqueness(?string $phone): string
    {
        return preg_replace('/\D+/', '', (string) $phone) ?? '';
    }

    /**
     * SQL expression that strips separators from a phone column (sqlite- and pgsql-safe).
     */
    public static function phoneDigitsSqlExpression(string $column): string
    {
        if (! in_array($column, ['phone'], true)) {
            throw new \InvalidArgumentException('Unsupported phone column for uniqueness matching.');
        }

        $driver = DB::connection()->getDriverName();
        if ($driver === 'pgsql') {
            return "regexp_replace(COALESCE({$column}, ''), '[^0-9]', '', 'g')";
        }

        return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE({$column}, ''), ' ', ''), '-', ''), '(', ''), ')', ''), '.', ''), '+', '')";
    }

    /**
     * Active CRM records only (not archived, not soft-deleted).
     *
     * @param  Builder<Admin>|\Illuminate\Database\Query\Builder  $query
     * @return Builder<Admin>|\Illuminate\Database\Query\Builder
     */
    public static function constrainToActiveCrmRecords($query)
    {
        return $query
            ->whereNull('is_deleted')
            ->where(function ($q): void {
                $q->whereNull('is_archived')->orWhere('is_archived', 0);
            });
    }

    /**
     * Keep a query on one branch. Leads follow office_id. Clients follow matter offices.
     * Records with no working branch default to Melbourne.
     *
     * @param  Builder<Admin>|\Illuminate\Database\Query\Builder  $query
     * @return Builder<Admin>|\Illuminate\Database\Query\Builder
     */
    public static function constrainToOffice($query, ?int $officeId)
    {
        if (! Schema::hasColumn((new static)->getTable(), 'office_id')) {
            return $query;
        }

        $officeId = BranchOffice::officeIdOrMelbourne($officeId);
        if ($officeId === null) {
            return $query;
        }

        $melbourneId = BranchOffice::melbourneId();
        $isMelbourne = $melbourneId !== null && $officeId === $melbourneId;
        $workingIds = BranchOffice::workingOfficeIds();

        return $query->where(function ($officeQuery) use ($officeId, $isMelbourne, $workingIds): void {
            $officeQuery->where(function ($leadQuery) use ($officeId, $isMelbourne, $workingIds): void {
                $leadQuery->where(function ($typeQuery): void {
                    $typeQuery->where('type', 'lead')->orWhereNull('type')->orWhereNotIn('type', ['client', 'lead']);
                })->where(function ($leadOffice) use ($officeId, $isMelbourne, $workingIds): void {
                    $leadOffice->where('office_id', $officeId);
                    if ($isMelbourne) {
                        $leadOffice->orWhereNull('office_id')->orWhere('office_id', 0);
                        if ($workingIds !== []) {
                            $leadOffice->orWhereNotIn('office_id', $workingIds);
                        }
                    }
                });
            })->orWhere(function ($clientQuery) use ($officeId, $isMelbourne, $workingIds): void {
                $clientQuery->where('type', 'client');
                $clientQuery->where(function ($membership) use ($officeId, $isMelbourne, $workingIds): void {
                    if (Schema::hasTable('client_matters') && Schema::hasColumn('client_matters', 'office_id')) {
                        $membership->whereExists(function ($exists) use ($officeId): void {
                            $exists->selectRaw('1')
                                ->from('client_matters')
                                ->whereColumn('client_matters.client_id', 'admins.id')
                                ->where('client_matters.office_id', $officeId);
                        });
                    }

                    $membership->orWhere(function ($noWorkingMatter) use ($officeId, $isMelbourne, $workingIds): void {
                        if (Schema::hasTable('client_matters') && Schema::hasColumn('client_matters', 'office_id')) {
                            $noWorkingMatter->whereNotExists(function ($exists) use ($workingIds): void {
                                $exists->selectRaw('1')
                                    ->from('client_matters')
                                    ->whereColumn('client_matters.client_id', 'admins.id');
                                if ($workingIds !== []) {
                                    $exists->whereIn('client_matters.office_id', $workingIds);
                                }
                            });
                        }

                        $noWorkingMatter->where(function ($clientOffice) use ($officeId, $isMelbourne, $workingIds): void {
                            $clientOffice->where('office_id', $officeId);
                            if ($isMelbourne) {
                                $clientOffice->orWhereNull('office_id')->orWhere('office_id', 0);
                                if ($workingIds !== []) {
                                    $clientOffice->orWhereNotIn('office_id', $workingIds);
                                }
                            }
                        });
                    });
                });
            });
        });
    }

    /**
     * Offices that own this client or lead for uniqueness checks.
     *
     * @return list<int>
     */
    public static function uniquenessOfficeIdsForRecord(?self $record, mixed $fallbackOfficeId = null): array
    {
        if ($record !== null && ($record->type ?? '') === 'client' && Schema::hasTable('client_matters') && Schema::hasColumn('client_matters', 'office_id')) {
            $matterOfficeIds = ClientMatter::query()
                ->where('client_id', $record->id)
                ->whereNotNull('office_id')
                ->pluck('office_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn (int $id) => BranchOffice::isWorkingOfficeId($id))
                ->unique()
                ->values()
                ->all();

            if ($matterOfficeIds !== []) {
                return $matterOfficeIds;
            }
        }

        $resolved = BranchOffice::officeIdOrMelbourne($record?->office_id ?? $fallbackOfficeId);

        return $resolved !== null ? [$resolved] : [];
    }

    /**
     * @param  int|list<int>|null  $officeId
     * @return list<int>
     */
    public static function uniquenessOfficeIds(int|array|null $officeId): array
    {
        if (! Schema::hasColumn((new static)->getTable(), 'office_id')) {
            return [];
        }

        $rawIds = is_array($officeId) ? $officeId : [$officeId];
        $resolved = [];
        foreach ($rawIds as $id) {
            $office = BranchOffice::officeIdOrMelbourne($id);
            if ($office !== null) {
                $resolved[] = $office;
            }
        }

        return array_values(array_unique($resolved));
    }

    /**
     * @param  Builder<Admin>|\Illuminate\Database\Query\Builder  $query
     * @param  list<int>  $officeIds
     */
    private static function constrainUniquenessQueryToOffices($query, array $officeIds): void
    {
        if ($officeIds === []) {
            return;
        }

        $query->where(function ($officeQuery) use ($officeIds): void {
            foreach ($officeIds as $index => $officeId) {
                $method = $index === 0 ? 'where' : 'orWhere';
                $officeQuery->{$method}(function ($inner) use ($officeId): void {
                    self::constrainToOffice($inner, $officeId);
                });
            }
        });
    }

    /**
     * Whether this email is already stored on another client/lead (admins.email or client_emails).
     *
     * @param  bool  $onlyActiveRecords  When true, ignore archived / soft-deleted owners.
     * @param  int|list<int>|null  $officeId  Limit the check to these branches. Null defaults to Melbourne.
     */
    public static function emailIsTaken(string $email, ?int $excludeAdminId = null, bool $onlyActiveRecords = false, int|array|null $officeId = null): bool
    {
        $normalized = self::normalizeEmailForUniqueness($email);
        if ($normalized === '') {
            return false;
        }

        $officeIds = self::uniquenessOfficeIds($officeId);

        $admins = static::query()
            ->whereRaw("LOWER(TRIM(COALESCE(email, ''))) = ?", [$normalized]);
        if ($onlyActiveRecords) {
            self::constrainToActiveCrmRecords($admins);
        }
        if ($excludeAdminId !== null) {
            $admins->where('id', '!=', $excludeAdminId);
        }
        self::constrainUniquenessQueryToOffices($admins, $officeIds);
        if ($admins->exists()) {
            return true;
        }

        $extras = ClientEmail::query()
            ->whereRaw("LOWER(TRIM(COALESCE(email, ''))) = ?", [$normalized]);
        $extras->whereExists(function ($q) use ($onlyActiveRecords, $officeIds): void {
            $q->selectRaw('1')
                ->from('admins')
                ->whereColumn('admins.id', 'client_emails.client_id');
            if ($onlyActiveRecords) {
                self::constrainToActiveCrmRecords($q);
            }
            self::constrainUniquenessQueryToOffices($q, $officeIds);
        });
        if ($excludeAdminId !== null) {
            $extras->where('client_id', '!=', $excludeAdminId);
        }

        return $extras->exists();
    }

    /**
     * Whether this phone is already stored on another client/lead (admins.phone or client_contacts).
     *
     * @param  bool  $onlyActiveRecords  When true, ignore archived / soft-deleted owners.
     * @param  int|list<int>|null  $officeId  Limit the check to these branches. Null defaults to Melbourne.
     */
    public static function phoneIsTaken(string $phone, ?int $excludeAdminId = null, bool $onlyActiveRecords = false, int|array|null $officeId = null): bool
    {
        $digits = self::normalizePhoneDigitsForUniqueness($phone);
        if ($digits === '') {
            return false;
        }

        $expr = self::phoneDigitsSqlExpression('phone');
        $officeIds = self::uniquenessOfficeIds($officeId);

        $admins = static::query()->whereRaw($expr.' = ?', [$digits]);
        if ($onlyActiveRecords) {
            self::constrainToActiveCrmRecords($admins);
        }
        if ($excludeAdminId !== null) {
            $admins->where('id', '!=', $excludeAdminId);
        }
        self::constrainUniquenessQueryToOffices($admins, $officeIds);
        if ($admins->exists()) {
            return true;
        }

        $contacts = ClientContact::query()->whereRaw($expr.' = ?', [$digits]);
        $contacts->whereExists(function ($q) use ($onlyActiveRecords, $officeIds): void {
            $q->selectRaw('1')
                ->from('admins')
                ->whereColumn('admins.id', 'client_contacts.client_id');
            if ($onlyActiveRecords) {
                self::constrainToActiveCrmRecords($q);
            }
            self::constrainUniquenessQueryToOffices($q, $officeIds);
        });
        if ($excludeAdminId !== null) {
            $contacts->where('client_id', '!=', $excludeAdminId);
        }

        return $contacts->exists();
    }

    /**
     * Find any client/lead by case-insensitive trimmed email (admins.email or client_emails).
     */
    public static function findClientOrLeadByNormalizedEmail(?string $email): ?self
    {
        $normalized = self::normalizeEmailForUniqueness($email);
        if ($normalized === '') {
            return null;
        }

        $person = static::query()
            ->whereIn('type', ['client', 'lead'])
            ->whereRaw("LOWER(TRIM(COALESCE(email, ''))) = ?", [$normalized])
            ->first();
        if ($person) {
            return $person;
        }

        $row = ClientEmail::query()
            ->whereRaw("LOWER(TRIM(COALESCE(email, ''))) = ?", [$normalized])
            ->first();
        if (! $row) {
            return null;
        }

        $person = static::query()->find($row->client_id);
        if ($person && in_array($person->type ?? '', ['client', 'lead'], true)) {
            return $person;
        }

        return null;
    }

    /**
     * Find any client/lead by digit phone, including common AU 04 / +61 variants.
     */
    public static function findClientOrLeadByNormalizedPhone(?string $phone): ?self
    {
        foreach (self::phoneDigitMatchVariants($phone) as $digits) {
            $expr = self::phoneDigitsSqlExpression('phone');
            $person = static::query()
                ->whereIn('type', ['client', 'lead'])
                ->whereRaw($expr.' = ?', [$digits])
                ->first();
            if ($person) {
                return $person;
            }

            $contact = ClientContact::query()->whereRaw($expr.' = ?', [$digits])->first();
            if ($contact) {
                $person = static::query()->find($contact->client_id);
                if ($person && in_array($person->type ?? '', ['client', 'lead'], true)) {
                    return $person;
                }
            }
        }

        return null;
    }

    /**
     * Digit strings to try when matching a phone (spaces/dashes stripped, plus AU 0/61 variants).
     *
     * @return array<int, string>
     */
    public static function phoneDigitMatchVariants(?string $phone): array
    {
        $digits = self::normalizePhoneDigitsForUniqueness($phone);
        if ($digits === '') {
            return [];
        }

        $variants = [$digits];
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            $national = substr($digits, 1);
            $variants[] = '61'.$national;
            // Also match rows stored without the leading 0 (e.g. 412264458).
            if (preg_match('/^[23478]/', $national) === 1) {
                $variants[] = $national;
            }
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '61')) {
            $national = substr($digits, 2);
            $variants[] = '0'.$national;
            if (strlen($national) === 9 && preg_match('/^[23478]/', $national) === 1) {
                $variants[] = $national;
            }
        }
        // AU national without leading 0 (mobile 4… or landline 2/3/7/8…).
        if (strlen($digits) === 9 && preg_match('/^[23478]/', $digits) === 1) {
            $variants[] = '61'.$digits;
            $variants[] = '0'.$digits;
        }

        return array_values(array_unique($variants));
    }

    /**
     * Find a personal client/lead by normalized phone, then email.
     *
     * @param  int|list<int>|null  $officeId
     */
    public static function findPersonalClientOrLeadByNormalizedContact(?string $phone, ?string $email, int|array|null $officeId = null): ?self
    {
        $phone = trim((string) $phone);
        $email = trim((string) $email);
        $officeIds = self::uniquenessOfficeIds($officeId);

        if ($phone !== '') {
            $digits = self::normalizePhoneDigitsForUniqueness($phone);
            if ($digits !== '') {
                $expr = self::phoneDigitsSqlExpression('phone');
                $personQuery = static::query()
                    ->whereIn('type', ['client', 'lead'])
                    ->where('is_company', false)
                    ->whereRaw($expr.' = ?', [$digits]);
                self::constrainUniquenessQueryToOffices($personQuery, $officeIds);
                $person = $personQuery->first();
                if ($person) {
                    return $person;
                }

                $contactQuery = ClientContact::query()->whereRaw($expr.' = ?', [$digits]);
                $contactQuery->whereExists(function ($q) use ($officeIds): void {
                    $q->selectRaw('1')
                        ->from('admins')
                        ->whereColumn('admins.id', 'client_contacts.client_id');
                    self::constrainUniquenessQueryToOffices($q, $officeIds);
                });
                $contact = $contactQuery->first();
                if ($contact) {
                    $person = static::query()->find($contact->client_id);
                    if ($person && ! ($person->is_company ?? false) && in_array($person->type ?? '', ['client', 'lead'], true)) {
                        return $person;
                    }
                }
            }
        }

        if ($email !== '') {
            $normalized = self::normalizeEmailForUniqueness($email);
            if ($normalized !== '') {
                $personQuery = static::query()
                    ->whereIn('type', ['client', 'lead'])
                    ->where('is_company', false)
                    ->whereRaw("LOWER(TRIM(COALESCE(email, ''))) = ?", [$normalized]);
                self::constrainUniquenessQueryToOffices($personQuery, $officeIds);
                $person = $personQuery->first();
                if ($person) {
                    return $person;
                }

                $emailQuery = ClientEmail::query()
                    ->whereRaw("LOWER(TRIM(COALESCE(email, ''))) = ?", [$normalized]);
                $emailQuery->whereExists(function ($q) use ($officeIds): void {
                    $q->selectRaw('1')
                        ->from('admins')
                        ->whereColumn('admins.id', 'client_emails.client_id');
                    self::constrainUniquenessQueryToOffices($q, $officeIds);
                });
                $row = $emailQuery->first();
                if ($row) {
                    $person = static::query()->find($row->client_id);
                    if ($person && ! ($person->is_company ?? false) && in_array($person->type ?? '', ['client', 'lead'], true)) {
                        return $person;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Primary contact used as the compose To address for a company client.
     * Person clients return null so existing recipient behavior stays in place.
     *
     * @return array{id: int, name: string, email: string, status: string}|null
     */
    public function composePrimaryContactRecipient(): ?array
    {
        if (! $this->isCompany()) {
            return null;
        }

        $this->loadMissing('company.contactPerson');
        $contact = $this->company?->contactPerson;
        if (! $contact) {
            return null;
        }

        $email = self::sanitizeEmailAddress($contact->email ?? '');
        if ($email === '' || self::isInternalPlaceholderEmail($email)) {
            return null;
        }

        $name = trim(($contact->first_name ?? '').' '.($contact->last_name ?? ''));

        return [
            'id' => (int) $contact->id,
            'name' => $name !== '' ? $name : $email,
            'email' => $email,
            'status' => 'Client',
        ];
    }

    /**
     * Placeholder emails stored on company admin rows when the real email
     * already exists (admins.email unique). Not valid for outbound mail.
     */
    public static function isInternalPlaceholderEmail(?string $email): bool
    {
        $email = strtolower(self::sanitizeEmailAddress($email));

        return $email === '' || str_ends_with($email, '@lead.internal');
    }

    /**
     * First deliverable (non-placeholder) email for this client/lead.
     * Order: admins.email → client_emails → company contact person.
     */
    public function resolveDeliverableEmail(): ?string
    {
        $candidates = [];

        $primary = self::sanitizeEmailAddress($this->email ?? '');
        if ($primary !== '') {
            $candidates[] = $primary;
        }

        $rows = ClientEmail::where('client_id', $this->id)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderByRaw("CASE WHEN email_type = 'Personal' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->pluck('email');

        foreach ($rows as $rowEmail) {
            $candidates[] = self::sanitizeEmailAddress($rowEmail);
        }

        if ($this->isCompany()) {
            $this->loadMissing('company.contactPerson');
            $contact = $this->company?->contactPerson;
            if ($contact) {
                $cpEmail = self::sanitizeEmailAddress($contact->email ?? '');
                if ($cpEmail !== '') {
                    $candidates[] = $cpEmail;
                }
                $cpRows = ClientEmail::where('client_id', $contact->id)
                    ->whereNotNull('email')
                    ->where('email', '!=', '')
                    ->orderBy('id')
                    ->pluck('email');
                foreach ($cpRows as $rowEmail) {
                    $candidates[] = self::sanitizeEmailAddress($rowEmail);
                }
            }
        }

        foreach ($candidates as $candidate) {
            if ($candidate !== '' && ! self::isInternalPlaceholderEmail($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Email + display name for signature / outbound client mail.
     *
     * @return array{email: string, name: string}|null
     */
    public function resolveSigningRecipient(): ?array
    {
        $email = $this->resolveDeliverableEmail();
        if ($email === null) {
            return null;
        }

        $name = trim((string) (($this->first_name ?? '').' '.($this->last_name ?? '')));

        if ($this->isCompany()) {
            $this->loadMissing('company.contactPerson');
            $contact = $this->company?->contactPerson;
            if ($contact) {
                $cpName = trim((string) (($contact->first_name ?? '').' '.($contact->last_name ?? '')));
                if ($cpName !== '') {
                    $name = $cpName;
                }
            }
            if ($name === '') {
                $name = (string) ($this->company_name ?? '');
            }
        }

        if ($name === '') {
            $name = $email;
        }

        return ['email' => $email, 'name' => $name];
    }

    /**
     * send_to_legal_crm values on admins.
     * 0 = not synced, 2 = pending, 1 = synced to Legal CRM (as a Legal Lead).
     */
    public const LEGAL_CRM_NOT_SENT = 0;

    public const LEGAL_CRM_SENT = 1;

    public const LEGAL_CRM_PENDING = 2;

    /**
     * Mark record as synced to Legal CRM (send_to_legal_crm = 1).
     */
    public function markSentToLegalCrm(): bool
    {
        $this->send_to_legal_crm = self::LEGAL_CRM_SENT;

        return $this->save();
    }

    /**
     * Mark record as pending Legal CRM sync (send_to_legal_crm = 2).
     */
    public function markPendingForLegalCrm(): bool
    {
        $this->send_to_legal_crm = self::LEGAL_CRM_PENDING;

        return $this->save();
    }

    /**
     * Whether this record has been synced to Legal CRM.
     */
    public function isSentToLegalCrm(): bool
    {
        return (int) ($this->send_to_legal_crm ?? 0) === self::LEGAL_CRM_SENT;
    }

    /**
     * Whether this record is pending Legal CRM sync.
     */
    public function isPendingLegalCrm(): bool
    {
        return (int) ($this->send_to_legal_crm ?? 0) === self::LEGAL_CRM_PENDING;
    }
}
