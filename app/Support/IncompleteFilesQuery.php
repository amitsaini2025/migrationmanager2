<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Branch;
use App\Models\ClientMatter;
use App\Models\Staff;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class IncompleteFilesQuery
{
    public const TYPE_LEAD = 'lead';

    public const TYPE_MATTER = 'matter';

    public const TYPE_DUAL_BRANCH = 'dual_branch';

    public const TYPE_CLIENT_NO_MATTER = 'client_no_matter';

    public const TYPE_STAFF = 'staff';

    public const TYPE_MONEY = 'money';

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return [
            self::TYPE_LEAD,
            self::TYPE_MATTER,
            self::TYPE_DUAL_BRANCH,
            self::TYPE_CLIENT_NO_MATTER,
            self::TYPE_STAFF,
            self::TYPE_MONEY,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function typeLabels(): array
    {
        return [
            self::TYPE_LEAD => 'Lead',
            self::TYPE_MATTER => 'Matter',
            self::TYPE_DUAL_BRANCH => 'Dual-branch client',
            self::TYPE_CLIENT_NO_MATTER => 'Client with no matter',
            self::TYPE_STAFF => 'Staff',
            self::TYPE_MONEY => 'Money',
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(?string $type = null): Collection
    {
        $rows = collect();

        if ($type === null || $type === '' || $type === self::TYPE_LEAD) {
            $rows = $rows->concat($this->leadRows());
        }
        if ($type === null || $type === '' || $type === self::TYPE_MATTER) {
            $rows = $rows->concat($this->matterRows());
        }
        if ($type === null || $type === '' || $type === self::TYPE_DUAL_BRANCH) {
            $rows = $rows->concat($this->dualBranchRows());
        }
        if ($type === null || $type === '' || $type === self::TYPE_CLIENT_NO_MATTER) {
            $rows = $rows->concat($this->clientNoMatterRows());
        }
        if ($type === null || $type === '' || $type === self::TYPE_STAFF) {
            $rows = $rows->concat($this->staffRows());
        }
        if ($type === null || $type === '' || $type === self::TYPE_MONEY) {
            $rows = $rows->concat($this->moneyRows());
        }

        return $rows->values();
    }

    public function count(?string $type = null): int
    {
        return $this->rows($type)->count();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function leadRows(): Collection
    {
        if (! Schema::hasTable('admins') || ! Schema::hasColumn('admins', 'office_id')) {
            return collect();
        }

        return Admin::query()
            ->where('type', 'lead')
            ->whereNull('is_deleted')
            ->where(function ($query) {
                $query->whereNull('office_id')->orWhere('office_id', 0);
            })
            ->orderBy('id')
            ->get()
            ->map(function (Admin $lead) {
                return $this->row(
                    self::TYPE_LEAD,
                    (int) $lead->id,
                    trim($lead->first_name.' '.$lead->last_name),
                    (string) ($lead->client_id ?? ''),
                    BranchOffice::officeName($lead->office_id ? (int) $lead->office_id : null),
                    'Lead has no branch',
                    $this->clientDetailUrl((int) $lead->id),
                    true
                );
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function matterRows(): Collection
    {
        if (! Schema::hasTable('client_matters')) {
            return collect();
        }

        $incompleteOfficeIds = Branch::query()
            ->get(['id', 'office_name'])
            ->filter(fn (Branch $branch) => BranchOffice::isIncompleteMatterOffice((int) $branch->id))
            ->pluck('id')
            ->all();

        return ClientMatter::query()
            ->with(['client:id,first_name,last_name,client_id,type'])
            ->where(function ($query) use ($incompleteOfficeIds) {
                $query->whereNull('office_id')
                    ->orWhere('office_id', 0)
                    ->orWhere('office_id', 4);
                if ($incompleteOfficeIds !== []) {
                    $query->orWhereIn('office_id', $incompleteOfficeIds);
                }
                $existingIds = Branch::query()->pluck('id')->all();
                if ($existingIds !== []) {
                    $query->orWhereNotIn('office_id', $existingIds);
                }
            })
            ->orderBy('id')
            ->get()
            ->map(function (ClientMatter $matter) {
                $client = $matter->client;
                $name = $client
                    ? trim($client->first_name.' '.$client->last_name)
                    : 'Matter '.$matter->id;
                $officeId = $matter->office_id !== null ? (int) $matter->office_id : null;
                $missing = $officeId === null || $officeId <= 0
                    ? 'Matter has no branch'
                    : 'Matter is on an old or closed office';

                return $this->row(
                    self::TYPE_MATTER,
                    (int) $matter->id,
                    $name,
                    (string) ($matter->client_unique_matter_no ?: ($client->client_id ?? '')),
                    BranchOffice::officeName($officeId),
                    $missing,
                    $client ? $this->clientDetailUrl((int) $client->id, (string) $matter->client_unique_matter_no) : '#',
                    true
                );
            })
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function dualBranchRows(): Collection
    {
        if (! Schema::hasTable('client_matters') || ! Schema::hasTable('admins')) {
            return collect();
        }

        $clientIds = ClientMatter::query()
            ->select('client_id')
            ->whereNotNull('office_id')
            ->where('office_id', '>', 0)
            ->groupBy('client_id')
            ->havingRaw('COUNT(DISTINCT office_id) > 1')
            ->pluck('client_id');

        if ($clientIds->isEmpty()) {
            return collect();
        }

        $officesByClient = ClientMatter::query()
            ->whereIn('client_id', $clientIds)
            ->whereNotNull('office_id')
            ->where('office_id', '>', 0)
            ->get(['client_id', 'office_id'])
            ->groupBy('client_id');

        return Admin::query()
            ->whereIn('id', $clientIds)
            ->where('type', 'client')
            ->whereNull('is_deleted')
            ->orderBy('id')
            ->get()
            ->map(function (Admin $client) use ($officesByClient) {
                $officeIds = ($officesByClient->get($client->id) ?? collect())
                    ->pluck('office_id')
                    ->unique()
                    ->map(fn ($id) => BranchOffice::officeName((int) $id))
                    ->values()
                    ->all();

                return $this->row(
                    self::TYPE_DUAL_BRANCH,
                    (int) $client->id,
                    trim($client->first_name.' '.$client->last_name),
                    (string) ($client->client_id ?? ''),
                    implode(', ', $officeIds),
                    'Matters sit in more than one branch',
                    $this->clientDetailUrl((int) $client->id),
                    false
                );
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function clientNoMatterRows(): Collection
    {
        if (! Schema::hasTable('admins') || ! Schema::hasTable('client_matters')) {
            return collect();
        }

        return Admin::query()
            ->where('type', 'client')
            ->whereNull('is_deleted')
            ->whereDoesntHave('clientMatters')
            ->orderBy('id')
            ->get()
            ->map(function (Admin $client) {
                return $this->row(
                    self::TYPE_CLIENT_NO_MATTER,
                    (int) $client->id,
                    trim($client->first_name.' '.$client->last_name),
                    (string) ($client->client_id ?? ''),
                    'No office',
                    'Client has no matter, so there is no matter branch to follow',
                    $this->clientDetailUrl((int) $client->id),
                    false
                );
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function staffRows(): Collection
    {
        if (! Schema::hasTable('staff')) {
            return collect();
        }

        return Staff::query()
            ->where(function ($query) {
                $query->whereNull('office_id')->orWhere('office_id', 0);
            })
            ->orderBy('id')
            ->get()
            ->map(function (Staff $staff) {
                return $this->row(
                    self::TYPE_STAFF,
                    (int) $staff->id,
                    trim($staff->first_name.' '.$staff->last_name),
                    (string) $staff->id,
                    'No office',
                    'Staff has no branch',
                    route('adminconsole.staff.edit', $staff->id),
                    true
                );
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function moneyRows(): Collection
    {
        if (! Schema::hasTable('account_client_receipts') || ! Schema::hasTable('client_matters')) {
            return collect();
        }

        $receipts = DB::table('account_client_receipts as r')
            ->leftJoin('client_matters as m', 'm.id', '=', 'r.client_matter_id')
            ->leftJoin('admins as a', 'a.id', '=', 'r.client_id')
            ->where(function ($query) {
                $query->where('r.receipt_type', 3)
                    ->orWhere(function ($inner) {
                        $inner->where('r.receipt_type', 1)
                            ->where('r.client_fund_ledger_type', 'Fee Transfer');
                    });
            })
            ->where(function ($query) {
                $query->whereNull('m.office_id')->orWhere('m.office_id', 0)->orWhereNull('r.client_matter_id');
            })
            ->orderBy('r.id')
            ->get([
                'r.id',
                'r.client_id',
                'r.client_matter_id',
                'r.receipt_type',
                'r.client_fund_ledger_type',
                'r.trans_no',
                'r.invoice_no',
                'a.first_name',
                'a.last_name',
                'a.client_id as file_client_id',
                'm.client_unique_matter_no',
            ]);

        return $receipts->map(function ($receipt) {
            $isInvoice = (int) $receipt->receipt_type === 3;
            $name = trim(($receipt->first_name ?? '').' '.($receipt->last_name ?? ''));
            if ($name === '') {
                $name = $isInvoice ? 'Invoice' : 'Fee transfer';
            }
            $fileNumber = (string) ($receipt->invoice_no ?: $receipt->trans_no ?: $receipt->client_unique_matter_no ?: $receipt->file_client_id ?: $receipt->id);
            $url = $receipt->client_id
                ? $this->clientDetailUrl((int) $receipt->client_id, (string) ($receipt->client_unique_matter_no ?? ''))
                : '#';

            return $this->row(
                self::TYPE_MONEY,
                (int) $receipt->id,
                $name,
                $fileNumber,
                'No office',
                $isInvoice ? 'Invoice matter has no branch' : 'Fee transfer matter has no branch',
                $url,
                false
            );
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function row(
        string $type,
        int $id,
        string $name,
        string $fileNumber,
        string $currentBranch,
        string $missing,
        string $url,
        bool $canAssign
    ): array {
        return [
            'type' => $type,
            'type_label' => self::typeLabels()[$type] ?? $type,
            'id' => $id,
            'name' => $name !== '' ? $name : 'Record '.$id,
            'file_number' => $fileNumber,
            'current_branch' => $currentBranch,
            'missing' => $missing,
            'url' => $url,
            'can_assign' => $canAssign,
        ];
    }

    private function clientDetailUrl(int $clientId, string $matterRef = ''): string
    {
        $encoded = base64_encode(convert_uuencode((string) $clientId));
        $params = ['client_id' => $encoded];
        if ($matterRef !== '') {
            $params['client_unique_matter_ref_no'] = $matterRef;
        }

        return route('clients.detail', $params);
    }

    /**
     * @return Collection<int, Branch>
     */
    public function assignableOffices(): Collection
    {
        return BranchOffice::dropdownOffices();
    }
}
