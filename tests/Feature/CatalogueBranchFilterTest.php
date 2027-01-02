<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackStaffCrmActivity;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CatalogueBranchFilterTest extends TestCase
{
    private Staff $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            VerifyCsrfToken::class,
            TrackStaffCrmActivity::class,
        ]);

        if (method_exists($this, 'withoutVite')) {
            $this->withoutVite();
        }

        $this->createSchema();
        $this->seedCatalogues();

        $this->staff = Staff::query()->create([
            'first_name' => 'Catalogue',
            'last_name' => 'Admin',
            'email' => 'catalogue-admin@test.com',
            'password' => Hash::make('password'),
            'role' => 1,
            'status' => 1,
            'office_id' => 6,
        ]);
    }

    #[Test]
    public function crm_email_templates_show_only_the_selected_branch(): void
    {
        $melbourne = $this->actingAs($this->staff, 'admin')
            ->get('/adminconsole/features/crm-email-template');
        $melbourne->assertOk();
        $melbourne->assertSee('Melbourne welcome');
        $melbourne->assertDontSee('Adelaide welcome');
        $melbourne->assertDontSee('Sydney welcome');

        $adelaide = $this->actingAs($this->staff, 'admin')
            ->get('/adminconsole/features/crm-email-template?office_id=7');
        $adelaide->assertOk();
        $adelaide->assertSee('Adelaide welcome');
        $adelaide->assertDontSee('Melbourne welcome');
        $adelaide->assertDontSee('Sydney welcome');
    }

    #[Test]
    public function sms_templates_show_only_the_selected_branch(): void
    {
        $response = $this->actingAs($this->staff, 'admin')
            ->get('/adminconsole/features/sms/templates?office_id=10');

        $response->assertOk();
        $response->assertSee('Sydney reminder');
        $response->assertDontSee('Melbourne reminder');
        $response->assertDontSee('Adelaide reminder');
    }

    #[Test]
    public function tags_show_only_the_selected_branch(): void
    {
        $response = $this->actingAs($this->staff, 'admin')
            ->get('/adminconsole/features/tags?office_id=7');

        $response->assertOk();
        $response->assertSee('Adelaide tag');
        $response->assertDontSee('Melbourne tag');
        $response->assertDontSee('Sydney tag');
    }

    #[Test]
    public function email_labels_show_only_the_selected_branch(): void
    {
        $response = $this->actingAs($this->staff, 'admin')
            ->get('/adminconsole/features/email-labels?office_id=10');

        $response->assertOk();
        $response->assertSee('Sydney inbox');
        $response->assertDontSee('Melbourne inbox');
        $response->assertDontSee('Adelaide inbox');
    }

    private function createSchema(): void
    {
        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->unsignedInteger('role')->nullable();
            $table->unsignedInteger('status')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->unsignedTinyInteger('is_migration_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->nullable();
        });

        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->unsignedBigInteger('matter_id')->nullable();
            $table->string('name')->nullable();
            $table->string('subject')->nullable();
            $table->text('description')->nullable();
            $table->string('alias')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });

        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('category')->nullable();
            $table->string('alias')->nullable();
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->unsignedInteger('usage_count')->default(0);
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('tag_type')->nullable();
            $table->unsignedTinyInteger('is_hidden')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });

        Schema::create('booking_appointments', function (Blueprint $table) {
            $table->id();
            $table->string('status')->nullable();
            $table->unsignedTinyInteger('is_paid')->default(0);
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('receiver_id')->nullable();
            $table->unsignedTinyInteger('receiver_status')->default(0);
            $table->timestamps();
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->text('module_access')->nullable();
            $table->timestamps();
        });

        Schema::create('email_labels', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name')->nullable();
            $table->string('type')->nullable();
            $table->string('color')->nullable();
            $table->string('icon')->nullable();
            $table->unsignedTinyInteger('is_active')->default(1);
            $table->unsignedInteger('office_id')->nullable();
            $table->timestamps();
        });
    }

    private function seedCatalogues(): void
    {
        DB::table('user_roles')->insert([
            'id' => 1,
            'name' => 'Super Admin',
            'module_access' => json_encode(['1' => true, '4' => true, '6' => true]),
        ]);

        DB::table('branches')->insert([
            ['id' => 6, 'office_name' => 'MELBOURNE'],
            ['id' => 7, 'office_name' => 'ADELAIDE'],
            ['id' => 10, 'office_name' => 'SYDNEY'],
        ]);

        $now = now();

        DB::table('email_templates')->insert([
            ['type' => 'crm', 'name' => 'Melbourne welcome', 'subject' => 'Hello', 'office_id' => 6, 'created_at' => $now, 'updated_at' => $now],
            ['type' => 'crm', 'name' => 'Adelaide welcome', 'subject' => 'Hello', 'office_id' => 7, 'created_at' => $now, 'updated_at' => $now],
            ['type' => 'crm', 'name' => 'Sydney welcome', 'subject' => 'Hello', 'office_id' => 10, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('sms_templates')->insert([
            ['title' => 'Melbourne reminder', 'message' => 'Hi', 'office_id' => 6, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Adelaide reminder', 'message' => 'Hi', 'office_id' => 7, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Sydney reminder', 'message' => 'Hi', 'office_id' => 10, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('tags')->insert([
            ['name' => 'Melbourne tag', 'tag_type' => 'normal', 'office_id' => 6, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Adelaide tag', 'tag_type' => 'normal', 'office_id' => 7, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Sydney tag', 'tag_type' => 'normal', 'office_id' => 10, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('email_labels')->insert([
            ['name' => 'Melbourne inbox', 'type' => 'system', 'office_id' => 6, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Adelaide inbox', 'type' => 'system', 'office_id' => 7, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Sydney inbox', 'type' => 'system', 'office_id' => 10, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }
}
