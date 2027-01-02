<?php

namespace Tests\Unit\Console;

use App\Services\VisaAgreementTemplateLocator;
use Tests\TestCase;

class CopyMelbourneAgreementTemplatesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'agreement-copy-'.uniqid('', true);
        mkdir($this->root, 0755, true);
        $this->app->instance(
            VisaAgreementTemplateLocator::class,
            new VisaAgreementTemplateLocator($this->root)
        );
    }

    protected function tearDown(): void
    {
        $this->deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_command_fails_when_melbourne_documents_are_missing(): void
    {
        $this->artisan('agreements:copy-melbourne-templates')
            ->assertFailed();
    }

    public function test_command_copies_melbourne_documents_into_each_branch_folder(): void
    {
        file_put_contents($this->root.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx', 'melbourne-general');

        $this->artisan('agreements:copy-melbourne-templates')
            ->assertSuccessful();

        foreach (['melbourne', 'adelaide', 'sydney'] as $slug) {
            $copied = $this->root.DIRECTORY_SEPARATOR.$slug.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx';
            $this->assertFileExists($copied);
            $this->assertSame('melbourne-general', file_get_contents($copied));
        }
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
