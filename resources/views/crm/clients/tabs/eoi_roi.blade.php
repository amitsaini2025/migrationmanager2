{{-- EOI/ROI Tab Content --}}
<div class="tab-pane" id="eoiroi-tab">
    <div class="eoi-roi-container">
        <div class="eoi-roi-header">
            <h2>
                @icon('fa-passport') EOI / ROI Management
            </h2>
            <button type="button" class="btn btn-primary" id="btn-add-eoi">
                @icon('fa-plus') Add New EOI
            </button>
        </div>

        {{-- Alerts --}}
        <div class="eoi-roi-section" id="eoi-roi-alerts-section" style="display:none;">
            <h3>Alerts</h3>
            <div id="eoi-roi-alerts-list"></div>
        </div>

        {{-- EOI/ROI Entries Table --}}
        <div class="eoi-roi-section">
            <h3>EOI / ROI Entries</h3>
            <div class="table-responsive">
                <table class="table table-hover" id="eoi-roi-table">
                    <thead>
                        <tr>
                            <th>EOI Ref</th>
                            <th>Subclass(es)</th>
                            <th>State(s)</th>
                            <th>Occupation</th>
                            <th>Points</th>
                            <th>Submission</th>
                            <th>ROI</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="eoi-roi-tbody">
                        <tr class="no-data-row">
                            <td colspan="8" class="text-center">
                                @icon('fa-info-circle') No EOI/ROI records found. Click "Add New EOI" to get started.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- EOI/ROI Form --}}
        <div class="eoi-roi-section" id="eoi-roi-form-section" style="display:none;">
            <h3 id="form-title">Add / Edit EOI Record</h3>
            <form id="eoi-roi-form">
                <input type="hidden" id="eoi-id" name="id">
                
                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="eoi-number">EOI Number (required once submitted)</label>
                            <input type="text" class="form-control" id="eoi-number" name="eoi_number" maxlength="50">
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="form-group">
                            <label for="eoi-occupation">Occupation (ANZSCO) <span class="text-danger">*</span></label>
                            <input type="text" class="form-control occupation-autocomplete" id="eoi-occupation" 
                                   name="eoi_occupation" placeholder="Search occupation..." autocomplete="off" required>
                            <div class="autocomplete-items"></div>
                            
                            <!-- Hidden fields to store selected occupation data -->
                            <input type="hidden" id="eoi-anzsco-id" name="anzsco_occupation_id">
                            <input type="hidden" id="eoi-anzsco-code" name="anzsco_code">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="form-group">
                            <label>Subclass(es) <span class="text-danger">*</span></label>
                            <div class="checkbox-group">
                                <label class="checkbox-inline">
                                    <input type="checkbox" name="eoi_subclasses[]" value="189"> 189
                                </label>
                                <label class="checkbox-inline">
                                    <input type="checkbox" name="eoi_subclasses[]" value="190"> 190
                                </label>
                                <label class="checkbox-inline">
                                    <input type="checkbox" name="eoi_subclasses[]" value="491"> 491
                                </label>
                                <label class="checkbox-inline">
                                    <input type="checkbox" name="eoi_subclasses[]" value="491-Family"> 491-Family
                                </label>
                            </div>
                            <small class="form-text text-muted">Select all applicable subclasses</small>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-group">
                            <label>State(s) <span class="text-danger">*</span>, Federal or Offshore</label>
                            <div class="checkbox-group" id="eoi-states" role="group" aria-label="State(s), Federal or Offshore">
                                @foreach(\App\Models\ClientEoiReference::STATES as $eoiState)
                                    <label class="checkbox-inline">
                                        <input type="checkbox" name="eoi_states[]" value="{{ $eoiState }}"> {{ $eoiState === 'FED' ? 'Federal' : $eoiState }}
                                    </label>
                                @endforeach
                            </div>
                            <small class="form-text text-muted">190 and 491 need a state. Tick Offshore as well if it is an offshore EOI.</small>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-points">Points</label>
                            <input type="number" class="form-control" id="eoi-points" name="eoi_points" 
                                   min="0" max="200">
                            <div class="eoi-calc-points text-muted">
                                <button type="button" class="btn btn-link p-0" id="btn-use-calculated-points" disabled>Use calculated</button>
                                <span id="eoi-calculated-points">Choose a subclass to calculate points</span>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-submission-date">Submission Date</label>
                            <input type="text" class="form-control eoi-datepicker" id="eoi-submission-date" 
                                   name="eoi_submission_date" placeholder="dd/mm/yyyy">
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-status">Status</label>
                            <select class="form-control" id="eoi-status" name="eoi_status">
                                <option value="draft">Draft</option>
                                <option value="submitted">Submitted</option>
                                <option value="invited">Invited</option>
                                <option value="nominated">Nominated</option>
                                <option value="rejected">Rejected</option>
                                <option value="withdrawn">Withdrawn</option>
                                <option value="expired">Expired</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-roi-required">ROI Required?</label>
                            <select class="form-control" id="eoi-roi-required" name="roi_required">
                                <option value="">Select…</option>
                                @foreach(\App\Models\ClientEoiReference::ROI_OPTIONS as $roiOption)
                                    <option value="{{ $roiOption }}">{{ $roiOption }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-roi">ROI Reference</label>
                            <input type="text" class="form-control" id="eoi-roi" name="eoi_roi">
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-roi-submitted-date">ROI Submission Date</label>
                            <input type="text" class="form-control eoi-datepicker" id="eoi-roi-submitted-date"
                                   name="roi_submitted_date" placeholder="dd/mm/yyyy">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-invitation-type">Invitation Type</label>
                            <select class="form-control" id="eoi-invitation-type" name="invitation_type">
                                <option value="">Select…</option>
                                @foreach(\App\Models\ClientEoiReference::INVITATION_TYPES as $invitationType)
                                    <option value="{{ $invitationType }}">{{ $invitationType }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-invitation-date">Invitation Date</label>
                            <input type="text" class="form-control eoi-datepicker" id="eoi-invitation-date"
                                   name="eoi_invitation_date" placeholder="dd/mm/yyyy">
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-response-deadline">Response Deadline</label>
                            <input type="text" class="form-control eoi-datepicker" id="eoi-response-deadline"
                                   name="response_deadline" placeholder="dd/mm/yyyy">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-nomination-date">Nomination Date</label>
                            <input type="text" class="form-control eoi-datepicker" id="eoi-nomination-date"
                                   name="eoi_nomination_date" placeholder="dd/mm/yyyy">
                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="form-group">
                            <label for="eoi-password">EOI Portal Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="eoi-password" 
                                       name="eoi_password" autocomplete="new-password">
                                <div class="input-group-append">
                                    <button class="btn btn-outline-secondary" type="button" 
                                            id="toggle-password" title="Show/Hide Password">
                                        @icon('fa-eye')
                                    </button>
                                </div>
                            </div>
                            <small class="form-text text-muted">Password will be encrypted</small>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <div class="form-group">
                            <div class="alert alert-info mb-0">
                                @icon('fa-info-circle')
                                <strong>Attaching documents:</strong> choose the visa documents when you send the confirmation email to the client.
                            </div>
                            <div class="eoi-map-help mt-2">
                                <button type="button" class="btn btn-link btn-sm p-0 text-info" data-bs-toggle="collapse" data-bs-target="#eoi-map-help-collapse" aria-expanded="false">
                                    {{-- OLD help text removed --}}
                                </button>
                                <div class="collapse mt-1" id="eoi-map-help-collapse">
                                    <div class="small text-muted border rounded p-2 bg-light">
                                        <strong>To map documents to these buttons:</strong>
                                        <ol class="mb-0 pl-3">
                                            <li>Click any button above to go to the <strong>Visa Documents</strong> tab.</li>
                                            <li><strong>One EOI:</strong> Create categories named exactly <strong>EOI Summary</strong>, <strong>Points Summary</strong>, <strong>ROI Draft</strong> (Add Category if needed).</li>
                                            <li><strong>Two or more EOIs:</strong> Create <em>per-EOI</em> categories so the right documents attach to the right EOI: name them <strong>EOI Summary - E0121253652</strong>, <strong>Points Summary - E0121253652</strong>, <strong>ROI Draft - E0121253652</strong> (use the actual EOI number). Repeat for each EOI (e.g. … - E0121253653). When you send the confirmation email for an EOI, only documents from that EOI’s categories are attached.</li>
                                            <li>Open each category (subtab) and add documents via <strong>Add Checklist</strong>, <strong>Bulk Upload</strong>, or drag-and-drop.</li>
                                        </ol>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <p id="eoi-form-error" role="alert"></p>

                <div class="form-actions">
                    <button type="submit" class="btn btn-success" id="btn-save-eoi">
                        @icon('fa-save') Save EOI
                    </button>
                    <button type="button" class="btn btn-secondary" id="btn-cancel-eoi">
                        @icon('fa-times') Cancel
                    </button>
                    <button type="button" class="btn btn-danger float-right" id="btn-delete-eoi" 
                            style="display:none;">
                        @icon('fa-trash') Delete
                    </button>
                </div>
            </form>
        </div>

        <dialog id="eoi-delete-dialog" class="eoi-delete-dialog" aria-label="Delete EOI entry">
            <p>Delete this EOI entry? This cannot be undone.</p>
            <button type="button" class="btn btn-danger" id="btn-confirm-delete-eoi">Delete entry</button>
            <button type="button" class="btn btn-secondary" id="btn-cancel-delete-eoi" autofocus>Cancel</button>
        </dialog>

        {{-- Workflow & Client Confirmation --}}
        <div class="eoi-roi-section" id="workflow-section-compact" style="display:none;">
            <h3>
                @icon('fa-tasks') Workflow & Client Confirmation
            </h3>
            <div id="workflow-content-compact">
                <!-- Workflow content will be loaded dynamically -->
            </div>
        </div>

        {{-- Points Summary Section --}}
        <div class="eoi-roi-section" id="points-summary-section">
            <div class="points-summary-header">
                <h3>
                    @icon('fa-calculator') Points Summary
                </h3>
                <button type="button" class="btn btn-sm btn-info" id="btn-refresh-points">
                    @icon('fa-sync-alt') Refresh
                </button>
            </div>
            
            <div class="points-summary-controls">
                <label>Calculate for Subclass:</label>
                <select class="form-control" id="points-subclass-selector" style="width: auto; display: inline-block;">
                    <option value="189">Subclass 189</option>
                    <option value="190">Subclass 190</option>
                    <option value="491">Subclass 491</option>
                    <option value="491-Family">Subclass 491-Family</option>
                </select>
            </div>

            <div id="points-summary-content">
                <div class="text-center text-muted">
                    @icon('fa-spinner', ['spin' => true]) Loading points calculation...
                </div>
            </div>
        </div>
    </div>

    {{-- EOI Confirmation Email Compose Modal (NEW - adapted from existing email compose) --}}
    <div id="eoi-compose-modal" data-backdrop="static" data-keyboard="false" class="modal fade custom_modal" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Send EOI Confirmation Email</h5>
                    <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="eoi-compose-form" autocomplete="off">
                        @csrf
                        <input type="hidden" id="eoi-compose-eoi-id" value="">
                        <input type="hidden" id="eoi-compose-client-id" value="">
                        {{-- Client ID will be set dynamically by JavaScript --}}
                        
                        {{-- To Field (readonly) --}}
                        <div class="row">
                            <div class="col-12">
                                <div class="form-group">
                                    <label for="eoi-email-to">To <span class="text-danger">*</span></label>
                                    <input type="text" readonly class="form-control" id="eoi-email-to" placeholder="Loading...">
                                    <small class="form-text text-muted" id="eoi-email-to-help"></small>
                                </div>
                            </div>
                        </div>
                        
                        {{-- Subject Field --}}
                        <div class="row">
                            <div class="col-12">
                                <div class="form-group">
                                    <label for="eoi-email-subject">Subject <span class="text-danger">*</span></label>
                                    <input type="text" name="subject" id="eoi-email-subject" class="form-control" 
                                           placeholder="Enter Subject" maxlength="255" required>
                                </div>
                            </div>
                        </div>
                        
                        {{-- Body Field (read-only for Phase 1) --}}
                        <div class="row">
                            <div class="col-12">
                                <div class="form-group">
                                    <label for="eoi-email-body">Email Body (Preview)</label>
                                    <div id="eoi-email-body" 
                                         style="border: 1px solid #ddd; border-radius: 4px; padding: 15px; max-height: 400px; overflow-y: auto; background-color: #f9f9f9;">
                                        <div style="text-align: center; color: #999;">Loading preview...</div>
                                    </div>
                                    <small class="form-text text-muted">
                                        @icon('fa-info-circle') This shows how the email will appear to your client. Body is generated from template and contains confirmation links.
                                    </small>
                                </div>
                            </div>
                        </div>
                        
                        {{-- Attachments Section (adapted from uploadchecklists pattern) --}}
                        <div class="row">
                            <div class="col-12">
                                <div class="form-group">
                                    <label>Attachments (Select from Visa Documents)</label>
                                    <div class="border p-3" style="max-height: 350px; overflow-y: auto; background-color: #f8f9fa;">
                                        <div id="eoi-attachment-list">
                                            <div class="text-center text-muted py-3">
                                                @icon('fa-spinner', ['spin' => true]) Loading documents...
                                            </div>
                                        </div>
                                    </div>
                                    <small class="form-text text-muted mt-2">
                                        @icon('fa-paperclip') Maximum 10 documents, 25MB total
                                        <span id="eoi-attachment-summary" class="ml-2"></span>
                                    </small>
                                    <div class="mt-3">
                                        <label for="eoi-email-upload-input">Upload documents for this email only</label>
                                        <div id="eoi-email-dropzone" class="eoi-email-dropzone" tabindex="0" role="button" aria-controls="eoi-email-upload-input">
                                            <input type="file" id="eoi-email-upload-input" class="eoi-email-upload-input" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png">
                                            <div class="eoi-email-dropzone-title">Drag and drop files here, or click to browse</div>
                                            <small class="eoi-attachment-meta">These files are attached to this email only. They are not saved to Visa Documents.</small>
                                        </div>
                                        <div id="eoi-email-upload-list" class="eoi-email-upload-list"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        {{-- Actions --}}
                        <div class="row">
                            <div class="col-12">
                                <button type="button" class="btn btn-primary" id="btn-eoi-send-email">
                                    @icon('fa-paper-plane') Send Email
                                </button>
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                    @icon('fa-times') Cancel
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.eoi-roi-container {
    padding: 20px;
}

.eoi-roi-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    padding-bottom: 15px;
    border-bottom: 2px solid #e0e0e0;
}

.eoi-roi-header h2 {
    margin: 0;
    font-size: 24px;
    color: #333;
}

.eoi-roi-section {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 20px;
}

.eoi-roi-section h3 {
    font-size: 18px;
    margin-bottom: 20px;
    color: #333;
}

.eoi-roi-alert-row {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 6px 0;
}

.eoi-roi-alert-pill {
    display: inline-block;
    border-radius: 99px;
    padding: 3px 11px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.eoi-roi-alert-pill.urgent { background: #f9dcd7; color: #a32f1e; }
.eoi-roi-alert-pill.soon { background: #fdf0cd; color: #7d5700; }
.eoi-roi-alert-pill.check { background: #dfe8fd; color: #2750b8; }

.points-value-2027 {
    font-weight: bold;
    color: #2f57ab;
    text-align: right;
}

.points-total-display.next {
    background: #f4f6f9;
    color: #343a40;
    border: 1px solid #dee2e6;
}

.points-total-display.next .points-total-label {
    opacity: 1;
    color: #495057;
}

#eoi-roi-table {
    font-size: 14px;
}

#eoi-roi-table thead {
    background-color: #f8f9fa;
}

#eoi-roi-table tbody tr {
    cursor: pointer;
}

#eoi-roi-table tbody tr:hover {
    background-color: #f5f5f5;
}

.eoi-ref-link {
    color: #007bff;
    text-decoration: none;
    font-weight: 500;
}

.eoi-ref-link:hover {
    color: #0056b3;
    text-decoration: underline;
}

.checkbox-inline {
    margin-right: 15px;
}

#eoi-roi-form-section {
    scroll-margin-top: 110px;
}

