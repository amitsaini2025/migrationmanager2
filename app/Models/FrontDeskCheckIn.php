<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class FrontDeskCheckIn extends Model
{
    protected $table = 'front_desk_check_ins';

    protected $fillable = [
        'admin_id',
        'phone_normalized',
        'email',
        'client_id',
        'lead_id',
        'appointment_id',
        'office_id',
        'claimed_appointment',
        'visit_reason',
        'visit_notes',
        'notified_staff_id',
        'notified_at',
        'metadata',
    ];

    protected $casts = [
        'claimed_appointment' => 'boolean',
        'notified_at' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function createForOffice(array $attributes, ?int $officeId): self
    {
        if ($officeId && Schema::hasColumn('front_desk_check_ins', 'office_id')) {
            $attributes['office_id'] = $officeId;
        }

        return self::query()->create($attributes);
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'admin_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'client_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'lead_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(BookingAppointment::class, 'appointment_id');
    }

    public function notifiedStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'notified_staff_id');
    }

    /**
     * The CRM record (client or lead) as a unified accessor.
     */
    public function getCrmRecordAttribute(): ?Admin
    {
        if ($this->client_id) {
            return Admin::find($this->client_id);
        }
        if ($this->lead_id) {
            return Admin::find($this->lead_id);
        }

        return null;
    }

    /**
     * Check-in log ids created by the public page (not the staff wizard).
     *
     * @param  list<int>  $checkinLogIds
     * @return list<int>
     */
    public static function publicCheckInLogIds(array $checkinLogIds): array
    {
        $wanted = [];
        foreach ($checkinLogIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $wanted[$id] = true;
            }
        }

        if ($wanted === [] || ! Schema::hasTable('front_desk_check_ins')) {
            return [];
        }

        return static::query()
            ->where('metadata->source', 'public')
            ->get(['metadata'])
            ->map(fn (self $row): int => (int) data_get($row->metadata, 'checkin_log_id'))
            ->filter(fn (int $id): bool => $id > 0 && isset($wanted[$id]))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Office check-in notes keyed by the waiting-list check-in log id.
     *
     * @param  list<int>  $checkinLogIds
     * @return array<int, string>
     */
    public static function visitNotesForCheckinLogs(array $checkinLogIds): array
    {
        $wanted = [];
        foreach ($checkinLogIds as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $wanted[$id] = true;
            }
        }

        if ($wanted === [] || ! Schema::hasTable('front_desk_check_ins')) {
            return [];
        }

        $notes = [];

        static::query()
            ->where(function ($query) use ($wanted): void {
                foreach (array_keys($wanted) as $id) {
                    $query->orWhere('metadata->checkin_log_id', $id);
                }
            })
            ->orderByDesc('id')
            ->get(['visit_notes', 'metadata'])
            ->each(function (self $row) use (&$notes, $wanted): void {
                $logId = (int) data_get($row->metadata, 'checkin_log_id');
                if ($logId <= 0 || ! isset($wanted[$logId]) || isset($notes[$logId])) {
                    return;
                }

                $text = trim((string) ($row->visit_notes ?? ''));
                if ($text !== '') {
                    $notes[$logId] = $text;
                }
            });

        return $notes;
    }

    public static function isPublicCheckInLog(int $checkinLogId): bool
    {
        return in_array($checkinLogId, self::publicCheckInLogIds([$checkinLogId]), true);
    }

    public static function visitReasons(): array
    {
        return [
            'general_enquiry' => 'General Enquiry',
            'appointment_followup' => 'Appointment Follow-up',
            'document_submission' => 'Document Submission',
            'payment' => 'Payment',
            'other' => 'Other',
        ];
    }

    /**
     * Latest check-in for a CRM client/lead (read-only profile display).
     */
    public static function latestForCrmAdmin(int $adminId): ?self
    {
        if ($adminId <= 0 || ! Schema::hasTable('front_desk_check_ins')) {
            return null;
        }

        return static::query()
            ->where(function ($q) use ($adminId): void {
                $q->where('client_id', $adminId)
                    ->orWhere('lead_id', $adminId);
            })
            ->where(function ($q): void {
                $q->where(function ($reason): void {
                    $reason->whereNotNull('visit_reason')
                        ->where('visit_reason', '!=', '');
                })->orWhere(function ($notes): void {
                    $notes->whereNotNull('visit_notes')
                        ->where('visit_notes', '!=', '');
                });
            })
            ->orderByDesc('id')
            ->first();
    }

    public function visitReasonLabel(): ?string
    {
        $reason = trim((string) ($this->visit_reason ?? ''));
        if ($reason === '') {
            return null;
        }

        return self::visitReasons()[$reason] ?? $reason;
    }
}
