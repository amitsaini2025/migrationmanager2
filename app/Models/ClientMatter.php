<?php

namespace App\Models;

use App\Services\VisaSheetService;
use App\Support\BranchOffice;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Kyslik\ColumnSortable\Sortable;

class ClientMatter extends Model
{
    use Notifiable;
    use Sortable;

    /**
     * The table associated with the model.
     */
    protected $table = 'client_matters';

    protected static function booted(): void
    {
        static::saving(function (ClientMatter $matter) {
            BranchOffice::assignMelbourneIfOfficeUndefined($matter);
        });
    }

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'deadline' => 'date',
        'lodgement_date' => 'datetime',
        'lmt_required' => 'boolean',
        'lmt_start_date' => 'date',
        'lmt_end_date' => 'date',
        'lmt_use_advertisements' => 'boolean',
        'lmt_ad1_opened_on' => 'date',
        'lmt_ad1_closed_on' => 'date',
        'lmt_ad2_opened_on' => 'date',
        'lmt_ad2_closed_on' => 'date',
        'eoi_workflow_data' => 'array',
        'visa_workflow_data' => 'array',
    ];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'client_id',
        'office_id',
        'sel_migration_agent',
        'sel_person_responsible',
        'sel_person_assisting',
        'workflow_stage_id',
        'workflow_id',
        'decision_outcome',
        'decision_note',
        'matter_status',
        'deadline',
        'lodgement_date',
        'client_unique_matter_no',
        'sel_matter_id',
        'updated_at_type',
        // Reference fields
        'department_reference',
        'other_reference',
        // Labour Market Testing (matter-specific; company clients in UI)
        'lmt_required',
        'lmt_start_date',
        'lmt_end_date',
        'lmt_notes',
        'lmt_password',
        'lmt_use_advertisements',
        'lmt_ad1_publication',
        'lmt_ad1_opened_on',
        'lmt_ad1_closed_on',
        'lmt_ad1_document_id',
        'lmt_ad2_publication',
        'lmt_ad2_opened_on',
        'lmt_ad2_closed_on',
        'lmt_ad2_document_id',
        'eoi_workflow_data',
        'visa_workflow_data',
    ];

    /**
     * Get the client that owns the matter.
     */
    public function client()
    {
        return $this->belongsTo(Admin::class, 'client_id');
    }

    /**
     * Get the migration agent assigned to the matter.
     */
    public function migrationAgent()
    {
        return $this->belongsTo(Staff::class, 'sel_migration_agent');
    }

    /**
     * Get the person responsible for the matter.
     */
    public function personResponsible()
    {
        return $this->belongsTo(Staff::class, 'sel_person_responsible');
    }

    /**
     * Get the person assisting with the matter.
     */
    public function personAssisting()
    {
        return $this->belongsTo(Staff::class, 'sel_person_assisting');
    }

    /**
     * Get the workflow stage for the matter.
     */
    public function workflowStage()
    {
        return $this->belongsTo(WorkflowStage::class, 'workflow_stage_id');
    }

    /**
     * Get the workflow for this matter (per-matter workflow template).
     */
    public function workflow()
    {
        return $this->belongsTo(Workflow::class, 'workflow_id');
    }

    /**
     * Stages belonging to this matter's workflow template (workflow_stages.workflow_id = client_matters.workflow_id).
     */
    public function workflowStages()
    {
        return $this->hasMany(WorkflowStage::class, 'workflow_id', 'workflow_id')
            ->orderByRaw('COALESCE(sort_order, id) ASC');
    }

    /**
     * Get the matter type.
     */
    public function matter()
    {
        return $this->belongsTo(Matter::class, 'sel_matter_id');
    }

    /**
     * Alias for matter() - for consistency in views
     */
    public function matterType()
    {
        return $this->belongsTo(Matter::class, 'sel_matter_id');
    }

    /**
     * Alias of matter() for callers that still use a visa_type_id foreign key name.
     * client_matters stores that value in sel_matter_id.
     */
    public function visaType(): BelongsTo
    {
        return $this->belongsTo(Matter::class, 'sel_matter_id');
    }

    /**
     * Label for matter dropdowns, e.g. "Skill in Demand...(SIDCoreSkills_1)".
     */
    public function dropdownLabel(): string
    {
        $matterName = 'General Matter';
        $selMatterId = (int) ($this->sel_matter_id ?? 0);
        $title = $this->matter?->title;
        if ($selMatterId !== 1 && filled($title)) {
            $matterName = $title;
        }

        $ref = trim((string) ($this->client_unique_matter_no ?? ''));

        return $ref !== '' ? "{$matterName}({$ref})" : $matterName;
    }

    /**
     * @param  Builder  $query
     */
    public function newEloquentBuilder($query): ClientMatterBuilder
    {
        return new ClientMatterBuilder($query);
    }

    /**
     * @param  string  $column
     */
    public function qualifyColumn($column)
    {
        if ($column === 'visa_type_id') {
            $column = 'sel_matter_id';
        }

        return parent::qualifyColumn($column);
    }

    public function getVisaTypeIdAttribute(): mixed
    {
        return $this->attributes['visa_type_id'] ?? $this->attributes['sel_matter_id'] ?? null;
    }

    /**
     * Get the office that handles this matter.
     */
    public function office()
    {
        return $this->belongsTo(Branch::class, 'office_id');
    }

    /**
     * Get the notes for the matter.
     */
    public function notes()
    {
        return $this->hasMany(Note::class, 'client_id', 'client_id');
    }

    /**
     * Get the mail reports for the matter.
     */
    public function mailReports()
    {
        return $this->hasMany(EmailLog::class, 'client_matter_id');
    }

    /**
     * Get the documents for this matter.
     */
    public function documents()
    {
        return $this->hasMany(Document::class, 'client_matter_id');
    }

    /**
     * Get the receipts/financial transactions for this matter.
     */
    public function receipts()
    {
        return $this->hasMany(AccountClientReceipt::class, 'client_matter_id');
    }

    // ============================================
    // SCOPES FOR QUERYING
    // ============================================

    /**
     * Scope to filter matters by office.
     */
    public function scopeByOffice(EloquentBuilder $query, int|string $officeId): EloquentBuilder
    {
        return $query->where('office_id', $officeId);
    }

    /**
     * Scope to get active matters only.
     */
    public function scopeActive(EloquentBuilder $query): EloquentBuilder
    {
        return $query->where('matter_status', 1);
    }

    /**
     * Scope to get inactive matters only.
     */
    public function scopeInactive(EloquentBuilder $query): EloquentBuilder
    {
        return $query->where('matter_status', '!=', 1);
    }

    /**
     * Scope to get matters without office assigned.
     */
    public function scopeWithoutOffice(EloquentBuilder $query): EloquentBuilder
    {
        return $query->whereNull('office_id');
    }

    /**
     * Scope to get matters with office assigned.
     */
    public function scopeWithOffice(EloquentBuilder $query): EloquentBuilder
    {
        return $query->whereNotNull('office_id');
    }

    /**
     * Match My Day file search: matter no, client unique id, combined
     * client_id-matter_no, client name, or matter title.
     */
    public function scopeMatchingFileSearch(EloquentBuilder $query, string $q): EloquentBuilder
    {
        $q = trim($q);
        if ($q === '') {
            return $query->whereRaw('0 = 1');
        }

        $like = '%'.mb_strtolower($q).'%';

        return $query->where(function ($builder) use ($like, $q) {
            $builder->whereRaw('LOWER(client_unique_matter_no) LIKE ?', [$like])
                ->orWhereHas('client', function ($client) use ($like) {
                    $client->whereRaw('LOWER(first_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$like])
                        ->orWhereRaw("LOWER(CONCAT(COALESCE(first_name,''), ' ', COALESCE(last_name,''))) LIKE ?", [$like])
                        ->orWhereRaw('LOWER(client_id) LIKE ?', [$like]);
                })
                ->orWhereHas('matter', function ($matter) use ($like) {
                    $matter->whereRaw('LOWER(title) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(nick_name) LIKE ?', [$like]);
                });

            $dash = mb_strpos($q, '-');
            if ($dash === false) {
                return;
            }

            $clientCode = trim(mb_substr($q, 0, $dash));
            $matterNo = trim(mb_substr($q, $dash + 1));
            if ($clientCode === '' || $matterNo === '') {
                return;
            }

            $builder->orWhere(function ($both) use ($clientCode, $matterNo) {
                $both->whereRaw('LOWER(client_unique_matter_no) LIKE ?', ['%'.mb_strtolower($matterNo).'%'])
                    ->whereHas('client', function ($client) use ($clientCode) {
                        $client->whereRaw('LOWER(client_id) LIKE ?', ['%'.mb_strtolower($clientCode).'%']);
                    });
            });
        });
    }

    // ============================================
    // ACCESSORS & HELPERS
    // ============================================

    /**
     * Get the office name for this matter.
     */
    public function getOfficeNameAttribute()
    {
        return $this->office ? $this->office->office_name : 'No Office';
    }

    /**
     * Check if matter has office assigned.
     */
    public function hasOffice()
    {
        return ! is_null($this->office_id);
    }

    /**
     * Check if this client matter is a TR (Temporary Residence) matter.
     * Used for TR sheet integration (e.g. when checklist is sent).
     */
    public function isTrMatter(): bool
    {
        return $this->getVisaSheetType() === 'tr';
    }

    /**
     * Get the visa sheet type for this matter (tr, art-matters, visitor, student, pr, employer-sponsored, employer, partner, parents).
     * Determined by matching matter nick_name / title against config/sheets/visa_types.php.
     */
    public function getVisaSheetType(): ?string
    {
        $matter = $this->matter;
        if (! $matter) {
            return null;
        }
        $nick = strtolower(trim($matter->nick_name ?? ''));
        $title = strtolower(trim($matter->title ?? ''));

        $visaTypes = config('sheets.visa_types', []);
        foreach ($visaTypes as $sheetType => $config) {
            $nickNames = $config['matter_nick_names'] ?? [];
            $patterns = $config['matter_title_patterns'] ?? [];
            foreach ($nickNames as $n) {
                if ($nick === strtolower(trim((string) $n))) {
                    return $sheetType;
                }
            }
            foreach ($patterns as $p) {
                if (Str::contains($title, strtolower(trim((string) $p)))) {
                    return $sheetType;
                }
            }
        }

        return null;
    }

    /**
     * When a checklist is sent for this matter, update the sheet reference table and log reminder.
     * Works for any visa-type sheet defined in config/sheets/visa_types.php (TR, ART Matters, Visitor, etc.).
     */
    public function recordChecklistSent(?int $staffId = null): bool
    {
        $sheetType = $this->getVisaSheetType();
        if (! $sheetType) {
            return false;
        }
        $config = config("sheets.visa_types.{$sheetType}", []);
        $modelClass = $config['reference_model'] ?? null;
        $remindersTable = $config['reminders_table'] ?? null;
        $refType = $config['reference_type'] ?? $sheetType;

        if (! $modelClass || ! class_exists($modelClass)) {
            return false;
        }

        $now = now();
        $lookup = [
            'client_id' => $this->client_id,
            'client_matter_id' => $this->id,
            'type' => $refType,
        ];
        $ref = $modelClass::firstOrCreate(
            $lookup,
            ['checklist_sent_at' => $now, 'created_by' => $staffId, 'updated_by' => $staffId]
        );
        if (! $ref->wasRecentlyCreated) {
            $ref->update(['checklist_sent_at' => $now, 'updated_by' => $staffId]);
        }

        if ($remindersTable && Schema::hasTable($remindersTable)) {
            DB::table($remindersTable)->insert([
                'visa_type' => $refType,
                'client_matter_id' => $this->id,
                'type' => 'email',
                'reminded_at' => $now,
                'reminded_by' => $staffId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Move matter to Checklist workflow stage so it appears in the Checklist tab
        $checklistStageId = VisaSheetService::getChecklistStageId();
        if ($checklistStageId) {
            $this->workflow_stage_id = $checklistStageId;
            $this->save();
        }

        return true;
    }

    /**
     * Log an email, SMS, or phone checklist reminder for this matter on the visa sheet.
     */
    public function recordMatterReminder(string $type, ?int $staffId = null): bool
    {
        $allowed = ['email', 'sms', 'phone'];
        if (! in_array($type, $allowed, true)) {
            return false;
        }

        $sheetType = $this->getVisaSheetType();
        if (! $sheetType) {
            return false;
        }

        $config = config("sheets.visa_types.{$sheetType}", []);
        $remindersTable = $config['reminders_table'] ?? null;
        $refType = $config['reference_type'] ?? $sheetType;

        if (! $remindersTable || ! Schema::hasTable($remindersTable)) {
            return false;
        }

        $now = now();
        DB::table($remindersTable)->insert([
            'visa_type' => $refType,
            'client_matter_id' => $this->id,
            'type' => $type,
            'reminded_at' => $now,
            'reminded_by' => $staffId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return true;
    }

    /**
     * Boot method to add model events for debugging
     */
    protected static function boot()
    {
        parent::boot();

        // Log when department_reference or other_reference are being changed
        static::updating(function ($model) {
            if ($model->isDirty('department_reference') || $model->isDirty('other_reference')) {
                Log::info('ClientMatter references being updated', [
                    'matter_id' => $model->id,
                    'client_id' => $model->client_id,
                    'old_department_reference' => $model->getOriginal('department_reference'),
                    'new_department_reference' => $model->department_reference,
                    'old_other_reference' => $model->getOriginal('other_reference'),
                    'new_other_reference' => $model->other_reference,
                    'changed_attributes' => $model->getDirty(),
                    'all_attributes' => $model->getAttributes(),
                    'backtrace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10),
                ]);
            }
        });

        // Log when model is saved
        static::saved(function ($model) {
            if ($model->wasChanged('department_reference') || $model->wasChanged('other_reference')) {
                Log::info('ClientMatter references saved', [
                    'matter_id' => $model->id,
                    'client_id' => $model->client_id,
                    'department_reference' => $model->department_reference,
                    'other_reference' => $model->other_reference,
                ]);
            }
        });

        static::saved(function (ClientMatter $model) {
            if ((int) $model->matter_status !== 1 || ! $model->client_id) {
                return;
            }
            Admin::promoteLeadWithActiveMatterToClient((int) $model->client_id);
        });
    }
}
