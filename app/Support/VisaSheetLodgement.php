<?php

namespace App\Support;

/**
 * Yes/No lodgement label for the TR and Student Lodged tabs.
 */
class VisaSheetLodgement
{
    /**
     * Yes when the current stage is one of the sheet's lodged stages.
     *
     * @param  array<int, string>  $lodgedStages
     */
    public static function label(?string $stageName, array $lodgedStages): string
    {
        $stage = strtolower(trim((string) $stageName));
        if ($stage === '') {
            return 'No';
        }

        $allowed = array_map(
            static fn (string $name): string => strtolower(trim($name)),
            $lodgedStages
        );

        return in_array($stage, $allowed, true) ? 'Yes' : 'No';
    }
}
