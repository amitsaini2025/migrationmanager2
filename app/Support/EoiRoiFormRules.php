<?php

namespace App\Support;

use App\Models\ClientEoiReference;

class EoiRoiFormRules
{
    /**
     * Conditional rules for the EOI form. Records saved before these rules existed
     * stay editable while the affected values are left unchanged.
     *
     * @param  array{eoi_number?: ?string, eoi_subclasses?: array<int, string>, eoi_states?: ?array<int, string>, eoi_submission_date?: ?string, eoi_status?: ?string}  $input
     * @return array<string, string>
     */
    public static function errors(array $input, ?ClientEoiReference $existing = null): array
    {
        $errors = [];
        $status = ($input['eoi_status'] ?? null) ?: ClientEoiReference::STATUS_DRAFT;
        $statusUnchanged = $existing !== null && $existing->eoi_status === $status;

        if ($status !== ClientEoiReference::STATUS_DRAFT) {
            if (blank($input['eoi_number'] ?? null) && ! ($statusUnchanged && blank($existing->EOI_number))) {
                $errors['eoi_number'] = 'Please add the EOI number. It is required once the EOI is no longer a draft.';
            }
            if (blank($input['eoi_submission_date'] ?? null) && ! ($statusUnchanged && blank($existing->EOI_submission_date))) {
                $errors['eoi_submission_date'] = 'Please add the submission date. It is required once the EOI is no longer a draft.';
            }
        }

        $subclasses = self::normalize($input['eoi_subclasses'] ?? []);
        $states = self::normalize($input['eoi_states'] ?? []);
        $needsState = array_intersect($subclasses, ['190', '491']) !== []
            && array_intersect($states, ClientEoiReference::AUSTRALIAN_STATES) === [];

        if ($needsState) {
            $unchanged = $existing !== null
                && self::sameSet($subclasses, self::normalize($existing->eoi_subclasses))
                && self::sameSet($states, self::normalize($existing->eoi_states));

            if (! $unchanged) {
                $errors['eoi_states'] = 'Please select a state for subclass 190 or 491.';
            }
        }

        return $errors;
    }

    public static function numberChanged(?string $number, ?ClientEoiReference $existing = null): bool
    {
        $number = mb_strtolower(trim((string) $number));

        return $number !== '' && $number !== mb_strtolower(trim((string) $existing?->EOI_number));
    }

    /**
     * Keep the saved order of previously selected states so the first state stays the same.
     *
     * @param  array<int, string>|null  $states
     * @return list<string>
     */
    public static function orderedStates(?array $states, ?ClientEoiReference $existing = null): array
    {
        $states = self::normalize($states);
        $kept = array_intersect(self::normalize($existing?->eoi_states), $states);

        return array_values(array_unique(array_merge($kept, $states)));
    }

    /**
     * @return list<string>
     */
    private static function normalize(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        return array_values(array_unique(array_map('strval', array_filter($values, 'is_scalar'))));
    }

    /**
     * @param  list<string>  $left
     * @param  list<string>  $right
     */
    private static function sameSet(array $left, array $right): bool
    {
        sort($left);
        sort($right);

        return $left === $right;
    }
}
