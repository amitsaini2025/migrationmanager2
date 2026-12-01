<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackStaffCrmActivity;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Staff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MatterEmailTemplateImageUploadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            VerifyCsrfToken::class,
            TrackStaffCrmActivity::class,
        ]);

        if (! Schema::hasTable('staff')) {
            Schema::create('staff', function (Blueprint $table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->nullable();
                $table->string('password')->nullable();
                $table->unsignedInteger('role')->nullable();
                $table->unsignedInteger('status')->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_admin_upload_stores_image_and_returns_its_url(): void
    {
        $this->actingAs($this->staff(1), 'admin');

        $response = $this->post(
            route('adminconsole.features.matteremailtemplate.upload-image'),
            ['file' => UploadedFile::fake()->image('holiday.jpg', 40, 20)],
            ['Accept' => 'application/json']
        );

        $response->assertOk();
        $location = (string) $response->json('location');
        $this->assertNotSame('', $location);
        $this->assertStringContainsString('/uploads/email-templates/', $location);

        $filename = basename(parse_url($location, PHP_URL_PATH) ?: '');
        $path = public_path('uploads/email-templates/'.$filename);
        $this->assertFileExists($path);
        @unlink($path);
    }

    public function test_non_image_upload_is_rejected(): void
    {
        $this->actingAs($this->staff(1), 'admin');

        $response = $this->post(
            route('adminconsole.features.matteremailtemplate.upload-image'),
            ['file' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain')],
            ['Accept' => 'application/json']
        );

        $response->assertStatus(422);
    }

    public function test_non_admin_cannot_upload(): void
    {
        $this->actingAs($this->staff(13), 'admin');

        $response = $this->post(
            route('adminconsole.features.matteremailtemplate.upload-image'),
            ['file' => UploadedFile::fake()->image('holiday.jpg')],
            ['Accept' => 'application/json']
        );

        $response->assertForbidden();
    }

    private function staff(int $role): Staff
    {
        return Staff::query()->create([
            'first_name' => 'Mail',
            'last_name' => 'Admin',
            'email' => 'mail-image-'.$role.'-'.uniqid().'@test.com',
            'password' => Hash::make('password'),
            'role' => $role,
            'status' => 1,
        ]);
    }
}
