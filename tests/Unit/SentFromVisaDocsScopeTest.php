<?php

namespace Tests\Unit;

use App\Models\Document;
use Tests\TestCase;

class SentFromVisaDocsScopeTest extends TestCase
{
    public function test_sent_from_visa_docs_scope_is_visa_and_file_docs_not_signed(): void
    {
        $query = Document::query()->sentFromVisaDocs();

        $this->assertSame(['visa', 'nomination', 'placed', 'sent'], $query->getBindings());
        $this->assertStringContainsString('doc_type', $query->toSql());
        $this->assertStringNotContainsString('created_by', $query->toSql());
        $this->assertStringNotContainsString('signed', $query->toSql());
    }

    public function test_signature_workflow_scope_still_requires_created_by(): void
    {
        $sql = Document::query()->forSignatureWorkflow()->toSql();

        $this->assertStringContainsString('created_by', $sql);
        $this->assertStringNotContainsString('doc_type', $sql);
    }
}
