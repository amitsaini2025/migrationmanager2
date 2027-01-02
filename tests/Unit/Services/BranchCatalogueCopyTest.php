<?php

namespace Tests\Unit\Services;

use App\Services\BranchCatalogueCopy;
use App\Services\VisaAgreementTemplateLocator;
use Tests\TestCase;

class BranchCatalogueCopyTest extends TestCase
{
    private string $root;

    private BranchCatalogueCopy $copy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'branch-catalogues-'.uniqid('', true);
        mkdir($this->root, 0755, true);
        $this->copy = new BranchCatalogueCopy(new VisaAgreementTemplateLocator($this->root));
    }

    protected function tearDown(): void
    {
        $this->deleteDirectory($this->root);
        $form956Dir = storage_path('app/public/form956');
        $this->deleteDirectory($form956Dir);

        parent::tearDown();
    }

    public function test_office_owned_tables_include_items_that_cannot_stay_shared(): void
    {
        $tables = $this->copy->officeOwnedTables();

        $this->assertArrayHasKey('email_templates', $tables);
        $this->assertArrayHasKey('sms_templates', $tables);
        $this->assertArrayHasKey('email_labels', $tables);
        $this->assertArrayHasKey('tags', $tables);
        $this->assertArrayHasKey('workflow_stage_checklists', $tables);
        $this->assertArrayHasKey('workflow_stage_portal_tasklists', $tables);
        $this->assertArrayHasKey('chatbot_faqs', $tables);
        $this->assertArrayHasKey('agent_details', $tables);
    }

    public function test_form956_copy_writes_a_melbourne_branch_file(): void
    {
        $sharedDir = storage_path('app/public');
        if (! is_dir($sharedDir)) {
            mkdir($sharedDir, 0755, true);
        }

        $shared = $sharedDir.DIRECTORY_SEPARATOR.'form956_template.pdf';
        $createdShared = false;
        if (! is_file($shared)) {
            file_put_contents($shared, 'form956-melbourne');
            $createdShared = true;
        }

        $result = $this->copy->copyForm956('melbourne');

        $this->assertFalse($result['missing']);
        $this->assertSame(1, $result['copied']);
        $this->assertFileExists(storage_path('app/public/form956/melbourne/form956_template.pdf'));

        if ($createdShared) {
            @unlink($shared);
        }
    }

    public function test_melbourne_catalogue_command_fails_when_melbourne_is_missing(): void
    {
        $this->artisan('branch:copy-melbourne-catalogues')
            ->assertFailed();
    }

    private function deleteDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $files = glob($directory.DIRECTORY_SEPARATOR.'*') ?: [];
        foreach ($files as $file) {
            if (is_dir($file)) {
                $this->deleteDirectory($file);
            } else {
                @unlink($file);
            }
        }

        @rmdir($directory);
    }
}
