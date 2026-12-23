<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class MatterListFilter
{
    /**
     * Normalize matter type IDs from a single value or a multi-select array.
     *
     * @return list<int>
     */
    public static function matterIds(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $values = is_array($value) ? $value : [$value];
        $ids = [];

        foreach ($values as $item) {
            if (is_array($item) || is_object($item)) {
                continue;
            }

            $trimmed = trim((string) $item);
            if ($trimmed === '' || ! ctype_digit($trimmed)) {
                continue;
            }

            $id = (int) $trimmed;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    public static function officeId(mixed $value): ?int
    {
        if (is_array($value) || is_object($value) || $value === null || $value === '') {
            return null;
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '' || ! ctype_digit($trimmed)) {
            return null;
        }

        $id = (int) $trimmed;

        return $id > 0 ? $id : null;
    }

    public static function applyToQuery(Builder $query, Request $request): void
    {
        $matterIds = self::matterIds($request->input('sel_matter_id'));
        if ($matterIds !== []) {
            $query->whereIn('cm.sel_matter_id', $matterIds);
        }

        $officeId = self::officeId($request->input('office_id'));
        if ($officeId !== null && Schema::hasColumn('client_matters', 'office_id')) {
            $query->where('cm.office_id', $officeId);
        }
    }

    public static function hasMatterFilter(mixed $value): bool
    {
        return self::matterIds($value) !== [];
    }

    public static function hasOfficeFilter(mixed $value): bool
    {
        return self::officeId($value) !== null;
    }
}
