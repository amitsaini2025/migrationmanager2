<?php

namespace App\Services;

use App\Support\BranchOffice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BranchDocumentNumberService
{
    public const KIND_INVOICE = 'INV';

    public const KIND_OFFICE_RECEIPT = 'REC';

    public const KIND_CLIENT_FUND = 'CFL';

    public const KIND_FEE_TRANSFER = 'FEE';

    public const KIND_DISBURSEMENT = 'DIS';

    public const KIND_REFUND = 'REF';

    /**
     * @var array<string, string>
     */
    private const OFFICE_CODES = [
        'MELBOURNE' => 'MEL',
        'ADELAIDE' => 'ADL',
        'SYDNEY' => 'SYD',
    ];

    public function sequencesTableExists(): bool
    {
        return Schema::hasTable('branch_document_sequences');
    }

    public function nextInvoiceNumber(mixed $matterId): string
    {
        return $this->nextNumber(self::KIND_INVOICE, $matterId);
    }

    public function peekInvoiceNumber(mixed $matterId): string
    {
        return $this->peekNumber(self::KIND_INVOICE, $matterId);
    }

    public function nextOfficeReceiptNumber(mixed $matterId): string
    {
        return $this->nextNumber(self::KIND_OFFICE_RECEIPT, $matterId);
    }

    public function nextClientFundNumber(string $ledgerType, mixed $matterId): string
    {
        return $this->nextNumber($this->kindForLedgerType($ledgerType), $matterId);
    }

    public function isValidInvoiceNumber(string $invoiceNo): bool
    {
        return (bool) preg_match('/^(?:[A-Z]{3}-)?INV-\d+$/', trim($invoiceNo));
    }

    public function officeIdForMatter(mixed $matterId): ?int
    {
        $id = ($matterId !== null && $matterId !== '') ? (int) $matterId : 0;
        $officeId = null;

        if ($id > 0 && Schema::hasTable('client_matters') && Schema::hasColumn('client_matters', 'office_id')) {
            $officeId = DB::table('client_matters')->where('id', $id)->value('office_id');
        }

        return BranchOffice::officeIdOrMelbourne($officeId);
    }

    public function branchCodeForOffice(?int $officeId): string
    {
        $resolvedOfficeId = BranchOffice::officeIdOrMelbourne($officeId);
        if ($resolvedOfficeId === null || ! Schema::hasTable('branches')) {
            return 'MEL';
        }

        $officeName = strtoupper(trim((string) DB::table('branches')->where('id', $resolvedOfficeId)->value('office_name')));
        if (isset(self::OFFICE_CODES[$officeName])) {
            return self::OFFICE_CODES[$officeName];
        }

        $letters = preg_replace('/[^A-Z]/', '', $officeName) ?? '';
        if (strlen($letters) >= 3) {
            return substr($letters, 0, 3);
        }

        return 'MEL';
    }

    public function kindForLedgerType(string $ledgerType): string
    {
        return match ($ledgerType) {
            'Fee Transfer' => self::KIND_FEE_TRANSFER,
            'Disbursement' => self::KIND_DISBURSEMENT,
            'Refund' => self::KIND_REFUND,
            default => self::KIND_CLIENT_FUND,
        };
    }

    private function nextNumber(string $kind, mixed $matterId): string
    {
        if (! $this->sequencesTableExists()) {
            return $this->legacyNextNumber($kind);
        }

        $officeId = $this->officeIdForMatter($matterId);
        if ($officeId === null) {
            return $this->legacyNextNumber($kind);
        }

        return DB::transaction(function () use ($kind, $officeId) {
            $this->ensureSequenceRow($officeId, $kind);

            $counter = DB::table('branch_document_sequences')
                ->where('office_id', $officeId)
                ->where('document_kind', $kind)
                ->lockForUpdate()
                ->first();

            $prefix = $this->formattedPrefix($officeId, $kind);
            $existingMax = $this->maxExistingSuffix($prefix, $kind);
            $next = max((int) ($counter->last_number ?? 0), $existingMax) + 1;

            DB::table('branch_document_sequences')
                ->where('office_id', $officeId)
                ->where('document_kind', $kind)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            return $this->formatNumber($prefix, $next);
        });
    }

    private function peekNumber(string $kind, mixed $matterId): string
    {
        if (! $this->sequencesTableExists()) {
            return $this->legacyPeekNumber($kind);
        }

        $officeId = $this->officeIdForMatter($matterId);
        if ($officeId === null) {
            return $this->legacyPeekNumber($kind);
        }

        $prefix = $this->formattedPrefix($officeId, $kind);
        $counter = 0;
        if ($this->sequencesTableExists()) {
            $counter = (int) DB::table('branch_document_sequences')
                ->where('office_id', $officeId)
                ->where('document_kind', $kind)
                ->value('last_number');
        }

        $next = max($counter, $this->maxExistingSuffix($prefix, $kind)) + 1;

        return $this->formatNumber($prefix, $next);
    }

    private function ensureSequenceRow(int $officeId, string $kind): void
    {
        $exists = DB::table('branch_document_sequences')
            ->where('office_id', $officeId)
            ->where('document_kind', $kind)
            ->exists();

        if ($exists) {
            return;
        }

        try {
            DB::table('branch_document_sequences')->insert([
                'office_id' => $officeId,
                'document_kind' => $kind,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable) {
            // Concurrent first allocation already inserted the unique row.
        }
    }

    private function formattedPrefix(int $officeId, string $kind): string
    {
        return $this->branchCodeForOffice($officeId).'-'.$kind;
    }

    private function formatNumber(string $prefix, int $number): string
    {
        return $prefix.'-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    private function maxExistingSuffix(string $prefix, string $kind): int
    {
        $max = 0;
        $needle = $prefix.'-';
        $tables = $kind === self::KIND_INVOICE
            ? ['account_client_receipts', 'account_all_invoice_receipts']
            : ['account_client_receipts'];

        foreach ($tables as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $columns = ['trans_no'];
            if (Schema::hasColumn($table, 'invoice_no')) {
                $columns[] = 'invoice_no';
            }

            foreach ($columns as $column) {
                $values = DB::table($table)
                    ->where($column, 'like', $needle.'%')
                    ->pluck($column);

                foreach ($values as $value) {
                    if (! is_string($value) || ! str_starts_with($value, $needle)) {
                        continue;
                    }

                    $suffix = substr($value, strlen($needle));
                    if ($suffix !== '' && ctype_digit($suffix)) {
                        $max = max($max, (int) $suffix);
                    }
                }
            }
        }

        return $max;
    }

    private function legacyNextNumber(string $kind): string
    {
        return $this->legacyPeekNumber($kind);
    }

    private function legacyPeekNumber(string $kind): string
    {
        $next = $this->legacyMaxSuffix($kind) + 1;

        return $kind.'-'.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    private function legacyMaxSuffix(string $kind): int
    {
        if ($kind === self::KIND_INVOICE) {
            return $this->legacyMaxInvoiceSuffix();
        }

        if ($kind === self::KIND_OFFICE_RECEIPT) {
            $latest = DB::table('account_client_receipts')
                ->where('receipt_type', 2)
                ->orderByDesc('id')
                ->value('trans_no');

            return $this->legacySuffixFromTransNo(is_string($latest) ? $latest : null);
        }

        $ledgerType = match ($kind) {
            self::KIND_FEE_TRANSFER => 'Fee Transfer',
            self::KIND_DISBURSEMENT => 'Disbursement',
            self::KIND_REFUND => 'Refund',
            default => 'Deposit',
        };

        $latest = DB::table('account_client_receipts')
            ->where('receipt_type', 1)
            ->where('client_fund_ledger_type', $ledgerType)
            ->where('trans_no', 'like', $kind.'-%')
            ->orderByDesc('id')
            ->value('trans_no');

        return $this->legacySuffixFromTransNo(is_string($latest) ? $latest : null);
    }

    private function legacyMaxInvoiceSuffix(): int
    {
        $max = 0;
        foreach (['account_client_receipts', 'account_all_invoice_receipts'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $rows = DB::table($table)
                ->where('receipt_type', 3)
                ->where(function ($query) {
                    $query->where('invoice_no', 'like', 'INV-%')
                        ->orWhere('trans_no', 'like', 'INV-%');
                })
                ->get(['invoice_no', 'trans_no']);

            foreach ($rows as $row) {
                foreach (['invoice_no', 'trans_no'] as $column) {
                    $value = $row->{$column} ?? '';
                    if (is_string($value) && str_starts_with($value, 'INV-')) {
                        $suffix = substr($value, 4);
                        if ($suffix !== '' && ctype_digit($suffix)) {
                            $max = max($max, (int) $suffix);
                        }
                    }
                }
            }
        }

        return $max;
    }

    private function legacySuffixFromTransNo(?string $transNo): int
    {
        if ($transNo === null || $transNo === '') {
            return 0;
        }

        $parts = explode('-', $transNo);

        return isset($parts[1]) ? (int) $parts[1] : 0;
    }
}
