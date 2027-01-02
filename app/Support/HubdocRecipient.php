<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pick the Hubdoc inbox for an invoice or receipt.
 *
 * Adelaide uses HUBDOC_EMAIL_ADELAIDE when that value is set. Every other
 * record keeps the existing HUBDOC_EMAIL destination, unless the branch
 * has its own hubdoc_email.
 */
final class HubdocRecipient
{
    public static function defaultEmail(): string
    {
        $configured = config('services.hubdoc.email');
        if (is_string($configured) && trim($configured) !== '') {
            return trim($configured);
        }

        return (string) env('HUBDOC_EMAIL', 'bansalcrm11@gmail.com');
    }

    public static function forOfficeId(?int $officeId): string
    {
        $adelaideEmail = self::adelaideEmail($officeId);
        if ($adelaideEmail !== null) {
            return $adelaideEmail;
        }

        $branchEmail = self::branchEmail($officeId);

        return $branchEmail ?? self::defaultEmail();
    }

    public static function forInvoiceRecord(object $record): string
    {
        $matterId = isset($record->client_matter_id) ? (int) $record->client_matter_id : 0;
        $clientId = isset($record->client_id) ? (int) $record->client_id : 0;

        return self::forOfficeId(self::officeIdFromMatterOrClient($matterId, $clientId));
    }

    public static function forDocument(object $document): string
    {
        $documentOfficeId = isset($document->office_id) ? (int) $document->office_id : 0;
        if ($documentOfficeId > 0) {
            return self::forOfficeId($documentOfficeId);
        }

        $matterId = isset($document->client_matter_id) ? (int) $document->client_matter_id : 0;
        $clientId = isset($document->client_id) ? (int) $document->client_id : 0;

        return self::forOfficeId(self::officeIdFromMatterOrClient($matterId, $clientId));
    }

    private static function officeIdFromMatterOrClient(int $matterId, int $clientId): ?int
    {
        if ($matterId > 0 && Schema::hasTable('client_matters') && Schema::hasColumn('client_matters', 'office_id')) {
            $matterOfficeId = (int) DB::table('client_matters')->where('id', $matterId)->value('office_id');
            if ($matterOfficeId > 0) {
                return $matterOfficeId;
            }
        }

        if ($clientId > 0 && Schema::hasTable('admins') && Schema::hasColumn('admins', 'office_id')) {
            $clientOfficeId = (int) DB::table('admins')->where('id', $clientId)->value('office_id');
            if ($clientOfficeId > 0) {
                return $clientOfficeId;
            }
        }

        return null;
    }

    private static function adelaideEmail(?int $officeId): ?string
    {
        if ($officeId === null || $officeId <= 0) {
            return null;
        }

        $adelaideId = BranchOffice::adelaideId();
        if ($adelaideId === null || $officeId !== $adelaideId) {
            return null;
        }

        return self::validEmail(config('services.hubdoc.adelaide_email'));
    }

    private static function branchEmail(?int $officeId): ?string
    {
        if ($officeId === null || $officeId <= 0) {
            return null;
        }

        if (! Schema::hasTable('branches') || ! Schema::hasColumn('branches', 'hubdoc_email')) {
            return null;
        }

        return self::validEmail(DB::table('branches')->where('id', $officeId)->value('hubdoc_email'));
    }

    private static function validEmail(mixed $value): ?string
    {
        $email = is_string($value) ? trim($value) : '';
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return $email;
    }
}
