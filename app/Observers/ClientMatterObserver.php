<?php

namespace App\Observers;

use App\Models\ClientMatter;
use App\Support\VisaSheetLodgement;
use Illuminate\Support\Facades\Log;

class ClientMatterObserver
{
    /**
     * Store the lodgement date when the matter moves to Application Lodged.
     * A date-save failure must not undo the stage change.
     */
    public function updated(ClientMatter $clientMatter): void
    {
        if (! $clientMatter->wasChanged('workflow_stage_id')) {
            return;
        }

        try {
            VisaSheetLodgement::rememberDateForMatter(
                (int) $clientMatter->id,
                $clientMatter->workflow_stage_id
            );
        } catch (\Throwable $e) {
            Log::warning('Could not store matter lodgement date', [
                'client_matter_id' => $clientMatter->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
