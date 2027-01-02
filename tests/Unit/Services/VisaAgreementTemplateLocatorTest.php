<?php

namespace Tests\Unit\Services;

use App\Services\VisaAgreementTemplateLocator;
use Tests\TestCase;

class VisaAgreementTemplateLocatorTest extends TestCase
{
    private string $root;

    private VisaAgreementTemplateLocator $locator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'agreement-templates-'.uniqid('', true);
        mkdir($this->root, 0755, true);
        $this->locator = new VisaAgreementTemplateLocator($this->root);
    }

    protected function tearDown(): void
    {
        $this->deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_slug_for_office_name_normalises_branch_names(): void
    {
        $this->assertSame('melbourne', $this->locator->slugForOfficeName('Melbourne'));
        $this->assertSame('adelaide', $this->locator->slugForOfficeName(' Adelaide '));
        $this->assertSame('sydney', $this->locator->slugForOfficeName('SYDNEY'));
        $this->assertSame('melbourne', $this->locator->slugForOfficeName(''));
    }

    public function test_adelaide_uses_its_own_copy_when_present(): void
    {
        $this->writeDocx($this->root.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx', 'shared');
        $adelaideDir = $this->locator->branchDirectory('adelaide');
        mkdir($adelaideDir, 0755, true);
        $this->writeDocx($adelaideDir.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx', 'adelaide');

        $path = $this->locator->existingPathForSlug('Service_Agreement_general.docx', 'adelaide');

        $this->assertSame($adelaideDir.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx', $path);
        $this->assertSame('adelaide', file_get_contents($path));
    }

    public function test_adelaide_falls_back_to_melbourne_folder_then_shared_root(): void
    {
        $this->writeDocx($this->root.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx', 'shared');

        $sharedPath = $this->locator->existingPathForSlug('Service_Agreement_general.docx', 'adelaide');
        $this->assertSame($this->root.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx', $sharedPath);

        $melbourneDir = $this->locator->branchDirectory('melbourne');
        mkdir($melbourneDir, 0755, true);
        $this->writeDocx($melbourneDir.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx', 'melbourne');

        $melbournePath = $this->locator->existingPathForSlug('Service_Agreement_general.docx', 'adelaide');
        $this->assertSame($melbourneDir.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx', $melbournePath);
    }

    public function test_copy_melbourne_templates_creates_branch_copies_without_overwriting(): void
    {
        $this->writeDocx($this->root.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx', 'melbourne-general');
        $this->writeDocx($this->root.DIRECTORY_SEPARATOR.'Service_Agreement_PSA.docx', 'melbourne-psa');

        $firstCopy = $this->locator->copyMelbourneTemplatesToBranch('adelaide');
        $this->assertFalse($firstCopy['missing_source']);
        $this->assertEqualsCanonicalizing(
            ['Service_Agreement_general.docx', 'Service_Agreement_PSA.docx'],
            $firstCopy['copied']
        );

        $adelaideGeneral = $this->locator->branchDirectory('adelaide').DIRECTORY_SEPARATOR.'Service_Agreement_general.docx';
        $this->assertSame('melbourne-general', file_get_contents($adelaideGeneral));

        $this->writeDocx($adelaideGeneral, 'adelaide-edited');
        $secondCopy = $this->locator->copyMelbourneTemplatesToBranch('adelaide');

        $this->assertSame([], $secondCopy['copied']);
        $this->assertEqualsCanonicalizing(
            ['Service_Agreement_general.docx', 'Service_Agreement_PSA.docx'],
            $secondCopy['skipped']
        );
        $this->assertSame('adelaide-edited', file_get_contents($adelaideGeneral));
    }

    public function test_path_lookup_rejects_directory_traversal(): void
    {
        $this->writeDocx($this->root.DIRECTORY_SEPARATOR.'Service_Agreement_general.docx', 'shared');

        $this->assertNull($this->locator->existingPathForSlug('../Service_Agreement_general.docx', 'melbourne'));
    }

    private function writeDocx(string $path, string $contents): void
    {
        file_put_contents($path, $contents);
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
