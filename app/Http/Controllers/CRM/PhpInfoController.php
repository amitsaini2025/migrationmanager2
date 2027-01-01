<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class PhpInfoController extends Controller
{
    /**
     * Show PHP configuration for authenticated CRM staff.
     */
    public function __invoke(): Response
    {
        ob_start();
        phpinfo();
        $html = (string) ob_get_clean();

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
