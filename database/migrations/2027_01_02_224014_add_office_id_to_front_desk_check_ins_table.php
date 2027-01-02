<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tag front-desk audit rows with the receiving branch, and move empty or
     * closed check-in offices onto Melbourne.
     */
    public function up(): void
    {
        if (Schema::hasTable('front_desk_check_ins') && ! Schema::hasColumn('front_desk_check_ins', 'office_id')) {
            Schema::table('front_desk_check_ins', function (Blueprint $table) {
                $table->unsignedInteger('office_id')->nullable()->index();
            });
        }

        if (! Schema::hasTable('branches')) {
            return;
        }

        $melbourneId = DB::table('branches')
            ->whereRaw('UPPER(office_name) = ?', ['MELBOURNE'])
            ->orderBy('id')
            ->value('id');
        if (! $melbourneId) {
            return;
        }

        $workingIds = DB::table('branches')
            ->whereRaw('UPPER(office_name) NOT IN (?, ?)', ['INDIA', 'REMOTE'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (Schema::hasTable('checkin_logs') && Schema::hasColumn('checkin_logs', 'office')) {
            DB::table('checkin_logs')
                ->where(function ($query) use ($workingIds) {
                    $query->whereNull('office')
                        ->orWhere('office', 0)
                        ->orWhere('office', 4);
                    if ($workingIds !== []) {
                        $query->orWhereNotIn('office', $workingIds);
                    }
                })
                ->update(['office' => $melbourneId]);
        }

        if (! Schema::hasTable('front_desk_check_ins') || ! Schema::hasColumn('front_desk_check_ins', 'office_id')) {
            return;
        }

        if (Schema::hasTable('checkin_logs') && Schema::hasColumn('checkin_logs', 'office')) {
            $rows = DB::table('front_desk_check_ins')
                ->whereNull('office_id')
                ->get(['id', 'metadata']);

            foreach ($rows as $row) {
                $metadata = json_decode((string) $row->metadata, true);
                $checkinLogId = is_array($metadata) ? (int) ($metadata['checkin_log_id'] ?? 0) : 0;
                $officeId = $melbourneId;
                if ($checkinLogId > 0) {
                    $loggedOffice = DB::table('checkin_logs')->where('id', $checkinLogId)->value('office');
                    if ($loggedOffice && in_array((int) $loggedOffice, $workingIds, true)) {
                        $officeId = (int) $loggedOffice;
                    }
                }

                DB::table('front_desk_check_ins')->where('id', $row->id)->update(['office_id' => $officeId]);
            }
        } else {
            DB::table('front_desk_check_ins')->whereNull('office_id')->update(['office_id' => $melbourneId]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('front_desk_check_ins') && Schema::hasColumn('front_desk_check_ins', 'office_id')) {
            Schema::table('front_desk_check_ins', function (Blueprint $table) {
                $table->dropColumn('office_id');
            });
        }
    }
};
