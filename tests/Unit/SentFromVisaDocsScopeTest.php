<?php

namespace Tests\Unit;

use App\Models\Document;
use App\Models\Staff;
use App\Support\StaffClientVisibility;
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

    public function test_assigned_staff_filter_limits_visa_docs_to_their_matters(): void
    {
        $staff = new Staff;
        $staff->id = 42;
        $staff->role = 2;
        $staff->grant_super_admin_access = false;

        $query = Document::query()->sentFromVisaDocs();
        StaffClientVisibility::restrictSentFromVisaDocsToAssignedStaff($query, $staff);

        $sql = $query->toSql();
        $this->assertStringContainsString('client_matters', $sql);
        $this->assertStringContainsString('CAST(documents.client_matter_id AS INTEGER)', $sql);
        $this->assertStringContainsString('sel_migration_agent', $sql);
        $this->assertStringContainsString('sel_person_responsible', $sql);
        $this->assertStringContainsString('sel_person_assisting', $sql);
        $this->assertSame(['visa', 'nomination', 'placed', 'sent', 42, 42, 42], $query->getBindings());
    }

    public function test_exempt_staff_visa_docs_list_is_not_limited_to_assigned_matters(): void
    {
        $staff = new Staff;
        $staff->id = 1;
        $staff->role = 1;

        $query = Document::query()->sentFromVisaDocs();
        StaffClientVisibility::restrictSentFromVisaDocsToAssignedStaff($query, $staff);

        $this->assertStringNotContainsString('client_matters', $query->toSql());
        $this->assertSame(['visa', 'nomination', 'placed', 'sent'], $query->getBindings());
    }

    public function test_postgres_matter_match_casts_text_client_matter_id(): void
    {
        $sql = StaffClientVisibility::sentFromVisaDocsMatterIdMatchSql('pgsql', 'documents');

        $this->assertStringContainsString('client_matters.id', $sql);
        $this->assertStringContainsString('documents.client_matter_id::bigint', $sql);
        $this->assertStringNotContainsString('CAST(', $sql);
    }

    public function test_signature_workflow_scope_still_requires_created_by(): void
    {
        $sql = Document::query()->forSignatureWorkflow()->toSql();

        $this->assertStringContainsString('created_by', $sql);
        $this->assertStringNotContainsString('doc_type', $sql);
    }
}
