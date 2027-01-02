<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BranchSetupChecklist
{
    /**
     * @return list<array{key: string, label: string}>
     */
    public function missingItems(?Staff $staff): array
    {
        if (! $this->shouldPrompt($staff)) {
            return [];
        }

        $branch = $this->branchFor($staff);
        if (! $branch) {
            return [[
                'key' => 'branch',
                'label' => 'Assign this MARA agent to a working branch',
            ]];
        }

        $missing = [];
        $melbourne = $this->isMelbourne($branch);

        if (! $this->hasPrincipal($branch)) {
            $missing[] = ['key' => 'principal', 'label' => 'Principal MARA agent'];
        }

        if (! $melbourne && ! $this->filled($branch->address ?? null)) {
            $missing[] = ['key' => 'address', 'label' => 'Branch address'];
        }

        if (! $melbourne && ! $this->filled($branch->phone ?? null) && ! $this->filled($branch->mobile ?? null)) {
            $missing[] = ['key' => 'phone', 'label' => 'Branch phone'];
        }

        if (! $this->hasInvoiceHeader($branch, $melbourne)) {
            $missing[] = ['key' => 'invoice', 'label' => 'Invoice header'];
        }

        if (! $this->hasMailbox($branch, $melbourne)) {
            $missing[] = ['key' => 'mailbox', 'label' => 'Sender mailbox'];
        }

        if (! $this->hasSmsSender($branch, $melbourne)) {
            $missing[] = ['key' => 'sms', 'label' => 'SMS sender'];
        }

        if (! $this->hasHubdoc($branch, $melbourne)) {
            $missing[] = ['key' => 'hubdoc', 'label' => 'Hubdoc email'];
        }

        if (! $this->hasTeam($branch, $melbourne)) {
            $missing[] = ['key' => 'team', 'label' => 'Branch team'];
        }

        if (! $this->hasBooking($branch, $melbourne)) {
            $missing[] = ['key' => 'booking', 'label' => 'Booking consultant'];
        }

        return $missing;
    }

    public function shouldPrompt(?Staff $staff): bool
    {
        if (! $staff || (int) ($staff->is_migration_agent ?? 0) !== 1) {
            return false;
        }

        return $this->branchFor($staff) !== null || (int) ($staff->office_id ?? 0) <= 0;
    }

    public function isComplete(?Staff $staff): bool
    {
        return $this->missingItems($staff) === [];
    }

    public function branchFor(?Staff $staff): ?Branch
    {
        if (! $staff || ! Schema::hasTable('branches')) {
            return null;
        }

        $officeId = (int) ($staff->office_id ?? 0);
        if (! BranchOffice::isWorkingOfficeId($officeId)) {
            $officeId = (int) (BranchOffice::melbourneId() ?? 0);
        }

        if ($officeId <= 0) {
            return null;
        }

        return Branch::query()->find($officeId);
    }

    private function hasPrincipal(Branch $branch): bool
    {
        if (! Schema::hasColumn('branches', 'principal_staff_id')) {
            return false;
        }

        $principalId = (int) ($branch->principal_staff_id ?? 0);

        return $principalId > 0 && BranchOffice::isValidPrincipal($principalId, (int) $branch->id);
    }

    private function hasInvoiceHeader(Branch $branch, bool $melbourne): bool
    {
        if ($melbourne && ! Schema::hasColumn('branches', 'invoice_legal_name')) {
            return true;
        }

        if ($melbourne && ! $this->filled($branch->invoice_legal_name ?? null)) {
            return true;
        }

        return $this->filled($branch->invoice_legal_name ?? null)
            && $this->filled($branch->invoice_abn ?? null)
            && $this->filled($branch->invoice_email ?? null)
            && $this->filled($branch->invoice_phone ?? null);
    }

    private function hasMailbox(Branch $branch, bool $melbourne): bool
    {
        if (! Schema::hasTable('emails')) {
            return $melbourne;
        }

        $query = DB::table('emails')->where(function ($inner) {
            $inner->whereNull('status')->orWhere('status', 1)->orWhere('status', true);
        });

        if (Schema::hasColumn('emails', 'office_id')) {
            if ((clone $query)->where('office_id', $branch->id)->exists()) {
                return true;
            }

            return $melbourne && (clone $query)->where(function ($inner) {
                $inner->whereNull('office_id')->orWhere('office_id', 0);
            })->exists();
        }

        return $melbourne && $query->exists();
    }

    private function hasSmsSender(Branch $branch, bool $melbourne): bool
    {
        if (Schema::hasColumn('branches', 'sms_sender_id') && $this->filled($branch->sms_sender_id ?? null)) {
            return true;
        }

        return $melbourne && $this->filled(config('services.cellcast.sender_id'));
    }

    private function hasHubdoc(Branch $branch, bool $melbourne): bool
    {
        if (Schema::hasColumn('branches', 'hubdoc_email') && $this->filled($branch->hubdoc_email ?? null)) {
            return true;
        }

        if ($melbourne && $this->filled(env('HUBDOC_EMAIL', 'bansalcrm11@gmail.com'))) {
            return true;
        }

        return $this->isAdelaide($branch) && $this->filled(config('services.hubdoc.adelaide_email'));
    }

    private function hasTeam(Branch $branch, bool $melbourne): bool
    {
        if (! Schema::hasTable('teams')) {
            return true;
        }

        if (! DB::table('teams')->exists()) {
            return $melbourne;
        }

        if (! Schema::hasColumn('teams', 'office_id')) {
            return $melbourne;
        }

        if (DB::table('teams')->where('office_id', $branch->id)->exists()) {
            return true;
        }

        return $melbourne && DB::table('teams')->where(function ($inner) {
            $inner->whereNull('office_id')->orWhere('office_id', 0);
        })->exists();
    }

    private function hasBooking(Branch $branch, bool $melbourne): bool
    {
        if (! Schema::hasTable('appointment_consultants')) {
            return $melbourne;
        }

        if (Schema::hasColumn('appointment_consultants', 'office_id')
            && DB::table('appointment_consultants')->where('office_id', $branch->id)->exists()) {
            return true;
        }

        $location = strtolower(trim((string) $branch->office_name));
        if ($location !== '' && Schema::hasColumn('appointment_consultants', 'location')) {
            return DB::table('appointment_consultants')->whereRaw('LOWER(location) = ?', [$location])->exists();
        }

        return $melbourne;
    }

    private function isMelbourne(Branch $branch): bool
    {
        return strtoupper(trim((string) $branch->office_name)) === 'MELBOURNE';
    }

    private function isAdelaide(Branch $branch): bool
    {
        return strtoupper(trim((string) $branch->office_name)) === 'ADELAIDE';
    }

    private function filled(mixed $value): bool
    {
        return trim((string) $value) !== '';
    }
}
