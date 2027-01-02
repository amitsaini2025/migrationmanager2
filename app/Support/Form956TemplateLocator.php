<?php

namespace App\Support;

use App\Models\ClientMatter;
use App\Services\VisaAgreementTemplateLocator;

/**
 * Finds the Form 956 PDF for a branch, then falls back to the current shared file.
 */
class Form956TemplateLocator
{
    public function __construct(private VisaAgreementTemplateLocator $branchSlugs) {}

    public function pathForMatter(?int $clientMatterId): string
    {
        $officeId = null;
        if ($clientMatterId) {
            $officeId = ClientMatter::query()->whereKey($clientMatterId)->value('office_id');
        }

        return $this->pathForOffice($officeId !== null ? (int) $officeId : null);
    }

    public function pathForOffice(?int $officeId): string
    {
        $slug = $this->branchSlugs->slugForOfficeId(BranchOffice::officeIdOrMelbourne($officeId));
        $branchPath = $this->branchPath($slug);

        if (is_file($branchPath)) {
            return $branchPath;
        }

        return $this->sharedPath();
    }

    public function sharedPath(): string
    {
        return storage_path('app/public/form956_template.pdf');
    }

    public function branchPath(string $branchSlug): string
    {
        return storage_path('app/public/form956/'.$this->branchSlugs->slugForOfficeName($branchSlug).'/form956_template.pdf');
    }
}
