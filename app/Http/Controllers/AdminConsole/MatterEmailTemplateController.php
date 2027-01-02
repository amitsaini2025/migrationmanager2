<?php

namespace App\Http\Controllers\AdminConsole;

use App\Http\Controllers\Concerns\FiltersBranchCatalogues;
use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Support\NoteDescriptionHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Str;

class MatterEmailTemplateController extends Controller
{
    use FiltersBranchCatalogues;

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

        $query = $this->constrainCatalogue(EmailTemplate::ofType(EmailTemplate::TYPE_MATTER_FIRST));

        $totalData = $query->count();	// for all data

        $lists = $query->sortable(['id' => 'desc'])->paginate(config('constants.limit'))->withQueryString();

        return view('AdminConsole.features.matteremailtemplate.index', compact(['lists', 'totalData']));

    }

    public function create(Request $request, $matterId = null)
    {
        $matterId = $matterId ?: $request->query('matter_id');

        return view('AdminConsole.features.matteremailtemplate.create', compact(['matterId']));
    }

    public function store(Request $request)
    {
        // check authorization end
        if ($request->isMethod('post')) {
            $requestData = $request->all();
            $requestData['description'] = NoteDescriptionHtml::decodeFromRequest($requestData);
            $obj = new EmailTemplate;
            $obj->type = EmailTemplate::TYPE_MATTER_FIRST;
            $obj->matter_id = @$requestData['matter_id'];
            $obj->name = @$requestData['name'];
            $obj->subject = @$requestData['subject'];
            $obj->description = @$requestData['description'];
            $this->assignCatalogueOffice($obj, $request);
            $saved = $obj->save();
            if (! $saved) {
                return redirect()->back()->with('error', config('constants.server_error'));
            } else {
                return $this->catalogueRedirect('adminconsole.features.matter.index', [], $request)->with('success', 'Matter Email Template Added Successfully');
            }
        }

        return view('AdminConsole.features.matteremailtemplate.create');
    }

    /**
     * Show the form for editing the specified matter email template.
     */
    public function edit($templateId, $matterId = null)
    {
        if (isset($templateId) && ! empty($templateId)) {
            // $id = $this->decodeString($id);
            $fetchedData = $this->constrainCatalogue(EmailTemplate::ofType(EmailTemplate::TYPE_MATTER_FIRST))->find($templateId);
            if ($fetchedData) {
                return view('AdminConsole.features.matteremailtemplate.edit', compact(['fetchedData', 'matterId']));
            } else {
                return $this->catalogueRedirect('adminconsole.features.matteremailtemplate.index')->with('error', 'Matter Email Template Not Exist');
            }
        } else {
            return $this->catalogueRedirect('adminconsole.features.matteremailtemplate.index')->with('error', config('constants.unauthorized'));
        }
    }

    /**
     * Update the specified matter email template in storage.
     */
    public function update(Request $request, $templateId)
    {
        $requestData = $request->all();
        $requestData['description'] = NoteDescriptionHtml::decodeFromRequest($requestData);

        $obj = $this->constrainCatalogue(EmailTemplate::ofType(EmailTemplate::TYPE_MATTER_FIRST), $request)->find($templateId);
        if (! $obj) {
            return $this->catalogueRedirect('adminconsole.features.matteremailtemplate.index', [], $request)->with('error', 'Matter Email Template Not Found');
        }

        $obj->matter_id = @$requestData['matter_id'];
        $obj->name = @$requestData['name'];
        $obj->subject = @$requestData['subject'];
        $obj->description = @$requestData['description'];
        $saved = $obj->save();

        if (! $saved) {
            return redirect()->back()->with('error', config('constants.server_error'));
        } else {
            return $this->catalogueRedirect('adminconsole.features.matter.index', [], $request)->with('success', 'Matter Email Template Updated Successfully');
        }
    }

    /**
     * Store a First Email editor image and return its public URL.
     * The template body keeps the URL, not the file bytes.
     */
    public function uploadImage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:5120'],
        ]);

        $file = $validated['file'];
        $extension = strtolower((string) $file->guessExtension());
        if ($extension === 'jpeg') {
            $extension = 'jpg';
        }
        if (! in_array($extension, ['jpg', 'png', 'gif', 'webp'], true)) {
            $extension = 'png';
        }

        $directory = public_path('uploads/email-templates');
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            return response()->json(['message' => 'Could not store the image.'], 500);
        }

        $name = Str::lower(Str::uuid()->toString()).'.'.$extension;
        $file->move($directory, $name);

        return response()->json([
            'location' => asset('uploads/email-templates/'.$name),
        ]);
    }
}