#eoi-roi-form .checkbox-inline {
    white-space: nowrap;
}

.eoi-calc-points {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 4px 10px;
    margin-top: 6px;
    font-size: 13px;
}

.eoi-calc-points .btn-link {
    font-size: 13px;
    font-weight: 600;
    border: 0;
}

#eoi-calculated-points {
    color: #495057;
}

#eoi-form-error {
    color: #a32f1e;
    font-weight: 600;
    margin: 12px 0 0;
    white-space: pre-line;
}

#eoi-form-error:empty {
    display: none;
}

.eoi-delete-dialog {
    border: 0;
    border-radius: 10px;
    padding: 24px;
    width: min(460px, 92vw);
    margin: auto;
    background: #fff;
    color: #343a40;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.33);
}

.eoi-delete-dialog::backdrop {
    background: rgba(26, 32, 48, 0.53);
}

.eoi-delete-dialog p {
    margin: 0 0 16px;
}

/* Map to Visa Documents buttons – solid colours for visibility on light background */
.eoi-doc-buttons .eoi-map-doc-btn {
    background-color: #0d6efd;
    color: #fff;
    border: 1px solid #0a58ca;
}
.eoi-doc-buttons .eoi-map-doc-btn:hover {
    background-color: #0b5ed7;
    color: #fff;
    border-color: #0a58ca;
}
.eoi-doc-buttons .eoi-map-doc-btn:focus {
    box-shadow: 0 0 0 0.25rem rgba(13, 110, 253, 0.5);
}

