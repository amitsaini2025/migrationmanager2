<?php

namespace Tests\Unit;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClientPortalDocumentMoveActionTest extends TestCase
{
    #[Test]
    public function client_portal_documents_tab_move_sends_client_portal_source(): void
    {
        $portal = file_get_contents($this->projectPath('resources/views/crm/clients/tabs/client_portal.blade.php'));
        Assert::assertNotFalse($portal);
        Assert::assertStringContainsString("url: '/documents/move'", $portal);
        Assert::assertStringContainsString("source: 'client_portal'", $portal);
        Assert::assertStringContainsString('moveDocumentSubmitBtn', $portal);
    }

    #[Test]
    public function personal_and_visa_document_moves_do_not_send_client_portal_source(): void
    {
        $personal = file_get_contents($this->projectPath('resources/views/crm/clients/tabs/personal_documents.blade.php'));
        $visa = file_get_contents($this->projectPath('resources/views/crm/clients/tabs/visa_documents.blade.php'));
        $nomination = file_get_contents($this->projectPath('resources/views/crm/companies/tabs/nomination_documents.blade.php'));

        Assert::assertNotFalse($personal);
        Assert::assertNotFalse($visa);
        Assert::assertNotFalse($nomination);

        Assert::assertStringContainsString('/documents/move', $personal);
        Assert::assertStringContainsString('/documents/move', $visa);
        Assert::assertStringContainsString('/documents/move', $nomination);

        Assert::assertStringNotContainsString("source: 'client_portal'", $personal);
        Assert::assertStringNotContainsString("source: 'client_portal'", $visa);
        Assert::assertStringNotContainsString("source: 'client_portal'", $nomination);
    }

    #[Test]
    public function move_document_creates_client_portal_action_only_for_portal_moves(): void
    {
        $controller = file_get_contents($this->projectPath('app/Http/Controllers/CRM/Clients/ClientDocumentsController.php'));
        Assert::assertNotFalse($controller);

        Assert::assertStringContainsString("'source' => 'nullable|in:client_portal'", $controller);
        Assert::assertStringContainsString('createClientPortalActionForMovedDocument', $controller);
        Assert::assertStringContainsString("\$request->input('source') !== 'client_portal'", $controller);
        Assert::assertStringContainsString('ClientPortalActionNoteService::createGroupedForMatter', $controller);
        Assert::assertStringContainsString('$oldMatterId', $controller);
        Assert::assertStringContainsString('$oldCpListId', $controller);
        Assert::assertStringContainsString('moved to ', $controller);
    }

    private function projectPath(string $relative): string
    {
        return dirname(__DIR__, 2).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }
}
