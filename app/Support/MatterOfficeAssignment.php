<?php

namespace App\Support;

use App\Models\ActivitiesLog;
use App\Models\Branch;
use App\Models\ClientMatter;
use Illuminate\Support\Facades\Auth;

class MatterOfficeAssignment
{
    public function assign(ClientMatter $matter, int $officeId, ?string $notes = null): Branch
    {
        $oldOffice = $matter->office ? $matter->office->office_name : 'None';
        $newOffice = Branch::query()->findOrFail($officeId);

        $matter->office_id = $newOffice->id;
        $matter->save();

        $activitySubject = $oldOffice === 'None'
            ? "assigned matter to {$newOffice->office_name} office"
            : "changed matter office from {$oldOffice} to {$newOffice->office_name}";

        if ($notes !== null && $notes !== '') {
            $activitySubject .= ' - Notes: '.$notes;
        }

        $activityLog = new ActivitiesLog;
        $activityLog->client_id = $matter->client_id;
        $activityLog->created_by = Auth::id();
        $activityLog->subject = $activitySubject;
        $activityLog->task_status = 0;
        $activityLog->pin = 0;
        $activityLog->save();

        return $newOffice;
    }
}