.form-actions {
    margin-top: 20px;
    padding-top: 20px;
    border-top: 1px solid #e0e0e0;
}

.points-summary-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 2px solid #e0e0e0;
}

.points-summary-header h3 {
    margin: 0;
    font-size: 24px;
    color: #333;
}

.points-summary-controls {
    margin-bottom: 20px;
    padding: 15px;
    background-color: #f8f9fa;
    border-radius: 8px;
}

.points-summary-controls label {
    margin-right: 10px;
    font-weight: 600;
}

.points-summary-layout {
    display: flex;
    gap: 30px;
    margin-top: 20px;
}

.points-summary-main {
    flex: 2;
    min-width: 0;
    overflow-x: auto;
}

.points-summary-sidebar {
    flex: 1;
    background-color: #f8f9fa;
    padding: 20px;
    border-radius: 8px;
    height: fit-content;
}

.points-total-display {
    background: linear-gradient(135deg, #007bff, #0056b3);
    color: white;
    padding: 20px;
    border-radius: 8px;
    text-align: center;
    margin-bottom: 20px;
}

.points-total-number {
    font-size: 36px;
    font-weight: bold;
    margin: 0;
}

.points-total-label {
    font-size: 14px;
    opacity: 0.9;
    margin: 5px 0 0 0;
}

.points-table {
    width: 100%;
    table-layout: fixed;
    border-collapse: collapse;
    background: white;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.points-table th:nth-child(1),
.points-table td.points-category {
    width: 28%;
}

.points-table th:nth-child(2),
.points-table td.points-details {
    width: 40%;
}

.points-table th:nth-child(3),
.points-table th:nth-child(4),
.points-table td.points-value,
.points-table td.points-value-2027 {
    width: 16%;
    text-align: right;
}

.points-table th {
    background-color: #f8f9fa;
    padding: 15px;
    text-align: left;
    font-weight: 600;
    color: #495057;
    border-bottom: 2px solid #dee2e6;
}

.points-table td {
    padding: 12px 15px;
    border-bottom: 1px solid #dee2e6;
}

.points-table tr:last-child td {
    border-bottom: none;
}

.points-category {
    font-weight: 600;
    color: #333;
}

.points-details {
    color: #6c757d;
    font-size: 14px;
}

.points-value {
    font-weight: bold;
    color: #28a745;
    text-align: right;
}

.points-warnings-title {
    font-size: 18px;
    font-weight: 600;
    color: #333;
    margin-bottom: 15px;
}

.points-warning {
    padding: 15px;
    margin-bottom: 10px;
    border-left: 4px solid #ffc107;
    background-color: #fff3cd;
    border-radius: 4px;
}

.points-warning.severity-high {
    border-left-color: #dc3545;
    background-color: #f8d7da;
}

.points-warning-icon {
    margin-right: 8px;
}

.points-info-text {
    font-size: 12px;
    color: #6c757d;
    line-height: 1.4;
    margin-top: 15px;
    padding: 10px;
    background-color: #e9ecef;
    border-radius: 4px;
}

.badge-status {
    padding: 5px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
}

.badge-status.draft { background-color: #6c757d; color: white; }
.badge-status.submitted { background-color: #007bff; color: white; }
.badge-status.invited { background-color: #28a745; color: white; }
.badge-status.nominated { background-color: #17a2b8; color: white; }
.badge-status.rejected { background-color: #dc3545; color: white; }
.badge-status.withdrawn { background-color: #6c757d; color: white; }

/* Occupation Autocomplete Styles */
.autocomplete-items {
    position: absolute;
    border: 1px solid #d4d4d4;
    border-bottom: none;
    border-top: none;
    z-index: 99;
    top: 100%;
    left: 0;
    right: 0;
    background-color: white;
    max-height: 200px;
    overflow-y: auto;
    display: none;
}

.autocomplete-item {
    padding: 10px;
    cursor: pointer;
    background-color: #fff;
    border-bottom: 1px solid #d4d4d4;
}

.autocomplete-item:hover {
    background-color: #e9e9e9;
}

.autocomplete-item.selected {
    background-color: #007bff;
    color: white;
}

.anzsco-loading {
    display: inline-block;
    width: 16px;
    height: 16px;
    border: 2px solid #f3f3f3;
    border-top: 2px solid #007bff;
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

.form-group {
    position: relative;
}

/* Workflow Section Styles - Compact Version */
.workflow-box {
    background: #f8f9fa;
    border: 1px solid #e0e0e0;
    border-radius: 6px;
    padding: 12px 15px;
    margin-bottom: 12px;
}

.workflow-box h5 {
    font-size: 13px;
    font-weight: 600;
    color: #333;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.workflow-box p {
    font-size: 13px;
    margin-bottom: 8px;
    line-height: 1.4;
}

.workflow-box.success {
    background: #d4edda;
    border-color: #28a745;
}

.workflow-box.warning {
    background: #fff3cd;
    border-color: #ffc107;
}

.workflow-box.danger {
    background: #f8d7da;
    border-color: #dc3545;
}

.workflow-box.info {
    background: #d1ecf1;
    border-color: #17a2b8;
}

.workflow-detail {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 6px;
    font-size: 12px;
}

.workflow-detail strong {
    min-width: 100px;
    font-size: 12px;
}

.workflow-actions {
    margin-top: 10px;
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.workflow-actions .btn {
    font-size: 12px;
    padding: 5px 12px;
}

.amendment-notes {
    background: white;
    border: 1px solid #e0e0e0;
    border-radius: 4px;
    padding: 10px;
    margin-top: 8px;
    font-size: 12px;
    line-height: 1.5;
}

.amendment-notes strong {
    font-size: 12px;
}

.workflow-timeline {
    margin-top: 20px;
}

.timeline-item {
    position: relative;
    padding-left: 40px;
    padding-bottom: 20px;
    border-left: 2px solid #e0e0e0;
}

.timeline-item:last-child {
    border-left-color: transparent;
    padding-bottom: 0;
}

.timeline-icon {
    position: absolute;
    left: -10px;
    top: 0;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: white;
    border: 2px solid #007bff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
}

.timeline-item.success .timeline-icon {
    border-color: #28a745;
    color: #28a745;
}

.timeline-item.warning .timeline-icon {
    border-color: #ffc107;
    color: #ffc107;
}

.timeline-item.danger .timeline-icon {
    border-color: #dc3545;
    color: #dc3545;
}

.timeline-content {
    background: white;
    border: 1px solid #e0e0e0;
    border-radius: 6px;
    padding: 12px;
}

.timeline-content h5 {
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 5px;
}

.timeline-content p {
    font-size: 13px;
    color: #666;
    margin-bottom: 5px;
}

.timeline-content small {
    font-size: 12px;
    color: #999;
}

/* Compose modal is light. Global .text-muted is forced white, so keep this popup readable. */
#eoi-compose-modal .text-muted,
#eoi-compose-modal #eoi-attachment-list .eoi-attachment-meta,
#eoi-compose-modal .eoi-attachment-meta {
    color: #6c757d !important;
}

.eoi-email-dropzone {
    border: 1px dashed #adb5bd;
    border-radius: 6px;
    background: #f8f9fa;
    padding: 16px;
    text-align: center;
    cursor: pointer;
}

.eoi-email-dropzone.is-dragover {
    border-color: #2f57ab;
    background: #eef3fb;
}

.eoi-email-dropzone-title {
    font-weight: 600;
    color: #343a40;
    margin-bottom: 4px;
}

.eoi-email-upload-input {
    display: none;
}

.eoi-email-upload-list {
    margin-top: 8px;
}

.eoi-email-upload-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    padding: 6px 0;
    border-bottom: 1px solid #e9ecef;
    color: #343a40;
}

.eoi-email-upload-item button {
    border: 0;
    background: transparent;
    color: #a32f1e;
    font-weight: 600;
    cursor: pointer;
}
</style>

@push('scripts')
<script src="{{ asset('js/clients/eoi-roi.js') }}?v={{ \App\Support\ClientDetailTabs::publicAssetVersion('js/clients/eoi-roi.js') }}"></script>
@endpush

