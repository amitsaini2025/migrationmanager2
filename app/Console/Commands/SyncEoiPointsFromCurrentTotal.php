<?php

namespace App\Console\Commands;

use App\Models\ClientEoiReference;
use App\Services\SyncEoiPointsFromCurrentTotalService;
use Illuminate\Console\Command;

class SyncEoiPointsFromCurrentTotal extends Command
{
    protected $signature = 'eoi:sync-points-from-current-total
                            {--dry-run : Preview changes without writing to the database}
                            {--client-id= : Process EOI records for a single client id only}
                            {--eoi-id= : Process a single client_eoi_references id only}
                            {--limit= : Maximum number of EOI records to process}';

    protected $description = 'Set saved EOI Points to the current Points Summary total without changing other EOI fields';

    public function handle(SyncEoiPointsFromCurrentTotalService $sync): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $clientId = $this->option('client-id') !== null ? (int) $this->option('client-id') : null;
        $eoiId = $this->option('eoi-id') !== null ? (int) $this->option('eoi-id') : null;
        $limit = $this->option('limit') !== null ? max((int) $this->option('limit'), 1) : null;

        if ($dryRun) {
            $this->info('Running in DRY-RUN mode — no database changes will be saved.');
        }

        $query = ClientEoiReference::query()
            ->with('client')
            ->orderBy('id');

        if ($clientId !== null && $clientId > 0) {
            $query->where('client_id', $clientId);
        }

        if ($eoiId !== null && $eoiId > 0) {
            $query->where('id', $eoiId);
        }

        if ($limit !== null) {
            $query->limit($limit);
        }

        $records = $query->get();

        if ($records->isEmpty()) {
            $this->warn('No EOI records found to process.');

            return self::SUCCESS;
        }

        $this->info("Found {$records->count()} EOI record(s) to inspect.");

        $summary = [
            'updated' => 0,
            'would_update' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        foreach ($records as $eoi) {
            $result = $sync->sync($eoi, $dryRun);
            $status = $result['status'];
            $summary[$status] = ($summary[$status] ?? 0) + 1;

            if (in_array($status, ['updated', 'would_update', 'failed', 'skipped'], true)) {
                $from = $result['from'] === null || $result['from'] === '' ? 'blank' : $result['from'];
                $to = $result['to'] ?? '-';
                $detail = $result['reason'] ? ' ('.$result['reason'].')' : '';
                $this->line("EOI #{$result['eoi_id']}: {$from} -> {$to}{$detail}");
            }
        }

        $this->newLine();
        $this->info('Updated: '.$summary['updated']);
        $this->info('Would update: '.$summary['would_update']);
        $this->info('Unchanged: '.$summary['unchanged']);
        $this->info('Skipped: '.$summary['skipped']);
        $this->info('Failed: '.$summary['failed']);

        return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
