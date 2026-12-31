<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class ClientEoiReference extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_INVITED = 'invited';

    public const STATUS_NOMINATED = 'nominated';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_WITHDRAWN = 'withdrawn';

    public const STATUS_EXPIRED = 'expired';

    public const ROI_REQUIRED = 'Required';

    public const ROI_NOT_REQUIRED = 'Not required';

    public const ROI_OPTIONS = [self::ROI_REQUIRED, self::ROI_NOT_REQUIRED];

    public const INVITATION_TYPES = ['Pre-invitation', 'Direct invitation'];

    public const STATE_FEDERAL = 'FED';

    public const STATE_OFFSHORE = 'Offshore';

    public const AUSTRALIAN_STATES = ['ACT', 'NSW', 'NT', 'QLD', 'SA', 'TAS', 'VIC', 'WA'];

    public const STATES = [...self::AUSTRALIAN_STATES, self::STATE_FEDERAL, self::STATE_OFFSHORE];

    /**
     * Workflow field key => EOI column shared by the EOI / ROI and Workflow tabs.
     */
    public const SHARED_WORKFLOW_COLUMNS = [
        'roi_required' => 'roi_required',
        'roi_date' => 'roi_submitted_date',
        'invite_type' => 'invitation_type',
        'deadline' => 'response_deadline',
    ];

    /**
     * False until the migration adding the shared ROI and invitation columns has run.
     */
    public static function hasSharedWorkflowColumns(): bool
    {
        return once(fn () => Schema::hasTable('client_eoi_references')
            && Schema::hasColumns('client_eoi_references', array_values(self::SHARED_WORKFLOW_COLUMNS)));
    }

    /**
     * Allowed eoi_status values (includes expired for filters/validation).
     *
     * @return list<string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT,
            self::STATUS_SUBMITTED,
            self::STATUS_INVITED,
            self::STATUS_NOMINATED,
            self::STATUS_REJECTED,
            self::STATUS_WITHDRAWN,
            self::STATUS_EXPIRED,
        ];
    }

    protected $table = 'client_eoi_references';

    protected $fillable = [
        'client_id',
        'admin_id',
        'EOI_number',
        'EOI_subclass',
        'EOI_occupation',
        'anzsco_occupation_id',
        'EOI_point',
        'EOI_state',
        'EOI_submission_date',
        'EOI_ROI',
        'EOI_password',
        // New fields
        'eoi_subclasses',
        'eoi_states',
        'eoi_invitation_date',
        'eoi_nomination_date',
        'eoi_status',
        'roi_required',
        'roi_submitted_date',
        'invitation_type',
        'response_deadline',
        'created_by',
        'updated_by',
        'is_pinned',
        'sheet_comments',
        // Confirmation workflow fields
        'staff_verified',
        'confirmation_date',
        'checked_by',
        'client_confirmation_status',
        'client_last_confirmation',
        'client_confirmation_notes',
        'client_confirmation_token',
        'confirmation_email_sent_at',
        'verification_hash',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'eoi_subclasses' => 'array',
        'eoi_states' => 'array',
        'EOI_submission_date' => 'date',
        'eoi_invitation_date' => 'date',
        'eoi_nomination_date' => 'date',
        'roi_submitted_date' => 'date',
        'response_deadline' => 'date',
        'staff_verified' => 'boolean',
        'is_pinned' => 'boolean',
        'confirmation_date' => 'datetime',
        'client_last_confirmation' => 'datetime',
        'confirmation_email_sent_at' => 'datetime',
    ];

    /**
     * The accessors to append to the model's array form.
     */
    protected $appends = ['formatted_subclasses', 'formatted_states'];

    /**
     * Store password when setting (plain text, no encryption)
     */
    public function setEOIPasswordAttribute($value)
    {
        $this->attributes['EOI_password'] = $value ?: null;
    }

    /**
     * Get password for authorized viewing.
     * Returns plain value. For backward compatibility with previously encrypted records,
     * attempts decrypt first; if that fails, returns the value as-is.
     */
    public function getEOIPasswordDecrypted(): ?string
    {
        if (empty($this->EOI_password)) {
            return null;
        }
        try {
            return decrypt($this->EOI_password);
        } catch (DecryptException) {
            return $this->EOI_password;
        }
    }

    /**
     * Automatically sync scalar fields from arrays before saving
     * Maintains backward compatibility by setting first array value to scalar field
     */
    protected static function boot()
    {
        parent::boot();

        static::saving(function ($model) {
            // Sync EOI_subclass from eoi_subclasses array (first value)
            if ($model->eoi_subclasses && is_array($model->eoi_subclasses) && count($model->eoi_subclasses) > 0) {
                $model->EOI_subclass = $model->eoi_subclasses[0];
            }

            // Sync EOI_state from eoi_states array (first value)
            if ($model->eoi_states && is_array($model->eoi_states) && count($model->eoi_states) > 0) {
                $model->EOI_state = $model->eoi_states[0];
            }
        });

        // Separate events for audit fields to prevent recursion
        static::creating(function ($model) {
            if (auth()->guard('admin')->check()) {
                $model->created_by = auth()->guard('admin')->id();
            }
        });

        static::updating(function ($model) {
            if (auth()->guard('admin')->check()) {
                $model->updated_by = auth()->guard('admin')->id();
            }
        });
    }

    /**
     * Relationship to client
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'client_id');
    }

    /**
     * Relationship to staff who created
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'created_by');
    }

    /**
     * Relationship to staff who last updated
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'updated_by');
    }

    /**
     * Relationship to staff who verified EOI
     */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'checked_by');
    }

    /**
     * Relationship to ANZSCO occupation (for occupation autocomplete)
     */
    public function anzscoOccupation(): BelongsTo
    {
        return $this->belongsTo(AnzscoOccupation::class, 'anzsco_occupation_id');
    }

    /**
     * Get formatted subclasses as comma-separated string
     */
    public function getFormattedSubclassesAttribute(): string
    {
        return $this->eoi_subclasses ? implode(', ', $this->eoi_subclasses) : ($this->EOI_subclass ?? '');
    }

    /**
     * Get formatted states as comma-separated string
     */
    public function getFormattedStatesAttribute(): string
    {
        return $this->eoi_states ? implode(', ', $this->eoi_states) : ($this->EOI_state ?? '');
    }
}
