<?php

namespace App\Http\Middleware;

use App\Models\Staff;
use App\Support\BranchSetupChecklist;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireBranchSetup
{
    public function __construct(private BranchSetupChecklist $checklist) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user('admin');
        if (! $staff instanceof Staff || ! $this->checklist->shouldPrompt($staff)) {
            return $next($request);
        }

        if ($this->checklist->isComplete($staff)) {
            return $next($request);
        }

        if ($request->routeIs('branch-setup.*', 'crm.logout', 'crm.logout.get')) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Complete branch setup to continue.'], 409);
        }

        return redirect()->route('branch-setup.show');
    }
}
