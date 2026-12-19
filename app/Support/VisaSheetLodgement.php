<?php

namespace App\Support;

/**
 * Lodgement date for the TR and Student Lodged tabs.
 *
 * The date is the latest activity-log time the matter moved to Application Lodged.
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

    private static function subjectStartsWithMatterNumber(string $subject): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9\/-]*\s+Stage:/', $subject);
    }
}
