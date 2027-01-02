<?php

namespace App\Http\Controllers\AdminConsole\Sms;

use App\Http\Controllers\Concerns\FiltersBranchCatalogues;
use App\Http\Controllers\Controller;
use App\Models\SmsTemplate;
use App\Support\BranchCatalogueScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * SmsTemplateController
 *
 * Handles SMS template CRUD operations for AdminConsole
 */
class SmsTemplateController extends Controller
{
    use FiltersBranchCatalogues;

    public function __construct()
    {
        $this->middleware('auth:admin');
    }

    /**
     * List all SMS templates
     */
    public function index(Request $request)
    {
        $templates = $this->constrainCatalogue(SmsTemplate::query(), $request)
            ->orderBy('title')
            ->paginate(20)
            ->withQueryString();

        return view('AdminConsole.features.sms.templates.index', compact('templates'));
    }

    /**
     * Show create template form
     */
    public function create()
    {
        return view('AdminConsole.features.sms.templates.create');
    }

    protected const SYSTEM_CATEGORIES = ['verification', 'notification', 'manual', 'reminder'];

    /**
     * Store new template
     */
    public function store(Request $request)
    {
        $officeId = $this->smsTemplateOfficeId($request);

        $validator = Validator::make($request->all(), [
            'title' => [
                'required',
                'string',
                'max:255',
                Rule::unique('sms_templates', 'title')->where(fn ($query) => $query->where('office_id', $officeId)),
            ],
            'message' => 'required|string|max:1600',
            'description' => 'nullable|string',
            'variables' => 'nullable|string',
            'category' => ['nullable', 'string', Rule::in(self::SYSTEM_CATEGORIES)],
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $template = new SmsTemplate;
        $template->fill($request->only([
            'title', 'message', 'description', 'variables', 'category', 'is_active',
        ]));
        BranchCatalogueScope::assignOffice($template, $officeId);
        $template->save();

        return response()->json([
            'success' => true,
            'message' => 'Template created successfully',
            'data' => $template,
        ]);
    }

    /**
     * Show edit template form
     */
    public function edit($id)
    {
        $template = $this->findSmsTemplateOrFail((int) $id);

        return view('AdminConsole.features.sms.templates.edit', compact('template'));
    }

    /**
     * Update template
     */
    public function update(Request $request, $id)
    {
        $template = $this->findSmsTemplateOrFail((int) $id, $request);
        $officeId = (int) ($template->office_id ?: $this->smsTemplateOfficeId($request));

        $validator = Validator::make($request->all(), [
            'title' => [
                'required',
                'string',
                'max:255',
                Rule::unique('sms_templates', 'title')
                    ->ignore($template->id)
                    ->where(fn ($query) => $query->where('office_id', $officeId)),
            ],
            'message' => 'required|string|max:1600',
            'description' => 'nullable|string',
            'variables' => 'nullable|string',
            'category' => ['nullable', 'string', Rule::in(self::SYSTEM_CATEGORIES)],
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $template->update($request->only([
            'title', 'message', 'description', 'variables', 'category', 'is_active',
        ]));

        return response()->json([
            'success' => true,
            'message' => 'Template updated successfully',
            'data' => $template,
        ]);
    }

    /**
     * Delete template
     */
    public function destroy($id)
    {
        $template = $this->findSmsTemplateOrFail((int) $id);

        // System templates (those with an alias) are used by automated flows —
        // they can be edited or deactivated but must not be deleted.
        if (! empty($template->alias)) {
            return response()->json([
                'success' => false,
                'message' => 'System templates cannot be deleted. You may edit the message or deactivate the template instead.',
            ], 422);
        }

        if ($template->usage_count > 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot delete a template that has been used. Consider deactivating it instead.',
            ], 422);
        }

        $template->delete();

        return response()->json([
            'success' => true,
            'message' => 'Template deleted successfully',
        ]);
    }

    /**
     * Get template by ID (API endpoint)
     */
    public function show($id)
    {
        $template = $this->findSmsTemplateOrFail((int) $id);

        return response()->json([
            'success' => true,
            'data' => $template,
        ]);
    }

    /**
     * Get active templates (API endpoint for dropdowns)
     */
    public function active(Request $request)
    {
        $officeId = $request->routeIs('adminconsole.*')
            ? $this->catalogueOfficeId($request)
            : BranchCatalogueScope::resolveStaffOfficeId();

        $templates = BranchCatalogueScope::constrain(SmsTemplate::query(), $officeId)
            ->where('is_active', true)
            ->orderBy('title')
            ->get(['id', 'title']);

        return response()->json([
            'success' => true,
            'data' => $templates,
        ]);
    }

    /**
     * Active template body for CRM / compose UIs (load on demand; keeps list payload small).
     */
    public function showComposeBody(int $id)
    {
        $officeId = request()->routeIs('adminconsole.*')
            ? $this->catalogueOfficeId()
            : BranchCatalogueScope::resolveStaffOfficeId();

        $template = BranchCatalogueScope::constrain(SmsTemplate::query(), $officeId)
            ->whereKey($id)
            ->where('is_active', true)
            ->first();
        if (! $template) {
            return response()->json([
                'success' => false,
                'message' => 'Template not found or inactive',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'message' => $template->message,
            ],
        ]);
    }

    private function smsTemplateOfficeId(?Request $request = null): ?int
    {
        $request ??= request();

        if ($request->routeIs('adminconsole.*')) {
            return $this->catalogueOfficeId($request);
        }

        return BranchCatalogueScope::resolveStaffOfficeId();
    }

    private function findSmsTemplateOrFail(int $id, ?Request $request = null): SmsTemplate
    {
        $officeId = $this->smsTemplateOfficeId($request);

        return BranchCatalogueScope::constrain(SmsTemplate::query(), $officeId)
            ->whereKey($id)
            ->firstOrFail();
    }
}
