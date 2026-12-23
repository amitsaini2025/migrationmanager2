<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Lodgement date for the TR and Student Lodged tabs.
 *
 * The date is stored on the matter when it moves to Application Lodged.
 * Existing rows can still fall back to the latest matching activity log.
 */
class VisaSheetLodgement
{
    /**
     * Whether this stage activity is a move into Application Lodged.
     */
    public static function isMoveToApplicationLodged(?string $description): bool
    {
        $text = strtolower(trim(strip_tags((string) $description)));
        if ($text === '') {
            return false;
        }

        return str_contains($text, 'to application lodged')
            || str_contains($text, '→ application lodged');
    }

    /**
     * Whether this workflow stage is Application Lodged.
     */
    public static function isApplicationLodgedStage(?string $stageName): bool
    {
        return strtolower(trim((string) $stageName)) === 'application lodged';
    }

    /**
     * Prefer the stored matter date, then the activity-log date.
     */
    public static function displayDate(mixed $storedDate, ?string $logDate): ?string
    {
        $stored = self::normalizeDate($storedDate);
        if ($stored !== null) {
            return $stored;
        }

        return self::normalizeDate($logDate);
    }

    /**
     * Whether a stage log belongs to this matter.
     *
     * Logs that include the matter number match that matter. A log with no matter
     * number is used only when the client has exactly one matter.
     */
    public static function logBelongsToMatter(object $log, string $matterNo, int $clientMatterCount): bool
    {
        $matterNo = trim($matterNo);
        $subject = trim((string) ($log->subject ?? ''));

        if ($matterNo !== '' && str_starts_with($subject, $matterNo.' ')) {
            return true;
        }

        if ($clientMatterCount !== 1) {
            return false;
        }

        return $matterNo === '' || ! self::subjectStartsWithMatterNumber($subject);
    }

    /**
     * Latest Application Lodged date for one matter, or null when none is logged.
     *
     * @param  iterable<int, object>  $logs  Newest first.
     */
    public static function latestDateForMatter(iterable $logs, int $clientId, string $matterNo, int $clientMatterCount): ?string
    {
        foreach ($logs as $log) {
            if ((int) ($log->client_id ?? 0) !== $clientId) {
                continue;
            }

            if (! self::isMoveToApplicationLodged($log->description ?? null)) {
                continue;
            }

            if (! self::logBelongsToMatter($log, $matterNo, $clientMatterCount)) {
                continue;
            }

            $createdAt = trim((string) ($log->created_at ?? ''));

            return $createdAt !== '' ? $createdAt : null;
        }

        return null;
    }

    /**
     * Save the lodgement date when a matter moves to Application Lodged.
     * Later stage moves leave the stored date unchanged.
     */
    public static function rememberDateForMatter(int $matterId, mixed $stageId): void
    {
        if ($matterId < 1 || ! Schema::hasTable('client_matters') || ! Schema::hasColumn('client_matters', 'lodgement_date')) {
            return;
        }

        $stageName = null;
        if ($stageId !== null && $stageId !== '' && Schema::hasTable('workflow_stages')) {
            $stageName = DB::table('workflow_stages')->where('id', (int) $stageId)->value('name');
        }

        if (! self::isApplicationLodgedStage(is_string($stageName) ? $stageName : null)) {
            return;
        }

        DB::table('client_matters')
            ->where('id', $matterId)
            ->update(['lodgement_date' => now()]);
    }

    /**
     * Keep a log-derived date on the matter when the stored date is still empty.
     */
    public static function storeDateIfEmpty(int $matterId, ?string $date): void
    {
        $date = self::normalizeDate($date);
        if ($matterId < 1 || $date === null || ! Schema::hasTable('client_matters') || ! Schema::hasColumn('client_matters', 'lodgement_date')) {
            return;
        }

        try {
            DB::table('client_matters')
                ->where('id', $matterId)
                ->whereNull('lodgement_date')
                ->update(['lodgement_date' => $date]);
        } catch (\Throwable $e) {
            Log::warning('Could not store matter lodgement date from sheet', [
                'client_matter_id' => $matterId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Fill empty stored dates from existing Application Lodged activity logs.
     */
    public static function backfillStoredDates(): int
    {
        if (! Schema::hasTable('client_matters')
            || ! Schema::hasColumn('client_matters', 'lodgement_date')
            || ! Schema::hasTable('activities_logs')) {
            return 0;
        }

        $updated = 0;
        $matterCounts = DB::table('client_matters')
            ->selectRaw('client_id, COUNT(*) as matter_count')
            ->groupBy('client_id')
            ->pluck('matter_count', 'client_id');

        $logs = DB::table('activities_logs')
            ->where('activity_type', 'stage')
            ->where('description', 'like', '%Application Lodged%')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['client_id', 'subject', 'description', 'created_at']);

        DB::table('client_matters')
            ->whereNull('lodgement_date')
            ->orderBy('id')
            ->select(['id', 'client_id', 'client_unique_matter_no'])
            ->chunkById(200, function ($matters) use ($logs, $matterCounts, &$updated): void {
                foreach ($matters as $matter) {
                    $clientId = (int) ($matter->client_id ?? 0);
                    $date = self::latestDateForMatter(
                        $logs,
                        $clientId,
                        (string) ($matter->client_unique_matter_no ?? ''),
                        (int) ($matterCounts[$clientId] ?? $matterCounts[(string) $clientId] ?? 0)
                    );

                    if ($date === null) {
                        continue;
                    }

                    $updated += DB::table('client_matters')
                        ->where('id', (int) $matter->id)
                        ->whereNull('lodgement_date')
                        ->update(['lodgement_date' => $date]);
                }
            });

        return $updated;
    }

    private static function normalizeDate(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        $date = trim((string) $value);

        return $date !== '' ? $date : null;
    }

    private static function subjectStartsWithMatterNumber(string $subject): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9\/-]*\s+Stage:/', $subject);
    }
}
