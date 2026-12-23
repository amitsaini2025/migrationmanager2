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

    /** @var array<int, string>|null */
    private ?array $officeNames = null;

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
        return $this->paginate($type, 1, PHP_INT_MAX)['rows'];
    }

    public function count(?string $type = null): int
    {
        return $this->paginate($type, 1, 1)['total'];
    }

    /**
     * @return array{rows: Collection<int, array<string, mixed>>, total: int}
     */
    public function paginate(?string $type, int $page, int $perPage): array
    {
        $types = ($type === null || $type === '') ? self::types() : [$type];
        $counts = [];
        $total = 0;

        foreach ($types as $currentType) {
            $counts[$currentType] = $this->countForType($currentType);
            $total += $counts[$currentType];
        }

        $offset = max(0, ($page - 1) * $perPage);
        $remaining = $perPage;
        $rows = collect();

        foreach ($types as $currentType) {
            $typeCount = $counts[$currentType];
            if ($offset >= $typeCount) {
                $offset -= $typeCount;

                continue;
            }

            $slice = $this->rowsForType($currentType, $offset, $remaining);
            $rows = $rows->concat($slice);
            $remaining -= $slice->count();
            $offset = 0;

            if ($remaining <= 0) {
                break;
            }
        }

        return [
            'rows' => $rows->values(),
            'total' => $total,
        ];
    }

    /**
     * @return Collection<int, Branch>
     */
    public function assignableOffices(): Collection
    {
        return BranchOffice::workingOffices();
    }

    private function countForType(string $type): int
    {
        return match ($type) {
            self::TYPE_LEAD => $this->leadQuery()?->count() ?? 0,
            self::TYPE_MATTER => $this->matterQuery()?->count() ?? 0,
            self::TYPE_DUAL_BRANCH => $this->dualBranchClientQuery()?->count() ?? 0,
            self::TYPE_CLIENT_NO_MATTER => $this->clientNoMatterQuery()?->count() ?? 0,
            self::TYPE_STAFF => $this->staffQuery()?->count() ?? 0,
            self::TYPE_MONEY => $this->moneyQuery()?->count() ?? 0,
            default => 0,
        };
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function rowsForType(string $type, int $offset, int $limit): Collection
    {
        return match ($type) {
            self::TYPE_LEAD => $this->leadRows($offset, $limit),
            self::TYPE_MATTER => $this->matterRows($offset, $limit),
            self::TYPE_DUAL_BRANCH => $this->dualBranchRows($offset, $limit),
            self::TYPE_CLIENT_NO_MATTER => $this->clientNoMatterRows($offset, $limit),
            self::TYPE_STAFF => $this->staffRows($offset, $limit),
            self::TYPE_MONEY => $this->moneyRows($offset, $limit),
            default => collect(),
        };
    }

    private function leadQuery()
    {
        if (! Schema::hasTable('admins') || ! Schema::hasColumn('admins', 'office_id')) {
            return null;
        }

        $workingIds = BranchOffice::workingOfficeIds();

        return Admin::query()
            ->where('type', 'lead')
            ->whereNull('is_deleted')
            ->where(function ($query) use ($workingIds) {
                $query->whereNull('office_id')->orWhere('office_id', 0);
                if ($workingIds !== []) {
                    $query->orWhereNotIn('office_id', $workingIds);
                }
            })
            ->orderBy('id');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function leadRows(int $offset, int $limit): Collection
    {
        $query = $this->leadQuery();
        if (! $query) {
            return collect();
        }

        return $query->skip($offset)->take($limit)->get()->map(function (Admin $lead) {
            $officeId = $lead->office_id ? (int) $lead->office_id : null;

            return $this->row(
                self::TYPE_LEAD,
                (int) $lead->id,
                trim($lead->first_name.' '.$lead->last_name),
                (string) ($lead->client_id ?? ''),
                $this->officeName($officeId),
                $officeId ? 'Lead is on a closed or invalid branch' : 'Lead has no branch',
                $this->clientDetailUrl((int) $lead->id),
                true
            );
        });
    }

    private function matterQuery()
    {
        if (! Schema::hasTable('client_matters')) {
            return null;
        }

        $workingIds = BranchOffice::workingOfficeIds();

        return ClientMatter::query()
            ->with(['client:id,first_name,last_name,client_id,type'])
            ->where(function ($query) use ($workingIds) {
                $query->whereNull('office_id')
                    ->orWhere('office_id', 0)
                    ->orWhere('office_id', 4);
                if ($workingIds !== []) {
                    $query->orWhereNotIn('office_id', $workingIds);
                }
            })
            ->orderBy('id');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function matterRows(int $offset, int $limit): Collection
    {
        $query = $this->matterQuery();
        if (! $query) {
            return collect();
        }

        return $query->skip($offset)->take($limit)->get()->map(function (ClientMatter $matter) {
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
                $this->officeName($officeId),
                $missing,
                $client ? $this->clientDetailUrl((int) $client->id, (string) $matter->client_unique_matter_no) : '#',
                true
            );
        })->values();
    }

    private function dualBranchClientQuery()
    {
        if (! Schema::hasTable('client_matters') || ! Schema::hasTable('admins')) {
            return null;
        }

        $workingIds = BranchOffice::workingOfficeIds();
        if ($workingIds === []) {
            return null;
        }

        $clientIds = ClientMatter::query()
            ->select('client_id')
            ->whereIn('office_id', $workingIds)
            ->groupBy('client_id')
            ->havingRaw('COUNT(DISTINCT office_id) > 1')
            ->pluck('client_id');

        if ($clientIds->isEmpty()) {
            return null;
        }

        return Admin::query()
            ->whereIn('id', $clientIds)
            ->where('type', 'client')
            ->whereNull('is_deleted')
            ->orderBy('id');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function dualBranchRows(int $offset, int $limit): Collection
    {
        $query = $this->dualBranchClientQuery();
        if (! $query) {
            return collect();
        }

        $workingIds = BranchOffice::workingOfficeIds();
        $clients = $query->skip($offset)->take($limit)->get();

        $officesByClient = ClientMatter::query()
            ->whereIn('client_id', $clients->pluck('id'))
            ->whereIn('office_id', $workingIds)
            ->get(['client_id', 'office_id'])
            ->groupBy('client_id');

        return $clients->map(function (Admin $client) use ($officesByClient) {
            $officeIds = ($officesByClient->get($client->id) ?? collect())
                ->pluck('office_id')
                ->unique()
                ->map(fn ($id) => $this->officeName((int) $id))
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

    private function clientNoMatterQuery()
    {
        if (! Schema::hasTable('admins') || ! Schema::hasTable('client_matters')) {
            return null;
        }

        return Admin::query()
            ->where('type', 'client')
            ->whereNull('is_deleted')
            ->whereDoesntHave('clientMatters')
            ->orderBy('id');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function clientNoMatterRows(int $offset, int $limit): Collection
    {
        $query = $this->clientNoMatterQuery();
        if (! $query) {
            return collect();
        }

        return $query->skip($offset)->take($limit)->get()->map(function (Admin $client) {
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

    private function staffQuery()
    {
        if (! Schema::hasTable('staff')) {
            return null;
        }

        return Staff::query()
            ->where(function ($query) {
                $query->whereNull('office_id')->orWhere('office_id', 0);
            })
            ->orderBy('id');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function staffRows(int $offset, int $limit): Collection
    {
        $query = $this->staffQuery();
        if (! $query) {
            return collect();
        }

        return $query->skip($offset)->take($limit)->get()->map(function (Staff $staff) {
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

    private function moneyQuery()
    {
        if (! Schema::hasTable('account_client_receipts') || ! Schema::hasTable('client_matters')) {
            return null;
        }

        return DB::table('account_client_receipts as r')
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
            ->orderBy('r.id');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function moneyRows(int $offset, int $limit): Collection
    {
        $query = $this->moneyQuery();
        if (! $query) {
            return collect();
        }

        $receipts = $query->skip($offset)->take($limit)->get([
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

    private function officeName(?int $officeId): string
    {
        $this->officeNames ??= BranchOffice::officeNameMap();

        return BranchOffice::officeName($officeId, $this->officeNames);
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
}
