<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackStaffCrmActivity;
use App\Models\Document;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SignaturePlacementAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([TrackStaffCrmActivity::class]);
        $this->createSchema();
        config([
            'crm_access.strict_allocation' => true,
            'crm_access.exempt_staff_ids' => [],
            'crm_access.exempt_role_ids' => [1, 17],
            'crm.super_admin_only_client_file_ids' => [],
        ]);
    }

    #[Test]
    public function staff_without_client_access_are_told_access_was_denied(): void
    {
        $staff = $this->makeStaff('blocked-placement@test.com', 13);
        $this->insertClient(9);
        $document = $this->makeDocument(9);

        $this->actingAs($staff, 'admin')
            ->getJson(route('documents.signature-placement-data', $document->id))
            ->assertForbidden()
            ->assertJson([
                'success' => false,
                'message' => 'Access was denied.',
            ]);
    }

    #[Test]
    public function staff_who_may_open_the_client_still_get_file_not_found(): void
    {
        $staff = $this->makeStaff('allowed-placement@test.com', 1);
        $this->insertClient(9);
        $document = $this->makeDocument(9, 'documents/missing-placement.pdf');

        $this->actingAs($staff, 'admin')
            ->getJson(route('documents.signature-placement-data', $document->id))
            ->assertNotFound()
            ->assertJson([
                'success' => false,
                'message' => 'Document file not found.',
            ]);
    }

    #[Test]
    public function a_document_without_a_client_is_not_treated_as_access_denied(): void
    {
        $staff = $this->makeStaff('adhoc-placement@test.com', 13);
        $document = $this->makeDocument(null, 'documents/adhoc-missing.pdf');

        $this->actingAs($staff, 'admin')
            ->getJson(route('documents.signature-placement-data', $document->id))
            ->assertNotFound()
            ->assertJson([
                'success' => false,
                'message' => 'Document file not found.',
            ]);
    }

    #[Test]
    public function a_missing_linked_lead_stays_not_found(): void
    {
        $staff = $this->makeStaff('missing-lead-placement@test.com', 1);
        $document = $this->makeDocument(null);
        $document->lead_id = 404404;
        $document->save();

        $this->actingAs($staff, 'admin')
            ->getJson(route('documents.signature-placement-data', $document->id))
            ->assertNotFound();
    }

    #[Test]
    public function an_invalid_document_id_is_still_rejected(): void
    {
        $staff = $this->makeStaff('invalid-placement@test.com', 1);

        $this->actingAs($staff, 'admin')
            ->getJson(route('documents.signature-placement-data', 0))
            ->assertStatus(400)
            ->assertJson([
                'success' => false,
                'message' => 'Invalid document ID.',
            ]);
    }

    private function makeStaff(string $email, int $role): Staff
    {
        return Staff::create([
            'first_name' => 'Placement',
            'last_name' => 'Tester',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => $role,
            'status' => 1,
        ]);
    }

    private function insertClient(int $id): void
    {
        DB::table('admins')->insert([
            'id' => $id,
            'type' => 'client',
            'first_name' => 'Khushi',
            'last_name' => 'Tyagi',
            'client_id' => 'CL-9',
            'user_id' => null,
        ]);
    }

    private function makeDocument(?int $clientId, string $myfile = 'documents/placement.pdf'): Document
    {
        $document = new Document;
        $document->file_name = 'placement.pdf';
        $document->filetype = 'pdf';
        $document->myfile = $myfile;
        $document->status = 'sent';
        $document->client_id = $clientId;
        $document->save();

        return $document;
    }

    private function createSchema(): void
    {
        if (! Schema::hasTable('staff')) {
            Schema::create('staff', function (Blueprint $table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->unsignedInteger('role')->nullable();
                $table->unsignedTinyInteger('status')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('admins')) {
            Schema::create('admins', function (Blueprint $table) {
                $table->id();
                $table->string('type')->nullable();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('client_id')->nullable();
                $table->unsignedInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('documents')) {
            Schema::create('documents', function (Blueprint $table) {
                $table->id();
                $table->string('file_name')->nullable();
                $table->string('filetype')->nullable();
                $table->string('myfile')->nullable();
                $table->string('myfile_key')->nullable();
                $table->string('status')->nullable();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->unsignedBigInteger('lead_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('doc_type')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('client_matters')) {
            Schema::create('client_matters', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('client_id')->nullable();
                $table->unsignedBigInteger('sel_migration_agent')->nullable();
                $table->unsignedBigInteger('sel_person_responsible')->nullable();
                $table->unsignedBigInteger('sel_person_assisting')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('client_access_grants')) {
            Schema::create('client_access_grants', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('staff_id')->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->string('record_type')->nullable();
                $table->string('grant_type')->nullable();
                $table->string('access_type')->nullable();
                $table->string('status')->nullable();
                $table->timestamp('requested_at')->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->timestamps();
            });
        }
    }
}
