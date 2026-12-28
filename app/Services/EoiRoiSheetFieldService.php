<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Note;
use App\Models\Staff;
use App\Support\ActionTaskGroup;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EoiRoiSheetFieldService
{
    /**
     * @return array{success: bool, message: string, value?: string|null}
     */
    public function update(int $eoiId, string $field, mixed $value, Staff $staff): array
    {
        $eoi = DB::table('client_eoi_references')->where('id', $eoiId)->first();
        if (! $eoi) {
            return ['success' => false, 'message' => 'EOI record not found'];
        }

        $clientId = (int) $eoi->client_id;
        $matterId = $this->latestEoiMatterId($clientId);
        if (! $matterId) {
            return ['success' => false, 'message' => 'EOI matter not found'];
        }

        return match ($field) {
            'officer' => $this->updateOfficer($matterId, $value),
            'follow_up' => $this->updateFollowUp($clientId, $matterId, $value, $staff),
            'next_action' => $this->updateNextAction($clientId, $matterId, $value, $staff),
            default => ['success' => false, 'message' => 'Unknown sheet field'],
        };
    }

    /**
     * @return array{success: bool, message: string, value?: string|null}
     */
    protected function updateOfficer(int $matterId, mixed $value): array
    {
        if (! Schema::hasColumn('client_matters', 'sel_migration_agent')) {
            return ['success' => false, 'message' => 'Officer cannot be updated'];
        }

        $officerId = $value === null || $value === '' ? null : (int) $value;
        if ($officerId) {
            $officer = Staff::query()->assignableForMatterDropdowns()->where('id', $officerId)->first();
            if (! $officer) {
                return ['success' => false, 'message' => 'Officer not found'];
            }
        }

        DB::table('client_matters')->where('id', $matterId)->update([
            'sel_migration_agent' => $officerId,
        ]);

        return [
            'success' => true,
            'message' => 'Officer saved',
            'value' => $officerId ? (string) $officerId : '',
        ];
    }

    /**
     * @return array{success: bool, message: string, value?: string|null}
     */
    protected function updateFollowUp(int $clientId, int $matterId, mixed $value, Staff $staff): array
    {
        $date = null;
        if (is_string($value) && trim($value) !== '') {
            try {
                $date = Carbon::parse($value)->toDateString();
            } catch (\Throwable) {
                return ['success' => false, 'message' => 'Follow-up date is invalid'];
            }
        }

        $note = $this->openFollowUpNote($clientId);
        if ($note) {
            $note->action_date = $date;
            $note->save();
        } elseif ($date !== null) {
            $this->createAction($clientId, $matterId, $staff, ActionTaskGroup::FOLLOW_UP, 'Follow up', $date);
        }

        if (Schema::hasColumn('admins', 'followup_date')) {
            Admin::query()->where('id', $clientId)->update(['followup_date' => $date]);
        }

        return [
            'success' => true,
            'message' => 'Follow-up saved',
            'value' => $date ?? '',
        ];
    }

    /**
     * @return array{success: bool, message: string, value?: string|null}
     */
    protected function updateNextAction(int $clientId, int $matterId, mixed $value, Staff $staff): array
    {
        $title = trim((string) $value);
        if (mb_strlen($title) > 255) {
            return ['success' => false, 'message' => 'Next action must be 255 characters or fewer'];
        }

        $note = $this->openNextActionNote($clientId);
        if ($note) {
            $note->title = $title;
            $note->save();
        } elseif ($title !== '') {
            $this->createAction($clientId, $matterId, $staff, 'Call', $title, null);
        }

        return [
            'success' => true,
            'message' => 'Next action saved',
            'value' => $title,
        ];
    }

    protected function latestEoiMatterId(int $clientId): ?int
    {
        $matter = DB::table('client_matters as cm')
            ->join('matters as m', 'm.id', '=', 'cm.sel_matter_id')
            ->where('cm.client_id', $clientId)
            ->where('cm.matter_status', 1)
            ->where(function ($query) {
                $query->whereRaw("LOWER(COALESCE(m.nick_name, '')) = 'eoi'")
                    ->orWhereRaw("LOWER(COALESCE(m.title, '')) LIKE '%eoi%'")
                    ->orWhereRaw("LOWER(COALESCE(m.title, '')) LIKE '%expression of interest%'")
                    ->orWhereRaw("LOWER(COALESCE(m.title, '')) LIKE '%expression%'");
            })
            ->orderByDesc('cm.id')
            ->value('cm.id');

        return $matter ? (int) $matter : null;
    }

    protected function openFollowUpNote(int $clientId): ?Note
    {
        if (! Schema::hasTable('notes')) {
            return null;
        }

        return Note::query()
            ->where('client_id', $clientId)
            ->where('is_action', 1)
            ->where('type', 'client')
            ->where('task_group', ActionTaskGroup::FOLLOW_UP)
            ->where(function ($query) {
                $query->whereNull('status')->orWhere('status', '<>', 1);
            })
            ->orderByRaw('action_date ASC NULLS LAST')
            ->orderByDesc('id')
            ->first();
    }

    protected function openNextActionNote(int $clientId): ?Note
    {
        if (! Schema::hasTable('notes')) {
            return null;
        }

        return Note::query()
            ->where('client_id', $clientId)
            ->where('is_action', 1)
            ->where('type', 'client')
            ->where(function ($query) {
                $query->whereNull('status')->orWhere('status', '<>', 1);
            })
            ->orderByRaw('action_date ASC NULLS LAST')
            ->orderByDesc('id')
            ->first();
    }

    protected function createAction(int $clientId, int $matterId, Staff $staff, string $taskGroup, string $title, ?string $actionDate): void
    {
        $officerId = DB::table('client_matters')->where('id', $matterId)->value('sel_migration_agent');

        $note = new Note;
        $note->client_id = $clientId;
        $note->user_id = $staff->id;
        $note->title = $title;
        $note->description = $title;
        $note->type = 'client';
        $note->is_action = 1;
        $note->pin = 0;
        $note->status = 0;
        $note->task_group = $taskGroup;
        $note->assigned_to = $officerId ?: $staff->id;
        $note->matter_id = $matterId;
        $note->action_date = $actionDate;
        $note->note_deadline = null;
        $note->save();
    }
}
