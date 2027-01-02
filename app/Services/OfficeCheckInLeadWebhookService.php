<?php

namespace App\Services;

use App\Helpers\PhoneHelper;
use App\Models\Admin;
use App\Models\ClientContact;
use App\Models\ClientEmail;
use App\Support\BranchOffice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class OfficeCheckInLeadWebhookService
{
    /**
     * Digit forms that should count as the same Australian number.
     *
     * @return list<string>
     */
    public static function phoneLookupVariants(string $phone): array
    {
        $digits = Admin::normalizePhoneDigitsForUniqueness($phone);
        if ($digits === '') {
            return [];
        }

        $variants = [$digits];

        if (strlen($digits) === 9) {
            $variants[] = '0'.$digits;
            $variants[] = '61'.$digits;
        }

        if (str_starts_with($digits, '0') && strlen($digits) >= 2) {
            $local = substr($digits, 1);
            $variants[] = $local;
            $variants[] = '61'.$local;
        }

        if (str_starts_with($digits, '61') && strlen($digits) > 2) {
            $local = substr($digits, 2);
            $variants[] = $local;
            $variants[] = '0'.$local;
        }

        return array_values(array_unique(array_filter($variants)));
    }

    /**
     * Insert one person lead when neither phone nor email is already stored.
     *
     * @param  array<string, mixed>  $payload
     * @return array{created: bool, reason: string|null}
     */
    public function receive(array $payload): array
    {
        $email = trim((string) ($payload['email'] ?? ''));
        $phone = trim((string) ($payload['phone'] ?? ''));

        return DB::transaction(function () use ($payload, $email, $phone): array {
            if ($this->alreadyExists($email, $phone, BranchOffice::officeIdFromCheckInPayload($payload))) {
                return [
                    'created' => false,
                    'reason' => 'exists',
                ];
            }

            $firstName = trim((string) $payload['first_name']);
            $reference = app(ClientReferenceService::class)->generateClientReference($firstName);
            $dob = $this->nullableString($payload['dob'] ?? null);
            $now = now();

            $data = array_merge([
                'user_id' => null,
                'password' => Hash::make(Str::random(32)),
                'client_counter' => $reference['client_counter'],
                'client_id' => $reference['client_id'],
                'status' => LeadFollowUpNoteService::adminsStatusForLeadStatus('new'),
                'lead_status' => 'new',
                'type' => 'lead',
                'is_archived' => 0,
                'is_deleted' => null,
                'verified' => 0,
                'cp_status' => 0,
                'cp_code_verify' => 0,
                'australian_study' => 0,
                'specialist_education' => 0,
                'regional_study' => 0,
                'is_company' => 0,
                'first_name' => $firstName,
                'last_name' => trim((string) $payload['last_name']),
                'gender' => $this->nullableString($payload['gender'] ?? null),
                'dob' => $dob,
                'age' => $this->ageFromDob($dob),
                'marital_status' => $this->nullableString($payload['marital_status'] ?? null),
                'contact_type' => 'Personal',
                'country_code' => PhoneHelper::formatForStorage('+61'),
                'phone' => $phone,
                'email_type' => 'Personal',
                'email' => $email,
                'source' => $this->nullableString($payload['source'] ?? null),
                'office_id' => BranchOffice::officeIdFromCheckInPayload($payload),
                'created_at' => $now,
                'updated_at' => $now,
            ], $this->optionalColumns($payload));

            $columns = Schema::getColumnListing('admins');
            $data = array_intersect_key($data, array_flip($columns));
            $adminId = (int) DB::table('admins')->insertGetId($data);

            ClientContact::query()->create([
                'admin_id' => null,
                'client_id' => $adminId,
                'contact_type' => 'Personal',
                'phone' => $phone,
                'country_code' => $data['country_code'] ?? PhoneHelper::formatForStorage('+61'),
                'is_verified' => false,
            ]);

            ClientEmail::query()->create([
                'admin_id' => null,
                'client_id' => $adminId,
                'email_type' => 'Personal',
                'email' => $email,
                'is_verified' => false,
            ]);

            return [
                'created' => true,
                'reason' => null,
            ];
        });
    }

    private function alreadyExists(string $email, string $phone, ?int $officeId): bool
    {
        if ($email !== '' && Admin::emailIsTaken($email, null, false, $officeId)) {
            return true;
        }

        foreach (self::phoneLookupVariants($phone) as $variant) {
            if (Admin::phoneIsTaken($variant, null, false, $officeId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function optionalColumns(array $payload): array
    {
        $map = [
            'address' => $payload['address'] ?? null,
            'city' => $payload['city'] ?? null,
            'state' => $payload['state'] ?? null,
            'country' => $payload['country'] ?? null,
            'visa_type' => $payload['visa_type'] ?? null,
            'visaexpiry' => $payload['visa_expiry'] ?? null,
            'high_quali_overseas' => $payload['qualification'] ?? null,
            'comments_note' => $payload['comments_note'] ?? null,
            'qualification_field' => $payload['qualification_field'] ?? null,
            'qualification_type' => $payload['qualification_type'] ?? null,
            'qualification_date' => $payload['qualification_date'] ?? null,
        ];

        $optional = [];
        foreach ($map as $column => $value) {
            if (Schema::hasColumn('admins', $column)) {
                $optional[$column] = $this->nullableString($value);
            }
        }

        return $optional;
    }

    private function ageFromDob(?string $dob): ?int
    {
        if ($dob === null) {
            return null;
        }

        try {
            return Carbon::parse($dob)->age;
        } catch (\Throwable) {
            return null;
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
