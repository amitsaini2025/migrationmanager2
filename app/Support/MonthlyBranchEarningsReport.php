<?php

namespace App\Support;

use App\Models\Branch;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MonthlyBranchEarningsReport
{
    public const TIMEZONE = 'Australia/Melbourne';

    /**
     * @return array{start: Carbon, end: Carbon, label: string, month: string}
     */
    public function resolvePeriod(?string $month): array
    {
        $now = Carbon::now(self::TIMEZONE);
        if (is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) === 1) {
            $start = Carbon::createFromFormat('Y-m-d', $month.'-01', self::TIMEZONE)->startOfMonth();
        } else {
            $start = $now->copy()->subMonthNoOverflow()->startOfMonth();
        }

        $end = $start->copy()->endOfMonth();

        return [
            'start' => $start,
            'end' => $end,
            'label' => $start->format('F Y'),
            'month' => $start->format('Y-m'),
        ];
    }

    /**
     * @return array{period: array<string, mixed>, rows: Collection<int, array<string, mixed>>}
     */
    public function summary(?string $month): array
    {
        $period = $this->resolvePeriod($month);
        $buckets = $this->emptyBuckets();

        foreach ($this->receiptsInPeriod($period['start'], $period['end']) as $receipt) {
            $key = $this->bucketKey($receipt->office_id ?? null);
            if (! isset($buckets[$key])) {
                $buckets[$key] = $this->emptyBucket($key, BranchOffice::officeName($key === 'none' ? null : (int) $key));
            }
            $this->addReceiptToBucket($buckets[$key], $receipt);
        }

        $rows = collect($buckets)->values()->map(function (array $bucket) {
            return $this->formatBucket($bucket);
        });

        return [
            'period' => $period,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{period: array<string, mixed>, branch_key: string, branch_name: string, lines: Collection<int, array<string, mixed>>}
     */
    public function listing(?string $month, string $branchKey): array
    {
        $period = $this->resolvePeriod($month);
        $lines = collect();

        foreach ($this->receiptsInPeriod($period['start'], $period['end']) as $receipt) {
            if ($this->bucketKey($receipt->office_id ?? null) !== $branchKey) {
                continue;
            }

            $lines->push([
                'id' => (int) $receipt->id,
                'date' => (string) ($receipt->trans_date ?? ''),
                'type' => $this->lineType($receipt),
                'reference' => (string) ($receipt->invoice_no ?: $receipt->trans_no ?: $receipt->id),
                'client' => trim(($receipt->first_name ?? '').' '.($receipt->last_name ?? '')),
                'matter' => (string) ($receipt->client_unique_matter_no ?? ''),
                'amount' => $this->lineAmount($receipt),
                'gst' => $this->lineGst($receipt),
            ]);
        }

        $branchName = $branchKey === 'none'
            ? 'No office'
            : BranchOffice::officeName((int) $branchKey);

        return [
            'period' => $period,
            'branch_key' => $branchKey,
            'branch_name' => $branchName,
            'lines' => $lines,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function emptyBuckets(): array
    {
        $buckets = [];

        if (Schema::hasTable('branches')) {
            foreach (Branch::query()->orderBy('office_name')->get() as $branch) {
                $buckets[(string) $branch->id] = $this->emptyBucket((string) $branch->id, (string) $branch->office_name);
            }
        }

        $buckets['none'] = $this->emptyBucket('none', 'No office');

        return $buckets;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyBucket(string $key, string $name): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'invoiced' => 0.0,
            'fees_collected' => 0.0,
            'refunds' => 0.0,
            'deposits' => 0.0,
            'disbursements' => 0.0,
            'gst' => 0.0,
        ];
    }

    /**
     * @return Collection<int, object>
     */
    private function receiptsInPeriod(Carbon $start, Carbon $end): Collection
    {
        if (! Schema::hasTable('account_client_receipts')) {
            return collect();
        }

        $rows = DB::table('account_client_receipts as r')
            ->leftJoin('client_matters as m', 'm.id', '=', 'r.client_matter_id')
            ->leftJoin('admins as a', 'a.id', '=', 'r.client_id')
            ->where(function ($query) {
                $query->whereNull('r.void_invoice')->orWhere('r.void_invoice', 0);
            })
            ->where(function ($query) {
                $query->whereNull('r.void_fee_transfer')->orWhere('r.void_fee_transfer', 0);
            })
            ->get([
                'r.id',
                'r.receipt_type',
                'r.client_fund_ledger_type',
                'r.trans_date',
                'r.trans_no',
                'r.invoice_no',
                'r.deposit_amount',
                'r.withdraw_amount',
                'r.gst_included',
                'r.created_at',
                'r.client_id',
                'm.office_id',
                'm.client_unique_matter_no',
                'a.first_name',
                'a.last_name',
            ]);

        return $rows->filter(function ($receipt) use ($start, $end) {
            $date = $this->parseReceiptDate($receipt);
            if ($date === null) {
                return false;
            }

            return $date->betweenIncluded($start->copy()->startOfDay(), $end->copy()->endOfDay());
        })->values();
    }

    private function parseReceiptDate(object $receipt): ?Carbon
    {
        $raw = trim((string) ($receipt->trans_date ?? ''));
        if ($raw !== '') {
            try {
                return Carbon::createFromFormat('d/m/Y', $raw, self::TIMEZONE)->startOfDay();
            } catch (\Throwable) {
                try {
                    return Carbon::parse($raw, self::TIMEZONE)->startOfDay();
                } catch (\Throwable) {
                    // Fall through to created_at.
                }
            }
        }

        if (! empty($receipt->created_at)) {
            return Carbon::parse($receipt->created_at, self::TIMEZONE);
        }

        return null;
    }

    private function bucketKey(mixed $officeId): string
    {
        $id = (int) $officeId;
        if ($id <= 0) {
            return 'none';
        }

        if (Schema::hasTable('branches') && ! Branch::query()->whereKey($id)->exists()) {
            return 'none';
        }

        return (string) $id;
    }

    /**
     * @param  array<string, mixed>  $bucket
     */
    private function addReceiptToBucket(array &$bucket, object $receipt): void
    {
        $type = (int) ($receipt->receipt_type ?? 0);
        $ledger = (string) ($receipt->client_fund_ledger_type ?? '');

        if ($type === 3) {
            $amount = (float) ($receipt->withdraw_amount ?? 0);
            $bucket['invoiced'] += $amount;
            $bucket['gst'] += $this->gstFromAmount($amount, $receipt->gst_included ?? null);

            return;
        }

        if ($type === 1 && $ledger === 'Fee Transfer') {
            $bucket['fees_collected'] += (float) ($receipt->withdraw_amount ?? 0);

            return;
        }

        if ($type === 1 && $ledger === 'Refund') {
            $bucket['refunds'] += (float) ($receipt->withdraw_amount ?? 0);

            return;
        }

        if ($type === 1 && ($ledger === 'Deposit' || $ledger === '')) {
            $bucket['deposits'] += (float) ($receipt->deposit_amount ?? 0);

            return;
        }

        if ($type === 1 && $ledger === 'Disbursement') {
            $amount = (float) ($receipt->withdraw_amount ?? 0);
            $bucket['disbursements'] += $amount;
            $bucket['gst'] += $this->gstFromAmount($amount, $receipt->gst_included ?? null);
        }
    }

    private function gstFromAmount(float $amount, mixed $gstIncluded): float
    {
        if (strcasecmp((string) $gstIncluded, 'Yes') !== 0) {
            return 0.0;
        }

        return round($amount - ($amount / 1.10), 2);
    }

    /**
     * @param  array<string, mixed>  $bucket
     * @return array<string, mixed>
     */
    private function formatBucket(array $bucket): array
    {
        foreach (['invoiced', 'fees_collected', 'refunds', 'deposits', 'disbursements', 'gst'] as $field) {
            $bucket[$field] = round((float) $bucket[$field], 2);
        }

        return $bucket;
    }

    private function lineType(object $receipt): string
    {
        if ((int) $receipt->receipt_type === 3) {
            return 'Invoice';
        }

        $ledger = trim((string) ($receipt->client_fund_ledger_type ?? ''));

        return $ledger !== '' ? $ledger : 'Receipt';
    }

    private function lineAmount(object $receipt): float
    {
        if ((int) $receipt->receipt_type === 3) {
            return round((float) ($receipt->withdraw_amount ?? 0), 2);
        }

        $ledger = (string) ($receipt->client_fund_ledger_type ?? '');
        if ($ledger === 'Deposit' || $ledger === '') {
            return round((float) ($receipt->deposit_amount ?? 0), 2);
        }

        return round((float) ($receipt->withdraw_amount ?? 0), 2);
    }

    private function lineGst(object $receipt): float
    {
        $type = (int) ($receipt->receipt_type ?? 0);
        $ledger = (string) ($receipt->client_fund_ledger_type ?? '');
        if ($type === 3 || ($type === 1 && $ledger === 'Disbursement')) {
            return $this->gstFromAmount($this->lineAmount($receipt), $receipt->gst_included ?? null);
        }

        return 0.0;
    }
}
