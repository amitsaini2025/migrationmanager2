<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Optional per-client inputs for the EOI points calculation. Kept apart from the
 * spouse and occupation tables because those rows are recreated when edited.
 */
class ClientEoiPointsInput extends Model
{
    public const PARTNER_QUALIFICATIONS = ['Doctorate', 'Bachelor or higher', 'Other'];

    protected $table = 'client_eoi_points_inputs';

    protected $fillable = [
        'client_id',
        'skilled_from',
        'partner_applying',
        'partner_qualification',
        'updated_by',
    ];

    protected $casts = [
        'skilled_from' => 'date',
    ];

    public static function available(): bool
    {
        return once(fn () => Schema::hasTable('client_eoi_points_inputs'));
    }

    public static function forClient(Admin $client): ?self
    {
        if ($client->relationLoaded('eoiPointsInput')) {
            return $client->getRelation('eoiPointsInput');
        }

        if (! $client->id || ! self::available()) {
            return null;
        }

        $input = self::query()->where('client_id', $client->id)->first();
        $client->setRelation('eoiPointsInput', $input);

        return $input;
    }

    /**
     * @return array{skilled_from: string, partner_applying: string, partner_qualification: string}
     */
    public static function valuesFor(Admin $client): array
    {
        $input = self::forClient($client);

        return [
            'skilled_from' => $input?->skilled_from?->toDateString() ?? '',
            'partner_applying' => (string) $input?->partner_applying,
            'partner_qualification' => (string) $input?->partner_qualification,
        ];
    }

    /**
     * Accept the client-edit date (dd/mm/yyyy) or an ISO date. Empty clears the value.
     */
    public static function parseSkilledFrom(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $value, $parts)) {
            $value = sprintf('%02d/%02d/%04d', $parts[1], $parts[2], $parts[3]);
        }

        foreach (['d/m/Y', 'Y-m-d'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
            } catch (\Throwable) {
                continue;
            }

            if (! $date || $date->format($format) !== $value) {
                continue;
            }

            if ($date->startOfDay()->gt(now()->startOfDay())) {
                throw new InvalidArgumentException('The skilled from date cannot be in the future.');
            }

            return $date->toDateString();
        }

        throw new InvalidArgumentException('Invalid Skilled from date: '.$value);
    }

    /**
     * Update only the keys that were sent, so one section cannot wipe another.
     *
     * @param  array{skilled_from?: string|null, partner_applying?: string|null, partner_qualification?: string|null}  $values
     */
    public static function mergeFor(Admin $client, array $values, ?int $updatedBy = null): void
    {
        if (! $client->id || ! self::available()) {
            return;
        }

        $input = self::query()->firstOrNew(['client_id' => $client->id]);

        foreach (['skilled_from', 'partner_applying', 'partner_qualification'] as $key) {
            if (! array_key_exists($key, $values)) {
                continue;
            }

            $value = $values[$key];
            $input->{$key} = ($value === null || $value === '') ? null : $value;
        }

        $input->updated_by = $updatedBy;
        $input->save();
        $client->unsetRelation('eoiPointsInput');
    }
}
