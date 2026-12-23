<?php

namespace App\Http\Controllers\AdminConsole;

use App\Http\Controllers\Controller;
use App\Support\MonthlyBranchEarningsReport;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonthlyBranchReportController extends Controller
{
    public function __construct(private MonthlyBranchEarningsReport $report)
    {
        $this->middleware('auth:admin');
    }

    public function index(Request $request): View
    {
        $summary = $this->report->summary($request->query('month'));

        return view('AdminConsole.system.monthly_report.index', [
            'period' => $summary['period'],
            'rows' => $summary['rows'],
            'datesToCorrect' => $summary['dates_to_correct'],
        ]);
    }

    public function show(Request $request, string $branch): View
    {
        $listing = $this->report->listing($request->query('month'), $branch);

        return view('AdminConsole.system.monthly_report.show', [
            'period' => $listing['period'],
            'branchKey' => $listing['branch_key'],
            'branchName' => $listing['branch_name'],
            'lines' => $listing['lines'],
        ]);
    }
}
