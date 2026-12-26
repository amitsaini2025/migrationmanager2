<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\ClientMatter;
use App\Support\MatterOfficeAssignment;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MoveIndiaMattersToMelbourne extends Command
{
    private const INDIA_OFFICE_ID = 8;

    private const MELBOURNE_OFFICE_ID = 6;

    protected $signature = 'crm:move-india-matters-to-melbourne
                            {--active-only : Only move matters with matter_status = 1}
                            {--commit : Write office changes and activity logs. Omit this for a dry run}
                            {--force : Skip the confirmation prompt when using --commit}';

    protected $description = 'Move India office matters to Melbourne and log an activity on each client. Dry run unless --commit is passed.';

    public function handle(MatterOfficeAssignment $matterOfficeAssignment): int
    {
        $indiaOffice = $this->officeByIdAndName(self::INDIA_OFFICE_ID, 'INDIA');
        $melbourneOffice = $this->officeByIdAndName(self::MELBOURNE_OFFICE_ID, 'MELBOURNE');

        if ($indiaOffice === null || $melbourneOffice === null) {
            return self::FAILURE;
        }

        $activeOnly = (bool) $this->option('active-only');
        $matters = $this->indiaMattersQuery($indiaOffice->id, $activeOnly)->get();
        $total = $matters->count();
        $activeCount = $matters->filter(fn (ClientMatter $matter): bool => (int) $matter->matter_status === 1)->count();
        $closedCount = $total - $activeCount;

        $this->info('India office: '.$indiaOffice->office_name.' (ID '.$indiaOffice->id.')');
        $this->info('Melbourne office: '.$melbourneOffice->office_name.' (ID '.$melbourneOffice->id.')');
        $this->info('Matters to move: '.$total.' (active: '.$activeCount.', closed: '.$closedCount.')');

        if ($total === 0) {
            $this->info('No India matters found.');

            return self::SUCCESS;
        }

        foreach ($matters->take(15) as $matter) {
            $this->line($this->matterPreviewLine($matter));
        }

        if ($total > 15) {
            $this->line('And '.($total - 15).' more matters.');
        }

        if (! $this->option('commit')) {
            $this->info('Dry run only. Nothing was written. Pass --commit to move these matters and log activities.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Move '.$total.' India matter(s) to Melbourne and log an activity on each client?', false)) {
            $this->warn('Nothing was written.');

            return self::SUCCESS;
        }

        $moved = 0;
        $skipped = 0;

        foreach ($matters as $matter) {
            $matter->refresh();
            $matter->load('office');

            if ((int) $matter->office_id !== (int) $indiaOffice->id) {
                $skipped++;
                $this->warn('Skipped matter '.$matter->id.' because it is no longer on the India office.');

                continue;
            }

            DB::transaction(function () use ($matterOfficeAssignment, $matter, $melbourneOffice): void {
                $matterOfficeAssignment->assign(
                    $matter,
                    (int) $melbourneOffice->id,
                    'This matter office is updated from India to Melbourne.'
                );
            });

            $moved++;
        }

        $remaining = ClientMatter::query()->where('office_id', $indiaOffice->id)->count();

        $this->info("Moved {$moved} matter(s) to Melbourne. Skipped {$skipped}. India matters remaining: {$remaining}.");

        return self::SUCCESS;
    }

    private function officeByIdAndName(int $officeId, string $expectedName): ?Branch
    {
        $office = Branch::query()->find($officeId);

        if ($office === null) {
            $this->error('Office ID '.$officeId.' was not found.');

            return null;
        }

        if (strtoupper(trim((string) $office->office_name)) !== $expectedName) {
            $this->error('Office ID '.$officeId.' is "'.$office->office_name.'", expected '.$expectedName.'.');

            return null;
        }

        return $office;
    }

    /**
     * @return Builder<ClientMatter>
     */
    private function indiaMattersQuery(int $indiaOfficeId, bool $activeOnly)
    {
        $query = ClientMatter::query()
            ->with('office')
            ->where('office_id', $indiaOfficeId)
            ->orderBy('id');

        if ($activeOnly) {
            $query->where('matter_status', 1);
        }

        return $query;
    }

    private function matterPreviewLine(ClientMatter $matter): string
    {
        $matterNo = $matter->client_unique_matter_no ?: 'no matter no';
        $status = (int) $matter->matter_status === 1 ? 'active' : 'closed';

        return 'Matter '.$matter->id.' / client '.$matter->client_id.' / '.$matterNo.' / '.$status;
    }
}
