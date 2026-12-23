<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureAdminConsoleAccess;
use App\Http\Middleware\TrackStaffCrmActivity;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Staff;
use App\Support\BranchOffice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BranchDeleteTest extends TestCase
{
    protected Staff $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            VerifyCsrfToken::class,
            TrackStaffCrmActivity::class,
            EnsureAdminConsoleAccess::class,
        ]);

        $this->createSchema();

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 10, 'office_name' => 'SYDNEY'],
        ]);

        $this->staff = Staff::query()->create([
            'first_name' => 'Console',
            'last_name' => 'Admin',
            'email' => 'branch-delete-admin@test.com',
            'password' => Hash::make('password'),
            'role' => 1,
            'status' => 1,
        ]);
    }

    #[Test]
    public function offices_index_lists_a_delete_action_for_each_branch(): void
    {
        $index = file_get_contents(base_path('resources/views/AdminConsole/system/offices/index.blade.php'));

        $this->assertNotFalse($index);
        $this->assertStringContainsString("route('adminconsole.system.offices.destroy', \$list->id)", $index);
        $this->assertStringContainsString('Delete', $index);
        $this->assertStringContainsString('<th>Action</th>', $index);
    }

    #[Test]
    public function unused_branch_can_be_deleted(): void
    {
        $this->assertNull(BranchOffice::deleteBlockReason(10));

        $response = $this->actingAs($this->staff, 'admin')
            ->delete(route('adminconsole.system.offices.destroy', 10));

        $response->assertRedirect(route('adminconsole.system.offices.index'));
        $response->assertSessionHas('success', 'Branch Deleted Successfully');
        $this->assertDatabaseMissing('branches', ['id' => 10]);
        $this->assertDatabaseHas('branches', ['id' => 6]);
    }

    #[Test]
    public function branch_with_staff_cannot_be_deleted(): void
    {
        $this->staff->office_id = 6;
        $this->staff->save();

        $this->assertSame(
            'This branch still has staff assigned. Move those staff first.',
            BranchOffice::deleteBlockReason(6)
        );

        $response = $this->actingAs($this->staff, 'admin')
            ->delete(route('adminconsole.system.offices.destroy', 6));

        $response->assertRedirect(route('adminconsole.system.offices.index'));
        $response->assertSessionHas('error', 'This branch still has staff assigned. Move those staff first.');
        $this->assertDatabaseHas('branches', ['id' => 6]);
    }

    #[Test]
    public function branch_with_a_lead_cannot_be_deleted(): void
    {
        DB::table('admins')->insert([
            'id' => 21,
            'type' => 'lead',
            'office_id' => 10,
        ]);

        $response = $this->actingAs($this->staff, 'admin')
            ->delete(route('adminconsole.system.offices.destroy', 10));

        $response->assertRedirect(route('adminconsole.system.offices.index'));
        $response->assertSessionHas('error', 'This branch still has leads or clients assigned. Move those records first.');
        $this->assertDatabaseHas('branches', ['id' => 10]);
    }

    #[Test]
    public function branch_with_a_matter_cannot_be_deleted(): void
    {
        DB::table('client_matters')->insert([
            'id' => 31,
            'client_id' => 21,
            'office_id' => 10,
        ]);

        $response = $this->actingAs($this->staff, 'admin')
            ->delete(route('adminconsole.system.offices.destroy', 10));

        $response->assertRedirect(route('adminconsole.system.offices.index'));
        $response->assertSessionHas('error', 'This branch still has matters assigned. Move those matters first.');
        $this->assertDatabaseHas('branches', ['id' => 10]);
    }

    private function createSchema(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedInteger('role')->nullable();
            $table->unsignedInteger('status')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });

        Schema::create('client_matters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->unsignedInteger('office_id')->nullable();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('office_id')->nullable();
        });
    }
}
