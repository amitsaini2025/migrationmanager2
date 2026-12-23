<?php

namespace App\Http\Controllers\AdminConsole;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Branch;
use App\Models\ClientMatter;
use App\Models\Staff;
use App\Support\BranchOffice;
use App\Support\IncompleteFilesQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IncompleteFilesController extends Controller
{
    public function __construct(private IncompleteFilesQuery $incompleteFiles)
    {
        $this->middleware('auth:admin');
    }

    public function index(Request $request): View
    {
        $type = (string) $request->query('type', '');
        if ($type !== '' && ! in_array($type, IncompleteFilesQuery::types(), true)) {
            $type = '';
        }

        $rows = $this->incompleteFiles->rows($type !== '' ? $type : null);
        $perPage = 50;
        $page = max(1, (int) $request->query('page', 1));
        $paged = $rows->forPage($page, $perPage)->values();

        return view('AdminConsole.system.incomplete_files.index', [
            'rows' => $paged,
            'totalData' => $rows->count(),
            'page' => $page,
            'perPage' => $perPage,
            'type' => $type,
            'typeLabels' => IncompleteFilesQuery::typeLabels(),
            'offices' => BranchOffice::dropdownOffices(),
        ]);
    }

    public function assign(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => 'required|in:lead,matter,staff',
            'id' => 'required|integer|min:1',
            'office_id' => 'required|exists:branches,id',
        ]);

        $officeId = (int) $validated['office_id'];
        if (! Branch::query()->whereKey($officeId)->exists()) {
            return redirect()->back()->with('error', 'Select a valid branch.');
        }

        if ($validated['type'] === 'lead') {
            $lead = Admin::query()->where('type', 'lead')->whereKey($validated['id'])->first();
            if (! $lead) {
                return redirect()->back()->with('error', 'Lead not found.');
            }
            $lead->office_id = $officeId;
            $lead->save();
        } elseif ($validated['type'] === 'matter') {
            $matter = ClientMatter::query()->whereKey($validated['id'])->first();
            if (! $matter) {
                return redirect()->back()->with('error', 'Matter not found.');
            }
            $matter->office_id = $officeId;
            $matter->save();
        } else {
            $staff = Staff::query()->whereKey($validated['id'])->first();
            if (! $staff) {
                return redirect()->back()->with('error', 'Staff not found.');
            }
            $staff->office_id = $officeId;
            $staff->save();
        }

        $filter = (string) $request->input('type_filter', '');

        return redirect()
            ->route('adminconsole.system.incomplete-files.index', $filter !== '' ? ['type' => $filter] : [])
            ->with('success', 'Branch assigned.');
    }
}
