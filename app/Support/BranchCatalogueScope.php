<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Staff;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class BranchCatalogueScope
{
    public const SESSION_KEY = 'adminconsole_catalogue_office_id';

    public static function resolveAdminOfficeId(?Request $request = null, ?Staff $staff = null): ?int
    {
        $request ??= request();
        $staff ??= self::currentStaff();

        $requested = $request?->input('office_id');
        if ($requested !== null && $requested !== '' && BranchOffice::isWorkingOfficeId((int) $requested)) {
            $officeId = (int) $requested;
            if ($request?->hasSession()) {
                $request->session()->put(self::SESSION_KEY, $officeId);
            }

            return $officeId;
        }

        $sessionId = $request?->hasSession()
            ? (int) $request->session()->get(self::SESSION_KEY)
            : 0;
        if (BranchOffice::isWorkingOfficeId($sessionId)) {
            return $sessionId;
        }

        return BranchOffice::defaultOfficeIdForStaff($staff);
    }

    public static function resolveStaffOfficeId(?Staff $staff = null): ?int
    {
        return BranchOffice::defaultOfficeIdForStaff($staff ?? self::currentStaff());
    }

    public static function resolveMatterOfficeId(?object $matter, ?Staff $staff = null): ?int
    {
        $matterOfficeId = (int) ($matter?->office_id ?? 0);
        if (BranchOffice::isWorkingOfficeId($matterOfficeId)) {
            return $matterOfficeId;
        }

        return self::resolveStaffOfficeId($staff);
    }

    /**
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     * @return EloquentBuilder<*>|QueryBuilder
     */
    public static function constrain(EloquentBuilder|QueryBuilder $query, ?int $officeId, string $column = 'office_id', ?string $table = null): EloquentBuilder|QueryBuilder
    {
        $table ??= $query instanceof EloquentBuilder ? $query->getModel()->getTable() : null;
        $qualified = $table ? $table.'.'.$column : $column;

        if ($table && ! Schema::hasColumn($table, $column)) {
            return $query;
        }

        if ($officeId === null || $officeId <= 0) {
            return $query;
        }

        return $query->where($qualified, $officeId);
    }

    public static function belongsToOffice(object $record, ?int $officeId): bool
    {
        if ($officeId === null || $officeId <= 0) {
            return true;
        }

        return (int) ($record->office_id ?? 0) === $officeId;
    }

    public static function assignOffice(object $model, ?int $officeId): void
    {
        $resolved = $officeId && BranchOffice::isWorkingOfficeId($officeId)
            ? $officeId
            : BranchOffice::melbourneId();

        if ($resolved !== null) {
            $model->office_id = $resolved;
        }
    }

    /**
     * @return array{catalogueOfficeId: int|null, catalogueOffices: Collection<int, Branch>, catalogueOfficeName: string}
     */
    public static function adminViewData(?Request $request = null): array
    {
        $officeId = self::resolveAdminOfficeId($request);

        return [
            'catalogueOfficeId' => $officeId,
            'catalogueOffices' => BranchOffice::workingOffices(),
            'catalogueOfficeName' => BranchOffice::officeName($officeId),
        ];
    }

    public static function currentStaff(): ?Staff
    {
        $user = Auth::guard('admin')->user();

        return $user instanceof Staff ? $user : null;
    }
}
