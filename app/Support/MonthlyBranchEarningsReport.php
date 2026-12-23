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

    /** @var array<int, string>|null */
    private ?array $officeNames = null;

    /** @var list<int>|null */
    private ?array $branchIds = null;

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
     * @return array{period: array<string, mixed>, rows: Collection<int, array<string, mixed>>, dates_to_correct: Collection<int, array<string, mixed>>}
     */
    public function summary(?string $month): array
    {
        $period = $this->resolvePeriod($month);
        $buckets = $this->emptyBuckets();
        $datesToCorrect = collect();
        $linesByReceipt = $this->invoiceLinesByReceiptId();

        foreach ($this->receipts() as $receipt) {
            $parsed = $this->parseReceiptDate($receipt);
            if ($parsed['status'] !== 'ok') {
                $datesToCorrect->push($this->dateCorrectionRow($receipt, $parsed['raw']));

                continue;
            }

            if (! $parsed['date']->betweenIncluded($period['start']->copy()->startOfDay(), $period['end']->copy()->endOfDay())) {
                continue;
            }

            $key = $this->bucketKey($receipt->office_id ?? null);
            if (! isset($buckets[$key])) {
                $buckets[$key] = $this->emptyBucket($key, BranchOffice::officeName($key === 'none' ? null : (int) $key, $this->officeNames()));
            }
            $this->addReceiptToBucket($buckets[$key], $receipt, $linesByReceipt);
        }

        $rows = collect($buckets)->values()->map(function (array $bucket) {
            return $this->formatBucket($bucket);
        });

        return [
            'period' => $period,
            'rows' => $rows,
            'dates_to_correct' => $datesToCorrect->values(),
        ];
    }

    /**
     * @return array{period: array<string, mixed>, branch_key: string, branch_name: string, lines: Collection<int, array<string, mixed>>}
     */
    public function listing(?string $month, string $branchKey): array
    {
        $period = $this->resolvePeriod($month);
        $lines = collect();
        $linesByReceipt = $this->invoiceLinesByReceiptId();

        foreach ($this->receipts() as $receipt) {
            $parsed = $this->parseReceiptDate($receipt);
            if ($parsed['status'] !== 'ok') {
                continue;
            }
            if (! $parsed['date']->betweenIncluded($period['start']->copy()->startOfDay(), $period['end']->copy()->endOfDay())) {
                continue;
            }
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
                'gst' => $this->lineGst($receipt, $linesByReceipt),
            ]);
        }

        $branchName = $branchKey === 'none'
            ? 'No office'
            : BranchOffice::officeName((int) $branchKey, $this->officeNames());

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
            'office_receipts' => 0.0,
            'refunds' => 0.0,
            'deposits' => 0.0,
            'disbursements' => 0.0,
            'gst' => 0.0,
        ];
    }

    /**
     * @return Collection<int, object>
     */
    private function receipts(): Collection
    {
        if (! Schema::hasTable('account_client_receipts')) {
            return collect();
        }

        $columns = [
            'r.id',
            'r.receipt_id',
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
        ];

        if (Schema::hasColumn('account_client_receipts', 'save_type')) {
            $columns[] = 'r.save_type';
        }

        return DB::table('account_client_receipts as r')
            ->leftJoin('client_matters as m', 'm.id', '=', 'r.client_matter_id')
            ->leftJoin('admins as a', 'a.id', '=', 'r.client_id')
            ->where(function ($query) {
                $query->whereNull('r.void_invoice')->orWhere('r.void_invoice', 0);
            })
            ->where(function ($query) {
                $query->whereNull('r.void_fee_transfer')->orWhere('r.void_fee_transfer', 0);
            })
            ->get($columns)
            ->filter(function ($receipt) {
                $type = (int) ($receipt->receipt_type ?? 0);
                $saveType = strtolower(trim((string) ($receipt->save_type ?? '')));

                return ! (($type === 2 || $type === 3) && $saveType === 'draft');
            })
            ->values();
    }

    /**
     * @return array{status: string, date: ?Carbon, raw: string}
     */
    private function parseReceiptDate(object $receipt): array
    {
        $raw = trim((string) ($receipt->trans_date ?? ''));
        if ($raw === '') {
            return ['status' => 'bad', 'date' => null, 'raw' => ''];
        }

        foreach (['d/m/Y', 'd/m/y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $raw, self::TIMEZONE);
                if ($date !== false && $date->format($format) === $raw) {
                    return ['status' => 'ok', 'date' => $date->startOfDay(), 'raw' => $raw];
                }
            } catch (\Throwable) {
                // Try the next accepted format.
            }
        }

        return ['status' => 'bad', 'date' => null, 'raw' => $raw];
    }

    /**
     * @return array<string, mixed>
     */
    private function dateCorrectionRow(object $receipt, string $raw): array
    {
        return [
            'id' => (int) $receipt->id,
            'date' => $raw !== '' ? $raw : 'Missing',
            'type' => $this->lineType($receipt),
            'reference' => (string) ($receipt->invoice_no ?: $receipt->trans_no ?: $receipt->id),
            'client' => trim(($receipt->first_name ?? '').' '.($receipt->last_name ?? '')),
            'matter' => (string) ($receipt->client_unique_matter_no ?? ''),
            'branch' => BranchOffice::officeName(
                isset($receipt->office_id) ? (int) $receipt->office_id : null,
                $this->officeNames()
            ),
        ];
    }

    private function bucketKey(mixed $officeId): string
    {
        $id = (int) $officeId;
        if ($id <= 0) {
            return 'none';
        }

        if (! in_array($id, $this->branchIds(), true)) {
            return 'none';
        }

        return (string) $id;
    }

    /**
     * @param  array<string, mixed>  $bucket
     * @param  array<int, Collection<int, object>>  $linesByReceipt
     */
    private function addReceiptToBucket(array &$bucket, object $receipt, array $linesByReceipt): void
    {
        $type = (int) ($receipt->receipt_type ?? 0);
        $ledger = (string) ($receipt->client_fund_ledger_type ?? '');

        if ($type === 3) {
            $amount = (float) ($receipt->withdraw_amount ?? 0);
            $bucket['invoiced'] += $amount;
            $bucket['gst'] += $this->invoiceGst($receipt, $linesByReceipt);

            return;
        }

        if ($type === 2) {
            $bucket['office_receipts'] += (float) ($receipt->deposit_amount ?? 0);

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

    /**
     * @param  array<int, Collection<int, object>>  $linesByReceipt
     */
    private function invoiceGst(object $receipt, array $linesByReceipt): float
    {
        $receiptId = (int) ($receipt->receipt_id ?? 0);
        $lines = $receiptId > 0 ? ($linesByReceipt[$receiptId] ?? collect()) : collect();

        if ($lines->isEmpty()) {
            return $this->gstFromAmount((float) ($receipt->withdraw_amount ?? 0), $receipt->gst_included ?? null);
        }

        $gst = 0.0;
        foreach ($lines as $line) {
            $amount = (float) ($line->withdraw_amount ?? 0);
            if (strcasecmp((string) ($line->payment_type ?? ''), 'Discount') === 0) {
                $amount = -$amount;
            }
            $gst += $this->gstFromAmount($amount, $line->gst_included ?? null);
        }

        return round($gst, 2);
    }

    private function gstFromAmount(float $amount, mixed $gstIncluded): float
    {
        if (strcasecmp((string) $gstIncluded, 'Yes') !== 0) {
            return 0.0;
        }

        return round($amount - ($amount / 1.10), 2);
    }

    /**
     * @return array<int, Collection<int, object>>
     */
    private function invoiceLinesByReceiptId(): array
    {
        if (! Schema::hasTable('account_all_invoice_receipts')) {
            return [];
        }

        return DB::table('account_all_invoice_receipts')
            ->where('receipt_type', 3)
            ->get(['receipt_id', 'withdraw_amount', 'gst_included', 'payment_type'])
            ->groupBy(fn ($line) => (int) $line->receipt_id)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $bucket
     * @return array<string, mixed>
     */
    private function formatBucket(array $bucket): array
    {
        foreach (['invoiced', 'fees_collected', 'office_receipts', 'refunds', 'deposits', 'disbursements', 'gst'] as $field) {
            $bucket[$field] = round((float) $bucket[$field], 2);
        }

        return $bucket;
    }

    private function lineType(object $receipt): string
    {
        $type = (int) $receipt->receipt_type;
        if ($type === 3) {
            return 'Invoice';
        }
        if ($type === 2) {
            return 'Office receipt';
        }

        $ledger = trim((string) ($receipt->client_fund_ledger_type ?? ''));

        return $ledger !== '' ? $ledger : 'Receipt';
    }

    private function lineAmount(object $receipt): float
    {
        $type = (int) $receipt->receipt_type;
        if ($type === 3) {
            return round((float) ($receipt->withdraw_amount ?? 0), 2);
        }
        if ($type === 2) {
            return round((float) ($receipt->deposit_amount ?? 0), 2);
        }

        $ledger = (string) ($receipt->client_fund_ledger_type ?? '');
        if ($ledger === 'Deposit' || $ledger === '') {
            return round((float) ($receipt->deposit_amount ?? 0), 2);
        }

        return round((float) ($receipt->withdraw_amount ?? 0), 2);
    }

    /**
     * @param  array<int, Collection<int, object>>  $linesByReceipt
     */
    private function lineGst(object $receipt, array $linesByReceipt): float
    {
        $type = (int) ($receipt->receipt_type ?? 0);
        $ledger = (string) ($receipt->client_fund_ledger_type ?? '');
        if ($type === 3) {
            return $this->invoiceGst($receipt, $linesByReceipt);
        }
        if ($type === 1 && $ledger === 'Disbursement') {
            return $this->gstFromAmount($this->lineAmount($receipt), $receipt->gst_included ?? null);
        }

        return 0.0;
    }

    /**
     * @return array<int, string>
     */
    private function officeNames(): array
    {
        return $this->officeNames ??= BranchOffice::officeNameMap();
    }

    /**
     * @return list<int>
     */
    private function branchIds(): array
    {
        if ($this->branchIds !== null) {
            return $this->branchIds;
        }

        if (! Schema::hasTable('branches')) {
            return $this->branchIds = [];
        }

        return $this->branchIds = Branch::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
