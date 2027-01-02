<?php

namespace App\Services;

use App\Models\Branch;
use App\Support\BranchOffice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gives Melbourne its own catalogue copies, then copies those Melbourne rows to another branch.
 */
class BranchCatalogueCopy
{
    public function __construct(private VisaAgreementTemplateLocator $agreementTemplates) {}

    /**
     * @return array<string, array{assigned: int, copied: int, skipped: int, missing: bool}>
     */
    public function assignCurrentCataloguesToMelbourne(bool $dryRun = false): array
    {
        $melbourneId = BranchOffice::melbourneId();
        if ($melbourneId === null) {
            return [
                'melbourne' => ['assigned' => 0, 'copied' => 0, 'skipped' => 0, 'missing' => true],
            ];
        }

        $results = [];
        foreach ($this->officeOwnedTables() as $table => $matchColumns) {
            $results[$table] = $this->assignNullOfficeRows($table, $melbourneId, $dryRun);
        }

        $results['cost_agreements'] = $this->copyAgreementFiles('melbourne', false, $dryRun);
        $results['form956'] = $this->copyForm956('melbourne', false, $dryRun);
        $results['first_email_images'] = $this->copyFirstEmailImages('melbourne', false, $dryRun);
        $results['invoice_header'] = ['assigned' => 0, 'copied' => 0, 'skipped' => 1, 'missing' => false];

        return $results;
    }

    /**
     * @return array<string, array{assigned: int, copied: int, skipped: int, missing: bool}>
     */
    public function copyMelbourneCataloguesToBranch(int $targetOfficeId, bool $force = false, bool $dryRun = false): array
    {
        $melbourneId = BranchOffice::melbourneId();
        $target = Branch::query()->find($targetOfficeId);
        if ($melbourneId === null || $target === null) {
            return [
                'melbourne' => ['assigned' => 0, 'copied' => 0, 'skipped' => 0, 'missing' => true],
            ];
        }

        $slug = $this->agreementTemplates->slugForOfficeName((string) $target->office_name);
        $results = [];

        foreach ($this->officeOwnedTables() as $table => $matchColumns) {
            $results[$table] = $this->copyOfficeRows($table, $matchColumns, $melbourneId, $targetOfficeId, $force, $dryRun);
        }

        $results['cost_agreements'] = $this->copyAgreementFiles($slug, $force, $dryRun);
        $results['form956'] = $this->copyForm956($slug, $force, $dryRun);
        $results['first_email_images'] = $this->copyFirstEmailImages($slug, $force, $dryRun);
        $results['invoice_header'] = $this->copyInvoiceHeader($melbourneId, $targetOfficeId, $force, $dryRun);

        return $results;
    }

    /**
     * @return array<string, list<string>>
     */
    public function officeOwnedTables(): array
    {
        return [
            'email_templates' => ['type', 'alias', 'matter_id', 'name'],
            'sms_templates' => ['alias', 'title'],
            'email_labels' => ['name', 'type', 'user_id'],
            'tags' => ['name', 'tag_type'],
            'workflow_stage_checklists' => ['workflow_id', 'workflow_stage_id', 'name'],
            'workflow_stage_portal_tasklists' => ['workflow_id', 'workflow_stage_id', 'name'],
            'chatbot_faqs' => ['question'],
            'agent_details' => ['marn_number', 'email', 'business_name'],
        ];
    }

