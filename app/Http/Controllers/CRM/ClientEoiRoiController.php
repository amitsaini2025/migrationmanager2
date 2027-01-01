<?php

namespace App\Http\Controllers\CRM;

use App\Http\Controllers\Controller;
use App\Mail\EoiConfirmationMail;
use App\Models\ActivitiesLog;
use App\Models\Admin;
use App\Models\AnzscoOccupation;
use App\Models\ClientEoiPointsInput;
use App\Models\ClientEoiReference;
use App\Models\ClientExperience;
use App\Models\ClientQualification;
use App\Models\ClientSpouseDetail;
use App\Models\ClientTestScore;
use App\Models\Document;
use App\Models\VisaDocumentType;
use App\Services\EmailConfigService;
use App\Services\EoiRoiTabAlertService;
use App\Services\EoiVerificationFingerprintService;
use App\Services\ExpireSubmittedEoisService;
use App\Services\Points2027Calculator;
use App\Services\PointsService;
use App\Services\SystemEmailLogService;
use App\Support\EoiConfirmationSubject;
use App\Support\EoiEmailUploadedAttachments;
use App\Support\EoiRoiFormRules;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ClientEoiRoiController extends Controller
{
    protected PointsService $pointsService;

    protected EmailConfigService $emailConfigService;

    public function __construct(
        PointsService $pointsService,
        EmailConfigService $emailConfigService,
        protected ExpireSubmittedEoisService $expireSubmittedEois,
        protected EoiRoiTabAlertService $tabAlerts,
        protected EoiVerificationFingerprintService $fingerprint,
    ) {
        $this->middleware('auth:admin');
        $this->pointsService = $pointsService;
        $this->emailConfigService = $emailConfigService;
    }

    /**
     * Display a listing of EOI/ROI records for a client
     *
     * GET /clients/{client}/eoi-roi
     */
    public function index(Admin $client): JsonResponse
    {
        try {
            // TODO: Implement AdminPolicy and re-enable authorization
            // $this->authorize('view', $client);

            $this->expireSubmittedEois->expire();

            $eoiRecords = ClientEoiReference::where('client_id', $client->id)
                ->with(['creator', 'updater', 'anzscoOccupation'])
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($eoi) {
                    return $this->formatEoiForResponse($eoi);
                });

            return response()->json([
                'success' => true,
                'data' => $eoiRecords,
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching EOI records', [
                'client_id' => $client->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load EOI records',
            ], 500);
        }
    }

    /**
     * Show a specific EOI/ROI record
     *
     * GET /clients/{client}/eoi-roi/{eoiReference}
     */
    public function show(Admin $client, ClientEoiReference $eoiReference): JsonResponse
    {
        try {
            // Allow any authenticated admin (auth:admin middleware); no policy.
            // $this->authorize('view', $client);

            if ($response = $this->ensureEoiBelongsToClient($client, $eoiReference)) {
                return $response;
            }

            $this->loadFingerprintContext($client);
            $eoiReference->setRelation('client', $client);

            // Load relationships for workflow display and occupation data
            $eoiReference->load(['creator', 'updater', 'verifier', 'anzscoOccupation']);

            return response()->json([
                'success' => true,
                'data' => $this->formatEoiForResponse($eoiReference, true),
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching EOI record', [
                'eoi_id' => $eoiReference->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load EOI record',
            ], 500);
        }
    }

    /**
     * Create or update an EOI/ROI record
     *
     * POST /clients/{client}/eoi-roi
     */
    public function upsert(Request $request, Admin $client): JsonResponse
    {
        try {
            // Authorization: any authenticated admin can save EOI (auth:admin middleware ensures login)
            // Role/assignee checks removed to allow all staff to save EOI records

            // Validate input
            $existingId = filter_var($request->input('id'), FILTER_VALIDATE_INT);
            $existing = $existingId
                ? ClientEoiReference::where('id', $existingId)->where('client_id', $client->id)->first()
                : null;
            $validator = $this->validateEoiData($request, $existing);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            $validated = $validator->validated();

            DB::beginTransaction();

            // Check if updating or creating
            $eoiId = $request->input('id');

            if ($eoiId) {
                $eoi = ClientEoiReference::findOrFail($eoiId);

                if ($response = $this->ensureEoiBelongsToClient($client, $eoi)) {
                    return $response;
                }
            } else {
                $eoi = new ClientEoiReference;
                $eoi->client_id = $client->id;
                $eoi->admin_id = auth('admin')->id();
            }

            // Normalize dates from dd/mm/yyyy to Y-m-d
            $eoi->EOI_number = $validated['eoi_number'] ?? null;
            $eoi->eoi_subclasses = $validated['eoi_subclasses'];
            $states = EoiRoiFormRules::orderedStates($validated['eoi_states'] ?? [], $eoi);
            $eoi->eoi_states = $states;
            if ($states === []) {
                $eoi->EOI_state = null;
            }
            if (ClientEoiReference::hasSharedWorkflowColumns()) {
                foreach (['roi_required', 'invitation_type'] as $field) {
                    if (array_key_exists($field, $validated)) {
                        $eoi->{$field} = $validated[$field];
                    }
                }
                foreach (['roi_submitted_date', 'response_deadline'] as $field) {
                    if (array_key_exists($field, $validated)) {
                        $eoi->{$field} = $this->normalizeDate($validated[$field]);
                    }
                }
            }
            $eoi->EOI_occupation = $validated['eoi_occupation'] ?? null;
            $eoi->anzsco_occupation_id = $validated['anzsco_occupation_id'] ?? null;
            $eoi->EOI_point = $validated['eoi_points'] ?? null;
            $eoi->EOI_submission_date = $this->normalizeDate($validated['eoi_submission_date'] ?? null);
            $eoi->eoi_invitation_date = $this->normalizeDate($validated['eoi_invitation_date'] ?? null);
            $eoi->eoi_nomination_date = $this->normalizeDate($validated['eoi_nomination_date'] ?? null);
            $eoi->EOI_ROI = $validated['eoi_roi'] ?? null;
            $eoi->eoi_status = $validated['eoi_status'] ?? 'draft';

            // Handle password (will be encrypted by model mutator)
            if (! empty($validated['eoi_password'])) {
                $eoi->EOI_password = $validated['eoi_password'];
            }

            $eoi->save();

            // Clear points cache for this client
            $this->pointsService->clearCache($client->id);

            // Log activity
            $action = $eoiId ? 'updated' : 'created';
            $adminUser = auth('admin')->user();
            $adminName = $adminUser ? ($adminUser->first_name.' '.$adminUser->last_name) : 'System';
            $this->logActivity(
                $client->id,
                'EOI Record '.ucfirst($action),
                'EOI #'.$eoi->EOI_number." was {$action} by ".$adminName,
                'eoi_'.$action
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $eoiId ? 'EOI record updated successfully' : 'EOI record created successfully',
                'data' => $this->formatEoiForResponse($eoi->fresh() ?? $eoi, true),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Error saving EOI record', [
                'client_id' => $client->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save EOI record: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete an EOI/ROI record
     *
     * DELETE /clients/{client}/eoi-roi/{eoiReference}
     */
    public function destroy(Admin $client, ClientEoiReference $eoiReference): JsonResponse
    {
        try {
            // Allow any authenticated admin (auth:admin middleware); no policy.
            // $this->authorize('update', $client);

            if ($response = $this->ensureEoiBelongsToClient($client, $eoiReference)) {
                return $response;
            }

            DB::beginTransaction();

            $eoiNumber = $eoiReference->EOI_number;
            $eoiReference->delete();

            // Clear points cache
            $this->pointsService->clearCache($client->id);

            // Log activity
            $this->logActivity(
                $client->id,
                'EOI Record Deleted',
                'EOI #'.$eoiNumber.' was deleted by '.auth('admin')->user()->first_name.' '.auth('admin')->user()->last_name,
                'eoi_deleted'
            );

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'EOI record deleted successfully',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('Error deleting EOI record', [
                'eoi_id' => $eoiReference->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to delete EOI record',
            ], 500);
        }
    }

    /**
     * Calculate points for a client with optional subclass
     *
     * GET /clients/{client}/eoi-roi/calculate-points?subclass=190
     */
    public function calculatePoints(Request $request, Admin $client): JsonResponse
    {
        try {
            // TODO: Implement AdminPolicy and re-enable authorization
            // $this->authorize('view', $client);

            // Load client relationships needed for points calculation (following existing codebase pattern)
            $client->testScores = ClientTestScore::where('client_id', $client->id)->get();
            $client->qualifications = ClientQualification::where('client_id', $client->id)->orderByRaw('finish_date DESC NULLS LAST')->get();
            $client->experiences = ClientExperience::where('client_id', $client->id)->orderedForDisplay()->get();
            $client->partner = ClientSpouseDetail::where('client_id', $client->id)->first();

            $subclass = $request->input('subclass');
            $monthsAhead = (int) ($request->input('months_ahead', 6));

            $result = $this->pointsService->compute($client, $subclass, $monthsAhead);

            return response()->json([
                'success' => true,
                'data' => $result,
                'inputs' => $this->pointsInputsFor($client),
            ]);
        } catch (\Exception $e) {
            Log::error('Error calculating points', [
                'client_id' => $client->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to calculate points: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Save the optional inputs shown in the Points Summary.
     *
     * POST /clients/{client}/eoi-roi/points-inputs
     */
    public function savePointsInputs(Request $request, Admin $client): JsonResponse
    {
        $validated = $request->validate([
            'skilled_from' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'partner_applying' => ['nullable', Rule::in(['Yes', 'No'])],
            'partner_qualification' => ['nullable', Rule::in(ClientEoiPointsInput::PARTNER_QUALIFICATIONS)],
        ], [
            'skilled_from.before_or_equal' => 'The skilled from date cannot be in the future.',
        ]);

        if (! ClientEoiPointsInput::available()) {
            return response()->json(['success' => false, 'message' => 'These details cannot be saved yet.'], 503);
        }

        ClientEoiPointsInput::mergeFor($client, $validated, auth('admin')->id());
        $this->pointsService->clearCache($client->id);
        $this->logActivity($client->id, 'EOI Points Details Updated', 'Optional points details were updated in the EOI / ROI tab.', 'eoi_updated');

        return response()->json(['success' => true, 'message' => 'Points details saved']);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function pointsInputsFor(Admin $client): ?array
    {
        if (! ClientEoiPointsInput::available()) {
            return null;
        }

        $partner = $client->partner;
        $showPartner = $partner
            && PointsService::hasPartnerStatus($client->marital_status)
            && ($partner->is_citizen ?? 0) != 1
            && ($partner->has_pr ?? 0) != 1;

        return ClientEoiPointsInput::valuesFor($client) + [
            'show_partner' => (bool) $showPartner,
            'linked_partner_qualification' => $showPartner
                ? app(Points2027Calculator::class)->partnerQualification($client, $partner, false)
                : null,
        ];
    }

    /**
     * Alerts for the client EOI / ROI tab.
     *
     * GET /clients/{client}/eoi-roi/alerts
     */
    public function alerts(Admin $client): JsonResponse
    {
        try {
            $this->expireSubmittedEois->expire();

            return response()->json([
                'success' => true,
                'data' => $this->tabAlerts->forClient($client),
                'workflow' => $this->tabAlerts->workflowContext($client),
            ]);
        } catch (\Exception $e) {
            Log::error('Error loading EOI/ROI alerts', [
                'client_id' => $client->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load EOI/ROI alerts',
            ], 500);
        }
    }

    /**
     * View the decrypted password for an EOI record (authorized viewing only)
     *
     * GET /clients/{client}/eoi-roi/{eoiReference}/reveal-password
     */
    public function revealPassword(Admin $client, ClientEoiReference $eoiReference): JsonResponse
    {
        try {
            // Allow any authenticated admin (auth:admin middleware); no policy.
            // $this->authorize('update', $client);

            if ($response = $this->ensureEoiBelongsToClient($client, $eoiReference)) {
                return $response;
            }

            $password = $eoiReference->getEOIPasswordDecrypted();

            // Log access for audit trail
            Log::info('EOI password viewed', [
                'eoi_id' => $eoiReference->id,
                'client_id' => $client->id,
                'viewed_by' => auth('admin')->id(),
                'viewed_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'password' => $password,
            ]);
        } catch (\Exception $e) {
            Log::error('Error revealing password', [
                'eoi_id' => $eoiReference->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to reveal password',
            ], 500);
        }
    }

    /**
     * Staff verifies EOI details
     *
     * POST /clients/{client}/eoi-roi/{eoiReference}/verify
     */
    public function verifyByStaff(Admin $client, ClientEoiReference $eoiReference): JsonResponse
    {
        try {
            // Allow any authenticated admin (auth:admin middleware); no policy.
            // $this->authorize('update', $client);

            if ($response = $this->ensureEoiBelongsToClient($client, $eoiReference)) {
                return $response;
            }

            $this->loadFingerprintContext($client);

            // Update verification fields (admin guard uses staff provider, so id is staff.id)
            $eoiReference->staff_verified = true;
            $eoiReference->confirmation_date = Carbon::now();
            $eoiReference->checked_by = auth('admin')->id();
            $this->fingerprint->storeHash($client, $eoiReference);
            $eoiReference->save();

            $verifierName = auth('admin')->user()
                ? trim((auth('admin')->user()->first_name ?? '').' '.(auth('admin')->user()->last_name ?? ''))
                : null;

            // Log activity
            $this->logActivity(
                $client->id,
                'EOI Verified by Staff',
                'EOI details verified by '.($verifierName ?: 'Staff').' for EOI #'.$eoiReference->EOI_number,
                'eoi_verification'
            );

            return response()->json([
                'success' => true,
                'message' => 'EOI details verified successfully. You can now send confirmation email to the client.',
                'confirmation_date' => $eoiReference->confirmation_date->format('d/m/Y H:i'),
                'checked_by' => $verifierName ?? 'Staff',
            ]);

        } catch (\Exception $e) {
            Log::error('Error verifying EOI', [
                'eoi_id' => $eoiReference->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error verifying EOI details'], 500);
        }
    }

    /**
     * Send or resend confirmation email to client (UPDATED - with compose data)
     *
     * POST /clients/{client}/eoi-roi/{eoiReference}/send-email
     */
    public function sendConfirmationEmail(Admin $client, ClientEoiReference $eoiReference, Request $request): JsonResponse
    {
        try {
            if ($response = $this->ensureEoiBelongsToClient($client, $eoiReference)) {
                return $response;
            }

            // Validate input from compose modal
            $validator = Validator::make($request->all(), [
                'subject' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) {
                    if (preg_match('/[\r\n]/', $value)) {
                        $fail('Subject cannot contain line breaks.');
                    }
                }],
                'body' => 'nullable|string|max:100000',
                'document_ids' => 'nullable|array|max:10',
                'document_ids.*' => 'integer|exists:documents,id',
                'extra_attachments' => 'nullable|array|max:'.EoiEmailUploadedAttachments::MAX_FILES,
                'extra_attachments.*' => [
                    'file',
                    'max:'.EoiEmailUploadedAttachments::MAX_FILE_KB,
                    'extensions:'.implode(',', EoiEmailUploadedAttachments::ALLOWED_EXTENSIONS),
                    'mimes:'.implode(',', EoiEmailUploadedAttachments::ALLOWED_EXTENSIONS),
                ],
            ]);

            if ($validator->fails()) {
                $this->logEoiExtraAttachmentValidationFailure($client, $eoiReference, $request, $validator->errors()->toArray(), $validator->errors()->first());

                return response()->json([
                    'success' => false,
                    'message' => $validator->errors()->first() ?: 'Validation failed',
                    'errors' => $validator->errors(),
                ], 422);
            }

            // Check if staff has verified first
            if (! $eoiReference->staff_verified) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please verify the EOI details first before sending to client.',
                ], 400);
            }

            // Check if client exists and has email
            if (! $client->email) {
                return response()->json([
                    'success' => false,
                    'message' => 'Client email not found. Please update client email first.',
                ], 400);
            }

            $documentIds = $request->input('document_ids', []);
            if (! is_array($documentIds)) {
                $documentIds = [];
            }
            $uploadedFiles = EoiEmailUploadedAttachments::normalize($request->file('extra_attachments'));
            if ((count($documentIds) + count($uploadedFiles)) > EoiEmailUploadedAttachments::MAX_FILES) {
                return response()->json([
                    'success' => false,
                    'message' => 'Maximum 10 attachments allowed. Please deselect some documents or remove uploaded files.',
                ], 422);
            }

            $isResend = ! empty($eoiReference->confirmation_email_sent_at);

            $subject = $request->input('subject');
            if ($subject === null) {
                $subject = EoiConfirmationSubject::make(
                    $eoiReference,
                    EoiConfirmationSubject::ourReference($client, $request->query('matter'))
                );
            }

            // Generate unique token for confirmation (or use existing if resending)
            if (! $isResend || empty($eoiReference->client_confirmation_token)) {
                $eoiReference->client_confirmation_token = Str::random(64);
            }

            // Get attachments from selected document IDs (NEW - replaces category-based logic)
            $attachmentsData = $this->buildAttachmentsFromIds($client, $documentIds);

            try {
                $uploadedAttachments = EoiEmailUploadedAttachments::toMailAttachments($uploadedFiles);
            } catch (\RuntimeException $e) {
                Log::error('EOI confirmation email extra attachment upload failed', [
                    'client_id' => $client->id,
                    'eoi_id' => $eoiReference->id,
                    'message' => $e->getMessage(),
                    'files' => EoiEmailUploadedAttachments::uploadDiagnostics($uploadedFiles),
                    'upload_max_filesize' => ini_get('upload_max_filesize'),
                    'post_max_size' => ini_get('post_max_size'),
                    'upload_tmp_dir' => ini_get('upload_tmp_dir'),
                    'content_length' => $request->server('CONTENT_LENGTH'),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            $totalSizeBytes = (int) $attachmentsData['total_size_bytes'] + $uploadedAttachments['total_size_bytes'];
            $totalSizeMb = round($totalSizeBytes / 1048576, 2);

            // Check total attachment size before marking the email as sent
            if ($totalSizeBytes > EoiEmailUploadedAttachments::MAX_TOTAL_BYTES) {
                return response()->json([
                    'success' => false,
                    'message' => 'Total attachment size ('.$totalSizeMb.'MB) exceeds 25MB limit.',
                ], 400);
            }

            $attachments = array_merge($attachmentsData['attachments'], $uploadedAttachments['attachments']);
            $attachmentLabels = $attachmentsData['labels'];
            if ($uploadedAttachments['attachments'] !== []) {
                $attachmentLabels[] = 'Uploaded';
            }

            $eoiReference->confirmation_email_sent_at = Carbon::now();
            $eoiReference->client_confirmation_status = 'pending';
            $eoiReference->save();

            // Use custom body if provided, otherwise use default view
            $body = $request->input('body');

            $eoiSend = $this->emailConfigService->getEoiSendContext($client->id);
            $eoiFromConfig = $eoiSend['from'];
            $mail = new EoiConfirmationMail(
                $eoiReference,
                $client,
                $eoiReference->client_confirmation_token,
                $attachments,
                $attachmentLabels,
                $subject, // Pass custom subject
                $body // Pass custom body (null = use default)
            );

            if ($eoiFromConfig) {
                $mail->from(
                    $eoiFromConfig['from_address'],
                    $eoiFromConfig['from_name'] ?? config('mail.from.name')
                );
            }

            app(SystemEmailLogService::class)->logAndSendMailable([
                'category' => 'eoi',
                'from_mail' => is_array($eoiFromConfig) ? ($eoiFromConfig['from_address'] ?? config('mail.from.address')) : config('mail.from.address'),
                'to_mail' => $client->email,
                'subject' => $subject,
                'message' => $body,
                'client_id' => $client->id,
                'user_id' => auth('admin')->id(),
            ], $mail, $client->email, $eoiSend['mailer']);

            // Log activity
            $action = $isResend ? 'Resent' : 'Sent';
            $this->logActivity(
                $client->id,
                "EOI Confirmation Email {$action}",
                "Confirmation email {$action} to {$client->email} for EOI #{$eoiReference->EOI_number} with ".count($attachments).' attachment(s)',
                'email'
            );

            return response()->json([
                'success' => true,
                'message' => 'Confirmation email '.strtolower($action)." successfully to {$client->email}",
                'sent_at' => $eoiReference->confirmation_email_sent_at?->toIso8601String() ?? now()->toIso8601String(),
                'attachment_count' => count($attachments),
            ]);

        } catch (\Exception $e) {
            Log::error('Error sending confirmation email', [
                'eoi_id' => $eoiReference->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error sending confirmation email: '.$e->getMessage()], 500);
        }
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    protected function logEoiExtraAttachmentValidationFailure(
        Admin $client,
        ClientEoiReference $eoiReference,
        Request $request,
        array $errors,
        ?string $message
    ): void {
        $hasExtraAttachmentError = false;
        foreach (array_keys($errors) as $key) {
            if (str_starts_with((string) $key, 'extra_attachments')) {
                $hasExtraAttachmentError = true;
                break;
            }
        }

        if (! $hasExtraAttachmentError) {
            return;
        }

        Log::error('EOI confirmation email extra attachment upload failed', [
            'client_id' => $client->id,
            'eoi_id' => $eoiReference->id,
            'message' => $message ?: 'Validation failed',
            'errors' => $errors,
            'files' => EoiEmailUploadedAttachments::uploadDiagnostics($request->file('extra_attachments')),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'upload_tmp_dir' => ini_get('upload_tmp_dir'),
            'content_length' => $request->server('CONTENT_LENGTH'),
        ]);
    }

    /**
     * Resolve amendment request (mark as resolved)
     *
     * POST /clients/{client}/eoi-roi/{eoiReference}/resolve-amendment
     */
    public function resolveAmendment(Admin $client, ClientEoiReference $eoiReference): JsonResponse
    {
        try {
            // Allow any authenticated admin (auth:admin middleware); no policy.
            // $this->authorize('update', $client);

            if ($response = $this->ensureEoiBelongsToClient($client, $eoiReference)) {
                return $response;
            }

            if ($eoiReference->client_confirmation_status !== 'amendment_requested') {
                return response()->json([
                    'success' => false,
                    'message' => 'No amendment request found for this EOI',
                ], 400);
            }

            // Reset to pending so email can be resent
            $eoiReference->client_confirmation_status = 'pending';
            $eoiReference->save();

            // Log activity
            $this->logActivity(
                $client->id,
                'EOI Amendment Resolved',
                'Amendment request resolved by '.auth('admin')->user()->first_name.' '.auth('admin')->user()->last_name.
                ' for EOI #'.$eoiReference->EOI_number,
                'eoi_amendment_resolved'
            );

            return response()->json([
                'success' => true,
                'message' => 'Amendment marked as resolved. You can now resend the confirmation email.',
            ]);

        } catch (\Exception $e) {
            Log::error('Error resolving amendment', [
                'eoi_id' => $eoiReference->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error resolving amendment'], 500);
        }
    }

    /**
     * Get visa documents for EOI email attachment selection (compose modal)
     *
     * Uses DB file_size + batched category titles so the compose modal list
     * stays fast. S3 is only touched later when selected files are attached/sent.
     *
     * GET /clients/{client}/eoi-roi/visa-documents?eoi_number=E012345
     */
    public function getVisaDocuments(Request $request, Admin $client): JsonResponse
    {
        try {
            $eoiNumber = $request->input('eoi_number');

            // Get all visa documents for this client
            $documents = Document::query()
                ->select([
                    'id',
                    'file_name',
                    'folder_name',
                    'file_size',
                    'created_at',
                ])
                ->where('client_id', $client->id)
                ->where('doc_type', 'visa')
                ->where('type', 'client')
                ->whereNull('not_used_doc')
                ->whereNotNull('myfile')
                ->orderByDesc('created_at')
                ->get();

            $categoryTitles = VisaDocumentType::query()
                ->whereIn(
                    'id',
                    $documents->pluck('folder_name')->filter()->unique()->values()->all()
                )
                ->pluck('title', 'id');

            $eoiReferences = [];
            $otherDocuments = [];

            foreach ($documents as $doc) {
                $categoryTitle = 'Uncategorized';
                if ($doc->folder_name && isset($categoryTitles[$doc->folder_name])) {
                    $categoryTitle = (string) $categoryTitles[$doc->folder_name];
                }

                // Prefer stored size (bytes) — avoid per-file S3 round-trips on list
                $fileSizeMb = round(max(0, (float) $doc->file_size) / 1048576, 2);

                $docData = [
                    'id' => $doc->id,
                    'file_name' => $doc->file_name ?: ('document_'.$doc->id),
                    'category' => $categoryTitle,
                    'file_size_mb' => $fileSizeMb,
                    'created_at' => $doc->created_at?->toIso8601String(),
                ];

                // Check if document references the EOI number
                $referencesEoi = false;
                if ($eoiNumber) {
                    $searchIn = strtolower($doc->file_name.' '.$categoryTitle);
                    $referencesEoi = str_contains($searchIn, strtolower($eoiNumber));
                }

                if ($referencesEoi) {
                    $eoiReferences[] = $docData;
                } else {
                    $otherDocuments[] = $docData;
                }
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'eoi_references' => $eoiReferences,
                    'other_documents' => $otherDocuments,
                    'total_count' => count($eoiReferences) + count($otherDocuments),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching visa documents for email', [
                'client_id' => $client->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load visa documents',
            ], 500);
        }
    }

    /**
     * Get email preview for compose modal (subject + body with EOI data)
     *
     * GET /clients/{client}/eoi-roi/{eoiReference}/email-preview
     */
    public function getEmailPreview(Admin $client, ClientEoiReference $eoiReference, Request $request): JsonResponse
    {
        try {
            if ($response = $this->ensureEoiBelongsToClient($client, $eoiReference)) {
                return $response;
            }

            // Check client email exists
            if (! $client->email) {
                return response()->json([
                    'success' => false,
                    'message' => 'Client email not found. Please add client email first.',
                ], 400);
            }

            $subject = EoiConfirmationSubject::make(
                $eoiReference,
                EoiConfirmationSubject::ourReference($client, $request->query('matter'))
            );

            // Generate or reuse token
            if (empty($eoiReference->client_confirmation_token)) {
                $eoiReference->client_confirmation_token = Str::random(64);
                $eoiReference->save();
            }

            // Generate confirmation URLs (same as in EoiConfirmationMail)
            $confirmUrl = route('client.eoi.confirm', ['token' => $eoiReference->client_confirmation_token]);
            $amendUrl = route('client.eoi.amend', ['token' => $eoiReference->client_confirmation_token]);

            // Get points data with warnings (same as used in actual sending)
            $pointsData = [
                'warnings' => [], // Empty for now, can be populated if needed
            ];

            // Render email body (same view used for actual sending)
            $bodyHtml = view('emails.eoi_confirmation', [
                'eoiReference' => $eoiReference,
                'client' => $client,
                'token' => $eoiReference->client_confirmation_token,
                'attachmentLabels' => [], // Empty for preview
                'confirmUrl' => $confirmUrl,
                'amendUrl' => $amendUrl,
                'pointsData' => $pointsData,
            ])->render();

            // Scope preview HTML so its "body" styles don't affect the page (modal injects this into DOM).
            // Replace body selector with a class used only inside the preview container; replace body tags with div.
            $bodyHtml = preg_replace('/\bbody\s*\{/', '.eoi-email-preview-scope {', $bodyHtml);
            $bodyHtml = preg_replace('/<body([^>]*)>/', '<div class="eoi-email-preview-scope"$1>', $bodyHtml);
            $bodyHtml = str_replace('</body>', '</div>', $bodyHtml);

            // Strip HTML for plain text preview
            $bodyPlain = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $bodyHtml));

            return response()->json([
                'success' => true,
                'data' => [
                    'subject' => $subject,
                    'body_html' => $bodyHtml,
                    'body_plain' => $bodyPlain,
                    'client_email' => $client->email,
                    'client_name' => $client->first_name.' '.$client->last_name,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating email preview', [
                'eoi_id' => $eoiReference->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to generate email preview',
            ], 500);
        }
    }

    /**
     * Build attachments from selected document IDs (replaces category-based logic for compose modal)
     *
     * @return array{attachments: array, labels: array, total_size_mb: float, total_size_bytes: int}
     */
    protected function buildAttachmentsFromIds(Admin $client, array $documentIds): array
    {
        if (empty($documentIds)) {
            return ['attachments' => [], 'labels' => [], 'total_size_mb' => 0, 'total_size_bytes' => 0];
        }

        // Fetch documents - validate they belong to this client
        $documents = Document::where('client_id', $client->id)
            ->where('doc_type', 'visa')
            ->whereIn('id', $documentIds)
            ->whereNull('not_used_doc')
            ->where('type', 'client')
            ->whereNotNull('myfile')
            ->get();

        if ($documents->count() !== count($documentIds)) {
            Log::warning('Some document IDs invalid or not accessible', [
                'requested' => $documentIds,
                'found' => $documents->pluck('id')->toArray(),
            ]);
        }

        $attachments = [];
        $labelsUsed = [];
        $totalSizeBytes = 0;

        foreach ($documents as $doc) {
            // Get category title from VisaDocumentType
            $categoryTitle = 'Document';
            if ($doc->folder_name) {
                $visaDocType = VisaDocumentType::find($doc->folder_name);
                if ($visaDocType) {
                    $categoryTitle = $visaDocType->title;
                }
            }

            if (! in_array($categoryTitle, $labelsUsed, true)) {
                $labelsUsed[] = $categoryTitle;
            }

            // Get S3 key
            $s3Key = $this->getS3KeyFromUrl($doc->myfile, $doc->myfile_key, $client->id);
            if (empty($s3Key)) {
                continue;
            }

            try {
                if (! Storage::disk('s3')->exists($s3Key)) {
                    Log::warning('EOI attachment: S3 file not found', ['key' => $s3Key, 'doc_id' => $doc->id]);

                    continue;
                }

                $data = Storage::disk('s3')->get($s3Key);
                $totalSizeBytes += strlen($data);

            } catch (\Throwable $e) {
                Log::warning('EOI attachment: failed to get S3 file', ['key' => $s3Key, 'error' => $e->getMessage()]);

                continue;
            }

            $ext = strtolower($doc->filetype ?? pathinfo($doc->myfile_key ?? '', PATHINFO_EXTENSION) ?: 'pdf');
            $mimeMap = [
                'pdf' => 'application/pdf',
                'doc' => 'application/msword',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'xls' => 'application/vnd.ms-excel',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
            ];
            $mime = $mimeMap[$ext] ?? 'application/octet-stream';

            $fileName = $doc->file_name ?: ('document_'.$doc->id);
            $displayName = $categoryTitle.' - '.$fileName.(str_contains($fileName, '.') ? '' : '.'.$ext);

            $attachments[] = [
                'data' => $data,
                'name' => $displayName,
                'mime' => $mime,
            ];
        }

        $totalSizeMb = round($totalSizeBytes / 1048576, 2);

        return [
            'attachments' => $attachments,
            'labels' => $labelsUsed,
            'total_size_mb' => $totalSizeMb,
            'total_size_bytes' => $totalSizeBytes,
        ];
    }

    /**
     * Helper to extract S3 key from document URL
     *
     * @param  string|null  $myfile
     * @param  string|null  $myfileKey
     * @param  int  $clientId
     */
    protected function getS3KeyFromUrl($myfile, $myfileKey, $clientId): ?string
    {
        if (! empty($myfile) && str_starts_with($myfile, 'http')) {
            $path = parse_url($myfile, PHP_URL_PATH);
            if ($path) {
                return ltrim(urldecode($path), '/');
            }
        }
        if (! empty($myfileKey)) {
            return $clientId.'/visa/'.$myfileKey;
        }

        return null;
    }

    /**
     * Get visa documents from EOI Summary, Points Summary, ROI Draft categories for email attachment.
     * Prefers per-EOI categories (e.g. "EOI Summary - E0121253652") when present; otherwise uses
     * shared categories ("EOI Summary", "Points Summary", "ROI Draft").
     *
     * @deprecated This method is no longer used in the compose flow. Kept for backward compatibility.
     *
     * @return array{attachments: array<int, array{data: string, name: string, mime: string}>, labels: array<int, string>}
     */
    protected function getEoiRelatedAttachments(Admin $client, ClientEoiReference $eoiReference): array
    {
        $eoiNumber = $eoiReference->EOI_number ?? '';
        $bases = ['EOI Summary', 'Points Summary', 'ROI Draft'];

        // For each base, prefer per-EOI category ("EOI Summary - E012...") if it exists, else shared ("EOI Summary")
        $categoryIds = [];
        foreach ($bases as $base) {
            $perEoiTitle = $eoiNumber ? ($base.' - '.$eoiNumber) : null;
            $perEoi = $perEoiTitle ? VisaDocumentType::where('status', 1)->where('title', $perEoiTitle)
                ->where(function ($q) use ($client) {
                    $q->whereNull('client_id')->orWhere('client_id', $client->id);
                })->first() : null;
            $shared = VisaDocumentType::where('status', 1)->where('title', $base)
                ->where(function ($q) use ($client) {
                    $q->whereNull('client_id')->orWhere('client_id', $client->id);
                })->first();
            $chosen = $perEoi ?? $shared;
            if ($chosen) {
                $categoryIds[] = $chosen->id;
            }
        }

        if (empty($categoryIds)) {
            return ['attachments' => [], 'labels' => []];
        }

        $categories = VisaDocumentType::whereIn('id', $categoryIds)->pluck('title', 'id')->toArray();
        $documents = Document::where('client_id', $client->id)
            ->where('doc_type', 'visa')
            ->whereIn('folder_name', $categoryIds)
            ->whereNull('not_used_doc')
            ->where('type', 'client')
            ->whereNotNull('myfile')
            ->orderBy('folder_name')
            ->orderBy('created_at')
            ->get();

        $attachments = [];
        $labelsUsed = [];

        foreach ($documents as $doc) {
            $categoryTitle = $categories[$doc->folder_name] ?? 'Document';
            if (! in_array($categoryTitle, $labelsUsed, true)) {
                $labelsUsed[] = $categoryTitle;
            }

            $s3Key = null;
            if (! empty($doc->myfile) && (str_starts_with($doc->myfile, 'http'))) {
                $path = parse_url($doc->myfile, PHP_URL_PATH);
                if ($path) {
                    $s3Key = ltrim(urldecode($path), '/');
                }
            }
            if (empty($s3Key) && ! empty($doc->myfile_key)) {
                $s3Key = $client->id.'/visa/'.$doc->myfile_key;
            }
            if (empty($s3Key)) {
                continue;
            }

            try {
                if (! Storage::disk('s3')->exists($s3Key)) {
                    Log::warning('EOI attachment: S3 file not found', ['key' => $s3Key, 'doc_id' => $doc->id]);

                    continue;
                }
                $data = Storage::disk('s3')->get($s3Key);
            } catch (\Throwable $e) {
                Log::warning('EOI attachment: failed to get S3 file', ['key' => $s3Key, 'error' => $e->getMessage()]);

                continue;
            }

            $ext = strtolower($doc->filetype ?? pathinfo($doc->myfile_key ?? '', PATHINFO_EXTENSION) ?: 'pdf');
            $mimeMap = [
                'pdf' => 'application/pdf',
                'doc' => 'application/msword',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'xls' => 'application/vnd.ms-excel',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
            ];
            $mime = $mimeMap[$ext] ?? 'application/octet-stream';

            $fileName = $doc->file_name ?: ('document_'.$doc->id);
            $displayName = $categoryTitle.' - '.$fileName.(str_contains($fileName, '.') ? '' : '.'.$ext);
            $attachments[] = [
                'data' => $data,
                'name' => $displayName,
                'mime' => $mime,
            ];
        }

        return ['attachments' => $attachments, 'labels' => $labelsUsed];
    }

    /**
     * Ensure EOI belongs to the route client (blocks cross-client IDOR).
     * Does not change staff auth — auth:admin middleware still applies.
     */
    protected function ensureEoiBelongsToClient(Admin $client, ClientEoiReference $eoiReference): ?JsonResponse
    {
        if ((int) $eoiReference->client_id !== (int) $client->id) {
            return response()->json([
                'success' => false,
                'message' => 'EOI record not found for this client',
            ], 404);
        }

        return null;
    }

    /**
     * Log activity to activities_logs table
     *
     * @param  int  $clientId
     * @param  string  $subject
     * @param  string  $description
     * @param  string  $activityType
     * @return void
     */
    protected function logActivity($clientId, $subject, $description, $activityType = 'note')
    {
        try {
            ActivitiesLog::create([
                'client_id' => $clientId,
                'created_by' => auth()->guard('admin')->check() ? auth()->guard('admin')->id() : null,
                'subject' => $subject,
                'description' => $description,
                'activity_type' => $activityType,
                'task_status' => 0, // Required NOT NULL field - 0 for non-task activities
                'pin' => 0, // Required NOT NULL field
            ]);
        } catch (\Exception $e) {
            Log::error('Error logging activity', [
                'client_id' => $clientId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Validate EOI data
     */
    protected function validateEoiData(Request $request, ?ClientEoiReference $existing = null)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'nullable|integer|exists:client_eoi_references,id',
            'eoi_number' => 'nullable|string|max:50',
            'eoi_subclasses' => 'required|array|min:1',
            'eoi_subclasses.*' => ['required', 'string', Rule::in(['189', '190', '491', '491-Family'])],
            'eoi_states' => 'nullable|array',
            'eoi_states.*' => ['required', 'string', Rule::in(ClientEoiReference::STATES)],
            'roi_required' => ['nullable', 'string', Rule::in(ClientEoiReference::ROI_OPTIONS)],
            'roi_submitted_date' => 'nullable|string',
            'invitation_type' => ['nullable', 'string', Rule::in(ClientEoiReference::INVITATION_TYPES)],
            'response_deadline' => 'nullable|string',
            'eoi_occupation' => 'nullable|string|max:100',
            'anzsco_occupation_id' => 'nullable|integer|exists:anzsco_occupations,id',
            'eoi_points' => 'nullable|integer|min:0|max:200',
            'eoi_submission_date' => 'nullable|string', // Will be normalized
            'eoi_invitation_date' => 'nullable|string',
            'eoi_nomination_date' => 'nullable|string',
            'eoi_roi' => 'nullable|string|max:100',
            'eoi_password' => 'nullable|string|max:50',
            'eoi_status' => ['nullable', 'string', Rule::in(ClientEoiReference::statuses())],
        ], [
            'eoi_subclasses.*.in' => 'Each subclass must be 189, 190, 491, or 491-Family',
            'eoi_states.*.in' => 'Each state must be a valid Australian state/territory code',
        ]);

        return $validator->after(function ($validator) use ($request, $existing) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $input = $request->only(['eoi_number', 'eoi_subclasses', 'eoi_states', 'eoi_status']);
            foreach (['eoi_submission_date', 'roi_submitted_date', 'response_deadline'] as $field) {
                $input[$field] = $this->normalizeDate($request->input($field));
                if (filled($request->input($field)) && $input[$field] === null && $field !== 'eoi_submission_date') {
                    $validator->errors()->add($field, 'Please enter a valid '.str_replace('_', ' ', $field).'.');
                }
            }

            foreach (EoiRoiFormRules::errors($input, $existing) as $field => $message) {
                $validator->errors()->add($field, $message);
            }

            $number = $input['eoi_number'] ?? null;
            if (EoiRoiFormRules::numberChanged($number, $existing)) {
                $column = DB::connection()->getQueryGrammar()->wrap('EOI_number');
                $taken = ClientEoiReference::query()
                    ->whereRaw("LOWER(TRIM({$column})) = ?", [mb_strtolower(trim($number))])
                    ->when($existing, fn ($query) => $query->whereKeyNot($existing->id))
                    ->exists();

                if ($taken) {
                    $validator->errors()->add('eoi_number', 'This EOI number is already recorded.');
                }
            }
        });
    }

    protected function loadFingerprintContext(Admin $client): void
    {
        $client->loadMissing([
            'qualifications',
            'experiences',
            'testScores',
            'occupations',
            'partner',
        ]);
    }

    /**
     * Resolve anzsco_occupation_id for legacy records that have EOI_occupation text but no FK.
     * Attempts to match by extracting ANZSCO code from "CODE - Title" format.
     */
    protected function resolveAnzscoOccupationId(ClientEoiReference $eoi): ?int
    {
        if ($eoi->anzsco_occupation_id) {
            return $eoi->anzsco_occupation_id;
        }
        $code = $this->extractAnzscoCodeFromOccupation($eoi->EOI_occupation);
        if (! $code) {
            return null;
        }
        $occupation = AnzscoOccupation::active()->where('anzsco_code', $code)->first();

        return $occupation?->id;
    }

    /**
     * Extract ANZSCO code from occupation display string (e.g. "254412 - Registered Nurse (Aged Care)").
     */
    protected function extractAnzscoCodeFromOccupation(?string $occupation): ?string
    {
        if (empty($occupation) || ! preg_match('/^(\d{4,6})\s*-\s*.+/', trim($occupation), $m)) {
            return null;
        }

        return $m[1];
    }

    /**
     * Format EOI record for API response
     */
    protected function formatEoiForResponse(ClientEoiReference $eoi, bool $includePassword = false): array
    {
        $data = [
            'id' => $eoi->id,
            'eoi_number' => $eoi->EOI_number,
            'eoi_subclasses' => $eoi->eoi_subclasses,
            'eoi_states' => $eoi->eoi_states,
            'formatted_subclasses' => $eoi->formatted_subclasses,
            'formatted_states' => $eoi->formatted_states,
            'occupation' => $eoi->EOI_occupation,
            'anzsco_occupation_id' => $this->resolveAnzscoOccupationId($eoi),
            'anzsco_code' => $eoi->anzscoOccupation?->anzsco_code ?: $this->extractAnzscoCodeFromOccupation($eoi->EOI_occupation),
            'points' => $eoi->EOI_point,
            'submission_date' => $eoi->EOI_submission_date?->format('d/m/Y'),
            'invitation_date' => $eoi->eoi_invitation_date?->format('d/m/Y'),
            'nomination_date' => $eoi->eoi_nomination_date?->format('d/m/Y'),
            'roi' => $eoi->EOI_ROI,
            'roi_required' => $eoi->roi_required,
            'roi_submitted_date' => $eoi->roi_submitted_date?->format('d/m/Y'),
            'invitation_type' => $eoi->invitation_type,
            'response_deadline' => $eoi->response_deadline?->format('d/m/Y'),
            'status' => $this->expireSubmittedEois->effectiveStatus($eoi->eoi_status, $eoi->EOI_submission_date),
            'has_password' => ! empty($eoi->EOI_password),
            'created_at' => $eoi->created_at?->format('d/m/Y H:i'),
            'updated_at' => $eoi->updated_at?->format('d/m/Y H:i'),
            'created_by' => $eoi->creator?->first_name.' '.$eoi->creator?->last_name ?? 'Unknown',
            'updated_by' => $eoi->updater?->first_name.' '.$eoi->updater?->last_name ?? 'Unknown',

            // Workflow fields
            'staff_verified' => (bool) $eoi->staff_verified,
            'verification_date' => $eoi->confirmation_date?->format('d/m/Y H:i'),
            'verified_by' => $eoi->verifier ? ($eoi->verifier->first_name.' '.$eoi->verifier->last_name) : null,
            'needs_reverification' => $eoi->client
                ? $this->fingerprint->needsReverification($eoi->client, $eoi)
                : false,
            'email_sent_at' => $eoi->confirmation_email_sent_at?->toIso8601String(),
            'client_confirmation_status' => $eoi->client_confirmation_status,
            'client_confirmation_date' => $eoi->client_last_confirmation?->format('d/m/Y H:i'),
            'client_notes' => $eoi->client_confirmation_notes,
            'client_email' => $eoi->client?->email,
        ];

        // Only include decrypted password when editing a single record (never in list views)
        if ($includePassword && ! empty($eoi->EOI_password)) {
            $data['password'] = $eoi->getEOIPasswordDecrypted();
        }

        return $data;
    }

    /**
     * Normalize date from dd/mm/yyyy or other formats to Y-m-d
     */
    protected function normalizeDate(?string $date): ?string
    {
        if (empty($date)) {
            return null;
        }

        try {
            // Try dd/mm/yyyy format first
            if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $date, $matches)) {
                return sprintf('%04d-%02d-%02d', $matches[3], $matches[2], $matches[1]);
            }

            // Try Carbon parsing as fallback
            return Carbon::parse($date)->format('Y-m-d');
        } catch (\Exception $e) {
            Log::warning('Failed to normalize date', ['date' => $date, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
