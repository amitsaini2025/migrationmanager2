<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\BranchOffice;
use Illuminate\View\View;

class PublicOfficeCheckInController extends Controller
{
    public function index(): View
    {
        $immigrationBranches = BranchOffice::workingOffices()
            ->map(function ($branch): array {
                $slug = BranchOffice::checkInSlugForOfficeId((int) $branch->id);

                return [
                    'name' => (string) $branch->office_name,
                    'url' => $slug
                        ? route('public.office-check-in.branch', ['branch' => $slug])
                        : route('public.office-check-in.index'),
                ];
            })
            ->filter(fn (array $branch): bool => $branch['url'] !== '')
            ->values();

        return view('public.office_checkin', [
            'immigrationCheckInUrl' => route('public.office-check-in.index'),
            'immigrationBranches' => $immigrationBranches,
            'educationCheckInUrl' => (string) config('services.education_check_in.url'),
        ]);
    }
}
