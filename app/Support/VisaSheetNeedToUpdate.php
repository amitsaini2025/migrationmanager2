<?php

namespace App\Support;

/**
 * Multi-select "Need To Update" values for the TR sheet.
 *
 * Pending items can be combined. "None of these" is exclusive.
 */
final class VisaSheetNeedToUpdate
{
    public const SKILL_ASSESSMENT = 'skill_assessment';

    public const MEDICAL = 'medical';

    public const AFP = 'afp';

    public const NONE = 'none';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::SKILL_ASSESSMENT => 'Skill Assessment',
            self::MEDICAL => 'Medical',
            self::AFP => 'AFP',
            self::NONE => 'None of these',
        ];
    }

    /**
     * @return list<string>
     */
    public static function allowedKeys(): array
    {
        return array_keys(self::options());
    }

    /**
     * @return list<string>
     */
    public static function pendingKeys(): array
    {
        return [
            self::SKILL_ASSESSMENT,
            self::MEDICAL,
            self::AFP,
        ];
    }

    /**
     * @return list<string>
     */
    public static function decode(mixed $stored): array
    {
        if (is_array($stored)) {
            return self::normalize($stored) ?? [];
        }

        if (! is_string($stored)) {
            return [];
        }

        $trimmed = trim($stored);
        if ($trimmed === '') {
            return [];
        }

        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            return self::normalize($decoded) ?? [];
        }

        return self::normalize(preg_split('/\s*,\s*/', $trimmed) ?: []) ?? [];
    }

    /**
     * Return a cleaned selection, or null when the payload is invalid.
     *
     * @return list<string>|null
     */
    public static function normalize(mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [$value];
        }

        if (! is_array($value)) {
            return null;
        }

        $allowed = self::allowedKeys();
        $selected = [];

        foreach ($value as $item) {
            if (! is_string($item) && ! is_numeric($item)) {
                return null;
            }

            $key = trim((string) $item);
            if ($key === '') {
                continue;
            }

            if (! in_array($key, $allowed, true)) {
                return null;
            }

            $selected[$key] = $key;
        }

        $selected = array_values($selected);

        if (in_array(self::NONE, $selected, true)) {
            return [self::NONE];
        }

        $ordered = [];
        foreach (self::pendingKeys() as $pendingKey) {
            if (in_array($pendingKey, $selected, true)) {
                $ordered[] = $pendingKey;
            }
        }

        return $ordered;
    }

    /**
     * @param  list<string>  $keys
     */
    public static function labels(array $keys): string
    {
        $options = self::options();
        $labels = [];

        foreach ($keys as $key) {
            if (isset($options[$key])) {
                $labels[] = $options[$key];
            }
        }

        return implode(', ', $labels);
    }

    /**
     * @param  list<string>  $keys
     */
    public static function encode(array $keys): ?string
    {
        if ($keys === []) {
            return null;
        }

        return json_encode(array_values($keys));
    }
}
