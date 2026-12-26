<?php

namespace App\Console\Commands;

use App\Models\BookingAppointment;
use App\Services\BansalAppointmentSync\RestoreMissingBansalAppointmentsService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'booking:restore-missing-bansal-appointments')]
class RestoreMissingBansalAppointments extends Command
{
    protected $signature = 'booking:restore-missing-bansal-appointments
                            {--dry-run : Preview restore actions without creating or updating records}
                            {--force : Skip confirmation prompt}
                            {--bansal-id= : Restore only this bansal_appointment_id from the locked set}
                            {--limit= : Restore at most this many records from the locked set}
                            {--expected=32 : Abort unless this many CRM rows match the locked filter}
                            {--delay=1 : Seconds to wait between API calls}';

    protected $description = 'Restore the locked set of CRM appointments that are missing on the Bansal website';

    public function handle(RestoreMissingBansalAppointmentsService $restoreService): int
    {
        $bansalId = $this->option('bansal-id') !== null && $this->option('bansal-id') !== ''
            ? (int) $this->option('bansal-id')
            : null;
        $limit = $this->option('limit') !== null && $this->option('limit') !== ''
            ? (int) $this->option('limit')
            : null;

        if ($bansalId !== null && ! $restoreService->isWithinLockedRange($bansalId)) {
            $this->error("Aborting: bansal_appointment_id {$bansalId} is outside the locked range 7678-8343. No changes were made.");

            return self::FAILURE;
        }

        if ($limit !== null && $limit < 1) {
            $this->error('Aborting: --limit must be 1 or greater. No changes were made.');

            return self::FAILURE;
        }

        $appointments = $restoreService->eligibleQuery($bansalId, $limit)->get();
        $count = $appointments->count();
        $expected = (int) $this->option('expected');
        $isPartialRun = $bansalId !== null || $limit !== null;

        $this->info('Locked filter: bansal_appointment_id 7678-8343 and appointment_datetime > 2027-01-03 00:00:00');
        if ($bansalId !== null) {
            $this->info("Single-record mode: bansal_appointment_id {$bansalId}");
        }
        if ($limit !== null) {
            $this->info("Batch mode: at most {$limit} record(s)");
        }
        $this->info("Matched {$count} CRM appointment(s).");

        if ($bansalId !== null && $count !== 1) {
            $this->error("Aborting: expected 1 matching record for bansal_appointment_id {$bansalId}, found {$count}. No changes were made.");

            return self::FAILURE;
        }

        if (! $isPartialRun && $count !== $expected) {
            $this->error("Aborting: expected {$expected} record(s), found {$count}. No changes were made.");

            return self::FAILURE;
        }

        if ($isPartialRun && $count === 0) {
            $this->error('Aborting: no matching records found. No changes were made.');

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->warn('DRY RUN — no Bansal creates or CRM updates will be made.');
            $this->newLine();
            $this->displayPreviewTable($appointments, $restoreService);

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Restore {$count} appointment(s) on Bansal and update only those CRM bansal_appointment_id values?", false)) {
            $this->info('Cancelled.');

            return self::SUCCESS;
        }

        $delay = max(0, (int) $this->option('delay'));
        $stats = [
            'created' => 0,
            'linked' => 0,
            'already_on_bansal' => 0,
            'skipped_cancelled' => 0,
            'failed' => 0,
        ];

        foreach ($appointments as $index => $appointment) {
            $oldBansalId = $appointment->bansal_appointment_id;

            try {
                $result = $restoreService->restore($appointment);
                $action = $result['action'];

                if (isset($stats[$action])) {
                    $stats[$action]++;
                } else {
                    $stats['failed']++;
                    $action = 'failed';
                }

                if ($action === 'failed') {
                    $this->error("  ✗ CRM #{$appointment->id}: {$result['error']}");
                } else {
                    $this->info(sprintf(
                        '  ✓ CRM #%d old Bansal ID %s → %s (%s)',
                        $appointment->id,
                        $oldBansalId,
                        $result['bansal_appointment_id'] ?? '—',
                        $action
                    ));
                }
            } catch (\Throwable $e) {
                $stats['failed']++;
                $this->error("  ✗ CRM #{$appointment->id}: {$e->getMessage()}");
            }

            if ($delay > 0 && $index < ($count - 1)) {
                sleep($delay);
            }
        }

        $this->newLine();
        $this->table(
            ['Result', 'Count'],
            [
                ['Created new Bansal record', $stats['created']],
                ['Linked existing Bansal record', $stats['linked']],
                ['Already on Bansal, left unchanged', $stats['already_on_bansal']],
                ['Skipped cancelled', $stats['skipped_cancelled']],
                ['Failed', $stats['failed']],
                ['Total', $count],
            ]
        );

        return $stats['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  Collection<int, BookingAppointment>  $appointments
     */
    protected function displayPreviewTable($appointments, RestoreMissingBansalAppointmentsService $restoreService): void
    {
        $rows = [];

        foreach ($appointments as $appointment) {
            try {
                $preview = $restoreService->preview($appointment);
                $planned = $preview['action'];
                $targetId = $preview['bansal_appointment_id'] ?? 'new auto ID';
            } catch (\Throwable $e) {
                $planned = 'error';
                $targetId = $e->getMessage();
            }

            $rows[] = [
                $appointment->id,
                $appointment->bansal_appointment_id,
                $appointment->client_email,
                $appointment->appointment_datetime?->format('Y-m-d H:i'),
                $appointment->status,
                $planned,
                $targetId,
            ];
        }

        $this->table(
            ['CRM ID', 'Current Bansal ID', 'Email', 'DateTime', 'Status', 'Planned action', 'Target Bansal ID'],
            $rows
        );
    }
}
