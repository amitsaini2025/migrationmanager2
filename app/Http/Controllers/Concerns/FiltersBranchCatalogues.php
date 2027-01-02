<?php

namespace App\Http\Controllers\Concerns;

use App\Support\BranchCatalogueScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait FiltersBranchCatalogues
{
    protected function catalogueOfficeId(?Request $request = null): ?int
    {
        return BranchCatalogueScope::resolveAdminOfficeId($request ?? request());
    }

    /**
     * @param  Builder<*>  $query
     * @return Builder<*>
     */
    protected function constrainCatalogue(Builder $query, ?Request $request = null): Builder
    {
        return BranchCatalogueScope::constrain($query, $this->catalogueOfficeId($request));
    }

    protected function catalogueRecordAllowed(object $record, ?Request $request = null): bool
    {
        return BranchCatalogueScope::belongsToOffice($record, $this->catalogueOfficeId($request));
    }

    protected function assignCatalogueOffice(object $model, ?Request $request = null): void
    {
        BranchCatalogueScope::assignOffice($model, $this->catalogueOfficeId($request));
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    protected function catalogueRedirect(string $route, array $parameters = [], ?Request $request = null): RedirectResponse
    {
        $officeId = $this->catalogueOfficeId($request);
        if ($officeId) {
            $parameters['office_id'] = $officeId;
        }

        return redirect()->route($route, $parameters);
    }
}