    /**
     * @return array{assigned: int, copied: int, skipped: int, missing: bool}
     */
    private function assignNullOfficeRows(string $table, int $melbourneId, bool $dryRun): array
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'office_id')) {
            return ['assigned' => 0, 'copied' => 0, 'skipped' => 0, 'missing' => true];
        }

        $query = DB::table($table)->where(function ($inner) {
            $inner->whereNull('office_id')->orWhere('office_id', 0);
        });
        $count = (clone $query)->count();

        if (! $dryRun && $count > 0) {
            $query->update(['office_id' => $melbourneId]);
        }

        return ['assigned' => $count, 'copied' => 0, 'skipped' => 0, 'missing' => false];
    }

    /**
     * @param  list<string>  $matchColumns
     * @return array{assigned: int, copied: int, skipped: int, missing: bool}
     */
    private function copyOfficeRows(
        string $table,
        array $matchColumns,
        int $melbourneId,
        int $targetOfficeId,
        bool $force,
        bool $dryRun
    ): array {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'office_id')) {
            return ['assigned' => 0, 'copied' => 0, 'skipped' => 0, 'missing' => true];
        }

        $sourceRows = DB::table($table)->where('office_id', $melbourneId)->get();
        $copied = 0;
        $skipped = 0;
        $columns = Schema::getColumnListing($table);

        foreach ($sourceRows as $sourceRow) {
            $source = (array) $sourceRow;
            $existing = $this->findMatchingTargetRow($table, $matchColumns, $columns, $source, $targetOfficeId);

            if ($existing !== null && ! $force) {
                $skipped++;

                continue;
            }

            $payload = $source;
            unset($payload['id']);
            $payload['office_id'] = $targetOfficeId;
            if (array_key_exists('usage_count', $payload)) {
                $payload['usage_count'] = 0;
            }
            if (array_key_exists('created_at', $payload)) {
                $payload['created_at'] = now();
            }
            if (array_key_exists('updated_at', $payload)) {
                $payload['updated_at'] = now();
            }

            if (! $dryRun) {
                if ($existing !== null) {
                    DB::table($table)->where('id', $existing->id)->update($payload);
                } else {
                    DB::table($table)->insert($payload);
                }
            }

            $copied++;
        }

        return ['assigned' => 0, 'copied' => $copied, 'skipped' => $skipped, 'missing' => false];
    }

    /**
     * @param  list<string>  $matchColumns
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $source
     */
    private function findMatchingTargetRow(
        string $table,
        array $matchColumns,
        array $columns,
        array $source,
        int $targetOfficeId
    ): ?object {
        $query = DB::table($table)->where('office_id', $targetOfficeId);

        foreach ($matchColumns as $column) {
            if (! in_array($column, $columns, true)) {
                continue;
            }
            $query->where($column, $source[$column] ?? null);
        }

        return $query->first();
    }

    /**
     * @return array{assigned: int, copied: int, skipped: int, missing: bool}
     */
    private function copyAgreementFiles(string $slug, bool $force, bool $dryRun): array
    {
        $result = $this->agreementTemplates->copyMelbourneTemplatesToBranch($slug, $force, $dryRun);

        return [
            'assigned' => 0,
            'copied' => count($result['copied']),
            'skipped' => count($result['skipped']),
            'missing' => $result['missing_source'],
        ];
    }

    /**
     * @return array{assigned: int, copied: int, skipped: int, missing: bool}
     */
    public function copyForm956(string $slug, bool $force = false, bool $dryRun = false): array
    {
        $shared = storage_path('app/public/form956_template.pdf');
        $melbourne = storage_path('app/public/form956/melbourne/form956_template.pdf');
        $source = is_file($melbourne) ? $melbourne : $shared;
        $destination = storage_path('app/public/form956/'.$this->agreementTemplates->slugForOfficeName($slug).'/form956_template.pdf');

        return $this->copyFile($source, $destination, $force, $dryRun);
    }

    /**
     * @return array{assigned: int, copied: int, skipped: int, missing: bool}
     */
    public function copyFirstEmailImages(string $slug, bool $force = false, bool $dryRun = false): array
    {
        $sourceDir = public_path('uploads/email-templates');
        $melbourneDir = public_path('uploads/email-templates/melbourne');
        $fromDir = is_dir($melbourneDir) ? $melbourneDir : $sourceDir;
        $destinationDir = public_path('uploads/email-templates/'.$this->agreementTemplates->slugForOfficeName($slug));

        if (! is_dir($fromDir)) {
            return ['assigned' => 0, 'copied' => 0, 'skipped' => 0, 'missing' => true];
        }

        $copied = 0;
        $skipped = 0;
        $files = glob($fromDir.DIRECTORY_SEPARATOR.'*') ?: [];

        if (! $dryRun && ! is_dir($destinationDir)) {
            mkdir($destinationDir, 0755, true);
        }

        foreach ($files as $file) {
            if (! is_file($file)) {
                continue;
            }

            $result = $this->copyFile($file, $destinationDir.DIRECTORY_SEPARATOR.basename($file), $force, $dryRun);
            $copied += $result['copied'];
            $skipped += $result['skipped'];
        }

        return ['assigned' => 0, 'copied' => $copied, 'skipped' => $skipped, 'missing' => false];
    }

    /**
     * @return array{assigned: int, copied: int, skipped: int, missing: bool}
     */
    private function copyInvoiceHeader(int $melbourneId, int $targetOfficeId, bool $force, bool $dryRun): array
    {
        if (! Schema::hasTable('branches') || ! Schema::hasColumn('branches', 'invoice_legal_name')) {
            return ['assigned' => 0, 'copied' => 0, 'skipped' => 0, 'missing' => true];
        }

        $melbourne = Branch::query()->find($melbourneId);
        $target = Branch::query()->find($targetOfficeId);
        if ($melbourne === null || $target === null) {
            return ['assigned' => 0, 'copied' => 0, 'skipped' => 0, 'missing' => true];
        }

        $fields = ['invoice_legal_name', 'invoice_abn', 'invoice_email', 'invoice_phone', 'invoice_logo_path'];
        $alreadySet = collect($fields)->contains(fn (string $field) => filled($target->{$field}));
        if ($alreadySet && ! $force) {
            return ['assigned' => 0, 'copied' => 0, 'skipped' => 1, 'missing' => false];
        }

        if (! $dryRun) {
            foreach ($fields as $field) {
                $target->{$field} = $melbourne->{$field};
            }
            $target->save();
        }

        return ['assigned' => 0, 'copied' => 1, 'skipped' => 0, 'missing' => false];
    }

    /**
     * @return array{assigned: int, copied: int, skipped: int, missing: bool}
     */
    private function copyFile(string $source, string $destination, bool $force, bool $dryRun): array
    {
        if (! is_file($source)) {
            return ['assigned' => 0, 'copied' => 0, 'skipped' => 0, 'missing' => true];
        }

        if (is_file($destination) && ! $force) {
            return ['assigned' => 0, 'copied' => 0, 'skipped' => 1, 'missing' => false];
        }

        if (! $dryRun) {
            $directory = dirname($destination);
            if (! is_dir($directory)) {
                mkdir($directory, 0755, true);
            }
            if (! @copy($source, $destination)) {
                return ['assigned' => 0, 'copied' => 0, 'skipped' => 1, 'missing' => false];
            }
        }

        return ['assigned' => 0, 'copied' => 1, 'skipped' => 0, 'missing' => false];
    }
}
