<?php

namespace App\Http\Controllers\AdminConsole;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Support\BranchOffice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Redirect;

class BranchesController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth:admin');
    }

    /**
     * All Vendors.
     *
     * @return Response
     */
    public function index(Request $request)
    {
        // check authorization start

        /* if($check)
        {
            return Redirect::to('/dashboard')->with('error',config('constants.unauthorized'));
        } */
        // check authorization end

        $query = Branch::query();

        $totalData = $query->count();	// for all data

        $lists = $query->with('principal')->sortable(['id' => 'desc'])->paginate(config('constants.limit'));

        return view('AdminConsole.system.offices.index', compact(['lists', 'totalData']));

        // return view('AdminConsole.system.offices.index');
    }

    public function create(Request $request)
    {
        // check authorization end
        // return view('AdminConsole\.system\.users\.create',compact(['usertype']));

        $principalCandidates = BranchOffice::principalCandidates(null);

        return view('AdminConsole.system.offices.create', compact('principalCandidates'));
    }

    public function store(Request $request)
    {
        // check authorization end
        if ($request->isMethod('post')) {
            $this->validate($request, [
                'office_name' => 'required|max:255',
                'country' => 'required|max:255',
                'email' => 'required|max:255',
                'principal_staff_id' => 'nullable|integer',
            ]);

            $requestData = $request->all();

            $obj = new Branch;
            $obj->office_name = @$requestData['office_name'];
            $obj->address = @$requestData['address'];
            $obj->city = @$requestData['city'];
            $obj->state = @$requestData['state'];
            $obj->zip = @$requestData['zip'];
            $obj->country = @$requestData['country'];
            $obj->email = @$requestData['email'];
            $obj->phone = @$requestData['phone'];
            $obj->mobile = @$requestData['mobile'];
            $obj->contact_person = @$requestData['contact_person'];
            $principalStaffId = $request->filled('principal_staff_id') ? (int) $request->input('principal_staff_id') : null;
            $obj->principal_staff_id = $principalStaffId;

            $saved = $obj->save();

            if ($saved && $principalStaffId && ! BranchOffice::isValidPrincipal($principalStaffId, (int) $obj->id)) {
                $obj->principal_staff_id = null;
                $obj->save();

                return redirect()->back()->withInput()->with('error', 'Principal MARA agent must be an active MARA agent in this branch.');
            }

            if (! $saved) {
                return redirect()->back()->with('error', config('constants.server_error'));
            } else {
                return redirect()->route('adminconsole.system.offices.index')->with('success', 'Branch Added Successfully');
            }
        }

        return view('AdminConsole.system.offices.create');
    }

    /**
     * Show the form for editing the specified branch.
     */
    public function edit($id)
    {
        // check authorization end

        if (isset($id) && ! empty($id)) {
            $id = $this->decodeString($id);
            if (Branch::where('id', '=', $id)->exists()) {
                $fetchedData = Branch::find($id);
                $principalCandidates = BranchOffice::principalCandidates(
                    (int) $id,
                    $fetchedData->principal_staff_id ? (int) $fetchedData->principal_staff_id : null
                );
                $principalNeedsReplacement = BranchOffice::principalNeedsReplacement(
                    $fetchedData->principal_staff_id ? (int) $fetchedData->principal_staff_id : null,
                    (int) $id
                );

                return view('AdminConsole.system.offices.edit', compact(['fetchedData', 'principalCandidates', 'principalNeedsReplacement']));
            } else {
                return redirect()->route('adminconsole.system.offices.index')->with('error', 'Branch Not Exist');
            }
        } else {
            return redirect()->route('adminconsole.system.offices.index')->with('error', config('constants.unauthorized'));
        }
    }

    /**
     * Update the specified branch in storage.
     */
    public function update(Request $request, $id)
    {
        // check authorization end

        $requestData = $request->all();

        $this->validate($request, [
            'office_name' => 'required|max:255',
            'country' => 'required|max:255',
            'email' => 'required|max:255',
            'principal_staff_id' => 'nullable|integer',
        ]);

        $obj = Branch::find($id);
        if (! $obj) {
            return redirect()->route('adminconsole.system.offices.index')->with('error', 'Branch Not Found');
        }

        $obj->office_name = @$requestData['office_name'];
        $obj->address = @$requestData['address'];
        $obj->city = @$requestData['city'];
        $obj->state = @$requestData['state'];
        $obj->zip = @$requestData['zip'];
        $obj->country = @$requestData['country'];
        $obj->email = @$requestData['email'];
        $obj->phone = @$requestData['phone'];
        $obj->mobile = @$requestData['mobile'];
        $obj->contact_person = @$requestData['contact_person'];
        $principalStaffId = $request->filled('principal_staff_id') ? (int) $request->input('principal_staff_id') : null;
        $currentPrincipalId = $obj->principal_staff_id ? (int) $obj->principal_staff_id : null;
        $keepingCurrentPrincipal = $principalStaffId !== null && $principalStaffId === $currentPrincipalId;
        if (! $keepingCurrentPrincipal && ! BranchOffice::isValidPrincipal($principalStaffId, (int) $obj->id)) {
            return redirect()->back()->withInput()->with('error', 'Principal MARA agent must be an active MARA agent in this branch.');
        }
        $obj->principal_staff_id = $principalStaffId;

        $saved = $obj->save();

        if (! $saved) {
            return redirect()->back()->with('error', config('constants.server_error'));
        } else {
            return redirect()->route('adminconsole.system.offices.index')->with('success', 'Branch Updated Successfully');
        }
    }

    public function view(Request $request, $id = null)
    {

        if (isset($id) && ! empty($id)) {

            if (Branch::where('id', '=', $id)->exists()) {
                $fetchedData = Branch::with('principal')->find($id);

                return view('AdminConsole.system.offices.view', compact(['fetchedData']));
            } else {
                return redirect()->route('adminconsole.system.offices.index')->with('error', 'Branch Not Exist');
            }
        } else {
            return redirect()->route('adminconsole.system.offices.index')->with('error', config('constants.unauthorized'));
        }

    }

    public function viewclient(Request $request, $id = null)
    {

        if (isset($id) && ! empty($id)) {

            if (Branch::where('id', '=', $id)->exists()) {
                $fetchedData = Branch::find($id);

                return view('AdminConsole.system.offices.viewclient', compact(['fetchedData']));
            } else {
                return redirect()->route('adminconsole.system.offices.index')->with('error', 'Branch Not Exist');
            }
        } else {
            return redirect()->route('adminconsole.system.offices.index')->with('error', config('constants.unauthorized'));
        }

    }

    public function destroy($id): RedirectResponse
    {
        $branch = Branch::query()->find($id);
        if (! $branch) {
            return redirect()->route('adminconsole.system.offices.index')->with('error', 'Branch Not Found');
        }

        $blockReason = BranchOffice::deleteBlockReason((int) $branch->id);
        if ($blockReason !== null) {
            return redirect()->route('adminconsole.system.offices.index')->with('error', $blockReason);
        }

        $branch->delete();

        return redirect()->route('adminconsole.system.offices.index')->with('success', 'Branch Deleted Successfully');
    }
}
