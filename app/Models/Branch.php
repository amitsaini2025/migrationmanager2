<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Kyslik\ColumnSortable\Sortable;

class Branch extends Authenticatable
{
    use Notifiable;
    use Sortable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'office_name',
        'address',
        'city',
        'state',
        'zip',
        'country',
        'email',
        'phone',
        'mobile',
        'contact_person',
        'choose_admin',
        'principal_staff_id',
        'invoice_legal_name',
        'invoice_abn',
        'invoice_email',
        'invoice_phone',
        'invoice_logo_path',
        'sms_sender_id',
        'hubdoc_email',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'password', 'remember_token',
    ];

    // ============================================
    // RELATIONSHIPS
    // ============================================

    /**
     * Get matters handled by this office.
     */
    public function matters(): HasMany
    {
        return $this->hasMany(ClientMatter::class, 'office_id');
    }

    /**
     * Get active matters for this office.
     */
    public function activeMatters(): HasMany
    {
        return $this->hasMany(ClientMatter::class, 'office_id')
            ->where('matter_status', 1);
    }

    /**
     * Get staff members assigned to this office.
     */
    public function staff(): HasMany
    {
        return $this->hasMany(Staff::class, 'office_id');
    }

    public function principal(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'principal_staff_id');
    }

    /**
     * Get active staff for this office.
     */
    public function activeStaff(): HasMany
    {
        return $this->hasMany(Staff::class, 'office_id')->where('status', 1);
    }

    /**
     * Get documents directly assigned to this office (ad-hoc).
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'office_id');
    }

    // ============================================
    // HELPER METHODS
    // ============================================

    /**
     * Get count of active matters.
     */
    public function getActiveMatterCountAttribute()
    {
        return $this->activeMatters()->count();
    }

    /**
     * Get count of active staff.
     */
    public function getActiveStaffCountAttribute()
    {
        return $this->activeStaff()->count();
    }

    /**
     * Get unique client count for this office (via matters).
     */
    public function getClientCountAttribute()
    {
        return $this->matters()->distinct('client_id')->count('client_id');
    }
}
