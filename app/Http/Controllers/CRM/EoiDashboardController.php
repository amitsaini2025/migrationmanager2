<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use App\Services\EoiDashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EoiDashboardController extends Controller
{
    public function __construct(
        protected EoiDashboardService $eoiDashboardService,
    ) {
        $this->middleware('auth:admin');
    }

    public function index(Request $request): View
    {
        $staff = Auth::guard('admin')->user();
        if (! $staff instanceof Staff || ! $staff->canAccessEoiDashboard()) {
            abort(403, 'Unauthorized');
        }

        return view('crm.eoi-dashboard', $this->eoiDashboardService->build($staff, $request));
    }
}
