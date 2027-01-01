<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PhpInfoRouteTest extends TestCase
{
    #[Test]
    public function phpinfo_route_and_files_are_registered_for_admin_checks(): void
    {
        $this->assertTrue(Route::has('phpinfo'));
        $this->assertFileExists(base_path('phpinfo.php'));
        $this->assertFileExists(public_path('phpinfo.php'));
        $this->assertStringContainsString("REQUEST_URI'] = '/phpinfo'", (string) file_get_contents(base_path('phpinfo.php')));
        $this->assertStringContainsString('phpinfo()', (string) file_get_contents(app_path('Http/Controllers/CRM/PhpInfoController.php')));
    }
}
