<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\ClientEoiReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Subject for the EOI confirmation email.
 *
 * Keeps the SkillSelect EOI number, and adds the office file reference
 * (client code plus matter number) when that file is known.
 */
final class EoiConfirmationSubject
{
    /**
     * @param  string|null  $ourReference  Office file reference, such as HARJ2504855-EOI_1.
     */
    public static function make(ClientEoiReference $eoiReference, ?string $ourReference = null): string
    {
        $subject = 'Please Confirm Your EOI Details - '.$eoiReference->EOI_number;
        $ourReference = trim((string) $ourReference);
        if ($ourReference === '') {
            return $subject;
        }

        $withReference = $subject.' (Our REF: '.$ourReference.')';
        if (Str::length($withReference) > 255) {
            return $subject;
        }

        return $withReference;
    }

    /**
     * Office file reference shown in the client sidebar.
     *
     * Uses the matter open on the client file when it belongs to this client.
     * With no matter given, uses the client's only matter. Several matters and
     * no open file leave the reference blank so the existing subject stays unchanged.
     */
    public static function ourReference(Admin $client, ?string $matterNumber = null): string
    {
        $clientCode = trim((string) ($client->client_id ?? ''));
        if ($clientCode === '') {
            return '';
        }

        try {
            $matterNumber = self::matterNumberForClient($client, $matterNumber);
        } catch (\Throwable $e) {
            Log::warning('EOI confirmation subject could not resolve our reference', [
                'client_id' => $client->id,
                'error' => $e->getMessage(),
            ]);

            return '';
        }

        if ($matterNumber === '') {
            return '';
        }

        return $clientCode.'-'.$matterNumber;
    }

    private static function matterNumberForClient(Admin $client, ?string $matterNumber): string
    {
        $requested = trim((string) $matterNumber);
        $query = DB::table('client_matters')->where('client_id', $client->id);

        if ($requested !== '') {
            return trim((string) $query->where('client_unique_matter_no', $requested)->value('client_unique_matter_no'));
        }

        $numbers = $query->pluck('client_unique_matter_no')
            ->map(fn ($number) => trim((string) $number))
            ->filter(fn (string $number) => $number !== '')
            ->unique()
            ->values();

        if ($numbers->count() !== 1) {
            return '';
        }

        return (string) $numbers->first();
    }
}
