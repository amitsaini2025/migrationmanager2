<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Workflow JSON key => EOI column.
     *
     * @var array<string, string>
     */
    private array $map = [
        'roi_required' => 'roi_required',
        'roi_date' => 'roi_submitted_date',
        'invite_type' => 'invitation_type',
        'deadline' => 'response_deadline',
    ];

    /**
     * Copy ROI and invitation details saved on the Workflow tab onto the EOI record.
     * The original JSON is left in place.
     */
    public function up(): void
    {
        if (! $this->available()) {
            return;
        }

        $matters = DB::table('client_matters')
            ->whereNotNull('eoi_workflow_data')
            ->orderBy('updated_at')
            ->orderBy('id')
            ->get(['client_id', 'eoi_workflow_data']);

        foreach ($matters as $matter) {
            $data = json_decode((string) $matter->eoi_workflow_data, true);
            $eois = is_array($data['eois'] ?? null) ? $data['eois'] : [];

            foreach ($eois as $eoiId => $extra) {
                if (! is_array($extra)) {
                    continue;
                }

                $updates = [];
                foreach ($this->map as $key => $column) {
                    $value = $this->clean($key, $extra[$key] ?? null);
                    if ($value !== null) {
                        $updates[$column] = $value;
                    }
                }

                if ($updates !== []) {
                    DB::table('client_eoi_references')
                        ->where('id', (int) $eoiId)
                        ->where('client_id', $matter->client_id)
                        ->update($updates);
                }
            }
        }
    }

    /**
     * Write the EOI values back to the Workflow JSON so a rollback keeps them.
     */
    public function down(): void
    {
        if (! $this->available()) {
            return;
        }

        $matters = DB::table('client_matters')
            ->whereNotNull('eoi_workflow_data')
            ->get(['id', 'client_id', 'eoi_workflow_data']);

        foreach ($matters as $matter) {
            $data = json_decode((string) $matter->eoi_workflow_data, true);
            if (! is_array($data)) {
                continue;
            }

            $eois = is_array($data['eois'] ?? null) ? $data['eois'] : [];
            $rows = DB::table('client_eoi_references')
                ->where('client_id', $matter->client_id)
                ->get(array_merge(['id'], array_values($this->map)));

            foreach ($rows as $row) {
                foreach ($this->map as $key => $column) {
                    $eois[$row->id][$key] = $row->{$column};
                }
            }

            $data['eois'] = $eois;
            DB::table('client_matters')->where('id', $matter->id)->update(['eoi_workflow_data' => json_encode($data)]);
        }
    }

    private function available(): bool
    {
        return Schema::hasTable('client_eoi_references')
            && Schema::hasColumns('client_eoi_references', array_values($this->map))
            && Schema::hasTable('client_matters')
            && Schema::hasColumn('client_matters', 'eoi_workflow_data');
    }

    private function clean(string $key, mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return match ($key) {
            'roi_required' => in_array($value, ['Required', 'Not required'], true) ? $value : null,
            'invite_type' => in_array($value, ['Pre-invitation', 'Direct invitation'], true) ? $value : null,
            default => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null,
        };
    }
};
