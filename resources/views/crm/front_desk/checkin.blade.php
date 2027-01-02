@extends('layouts.crm_client_detail')
@section('title', 'Front-Desk Check-In')

@section('content')
<style>
/* ── Wizard container ───────────────────────────────────── */
.fd-wizard-wrapper {
    max-width: 700px;
    margin: 0 auto;
    padding: 90px 15px 40px; /* 90px top clears the fixed 70px topbar */
}
.fd-card {
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 2px 12px rgba(0,0,0,.08);
    border: 1px solid #e8eaed;
    overflow: hidden;
}
.fd-card-header {
    background: linear-gradient(135deg, #1e3a5f 0%, #2d6a9f 100%);
    color: #fff;
    padding: 22px 28px;
}
.fd-card-header h4 {
    margin: 0;
    font-size: 1.2rem;
    font-weight: 600;
}
.fd-card-header p {
    margin: 4px 0 0;
    font-size: 0.85rem;
    opacity: .85;
}
.fd-card-body {
    padding: 28px;
}

/* ── Stepper ────────────────────────────────────────────── */
.fd-stepper {
    display: flex;
    align-items: center;
    margin-bottom: 28px;
    gap: 0;
}
.fd-step {
    display: flex;
    flex-direction: column;
    align-items: center;
    flex: 1;
    position: relative;
}
.fd-step:not(:last-child)::after {
    content: '';
    position: absolute;
    top: 14px;
    left: 55%;
    right: -45%;
    height: 2px;
    background: #dee2e6;
    z-index: 0;
}
.fd-step.done:not(:last-child)::after {
    background: #1e3a5f;
}
.fd-step-circle {
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: #dee2e6;
    color: #868e96;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: .8rem;
    position: relative;
    z-index: 1;
    transition: background .2s, color .2s;
}
.fd-step.done .fd-step-circle {
    background: #28a745;
    color: #fff;
}
.fd-step.active .fd-step-circle {
    background: #1e3a5f;
    color: #fff;
}
.fd-step-label {
    margin-top: 6px;
    font-size: .72rem;
    color: #868e96;
    text-align: center;
    white-space: nowrap;
}
.fd-step.active .fd-step-label { color: #1e3a5f; font-weight: 600; }
.fd-step.done  .fd-step-label { color: #28a745; }

/* ── Steps ──────────────────────────────────────────────── */
.fd-wizard-step { display: none; }
.fd-wizard-step.active { display: block; }

/* ── Match cards ────────────────────────────────────────── */
.fd-match-card {
    border: 2px solid #e8eaed;
    border-radius: 8px;
    padding: 14px 16px;
    cursor: pointer;
    transition: border-color .15s, background .15s;
    margin-bottom: 10px;
}
.fd-match-card:hover { border-color: #2d6a9f; background: #f0f6ff; }
.fd-match-card.selected { border-color: #1e3a5f; background: #e8f0fb; }
.fd-match-card .badge { font-size: .72rem; }

/* ── Confirm summary ────────────────────────────────────── */
.fd-summary-row {
    display: flex;
    gap: 8px;
    padding: 8px 0;
    border-bottom: 1px solid #f0f0f0;
    font-size: .9rem;
}
.fd-summary-row:last-child { border-bottom: none; }
.fd-summary-label { color: #6c757d; min-width: 130px; font-weight: 500; }
.fd-summary-value { color: #212529; font-weight: 600; }

/* ── Step titles & lead copy (WCAG-friendly contrast) ─────── */
.fd-wizard-wrapper .fd-step-title {
    color: #1a237e;
    font-weight: 700;
    letter-spacing: 0.03em;
}
.fd-wizard-wrapper .fd-lead-question {
    color: #212529;
    font-weight: 600;
    font-size: 1.05rem;
    line-height: 1.45;
}

/* ── Step 4: Yes / No — equal visual weight, always readable ─ */
.fd-appt-choices {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
}
.fd-choice-btn {
    flex: 1 1 220px;
    min-width: min(100%, 200px);
    padding: 14px 18px;
    font-weight: 600;
    font-size: 1rem;
    line-height: 1.35;
    border-radius: 10px;
    border: 2px solid;
    cursor: pointer;
    transition: background .15s ease, color .15s ease, border-color .15s ease, box-shadow .15s ease;
    text-align: center;
}
.fd-choice-btn:focus {
    outline: 3px solid rgba(25, 118, 210, 0.45);
    outline-offset: 2px;
}
.fd-choice-yes {
    background: #e3f2fd;
    border-color: #1976d2;
    color: #0d47a1;
}
.fd-choice-yes:hover {
    background: #bbdefb;
    border-color: #1565c0;
    color: #082c5a;
}
.fd-choice-yes.fd-choice--selected {
    background: #1565c0;
    border-color: #0d47a1;
    color: #fff;
    box-shadow: 0 3px 10px rgba(21, 101, 192, 0.35);
}
.fd-choice-yes.fd-choice--selected:hover {
    background: #0d47a1;
    color: #fff;
}
.fd-choice-no {
    background: #eceff1;
    border-color: #607d8b;
    color: #263238;
}
.fd-choice-no:hover {
    background: #cfd8dc;
    border-color: #546e7a;
    color: #1c2429;
}
.fd-choice-no.fd-choice--selected {
    background: #455a64;
    border-color: #37474f;
    color: #fff;
    box-shadow: 0 3px 10px rgba(69, 90, 100, 0.35);
}
.fd-choice-no.fd-choice--selected:hover {
    background: #37474f;
    color: #fff;
}

/* ── Primary actions in wizard (consistent, high contrast) ─ */
.fd-wizard-wrapper .fd-btn-action {
    background: #1565c0;
    border: 2px solid #0d47a1;
    color: #fff !important;
    font-weight: 600;
}
.fd-wizard-wrapper .fd-btn-action:hover:not(:disabled) {
    background: #0d47a1;
    border-color: #082c5a;
    color: #fff !important;
}
.fd-wizard-wrapper .fd-btn-action:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}
.fd-wizard-wrapper .fd-btn-confirm {
    background: #2e7d32;
    border: 2px solid #1b5e20;
    color: #fff !important;
    font-weight: 600;
}
.fd-wizard-wrapper .fd-btn-confirm:hover {
    background: #1b5e20;
    border-color: #145214;
    color: #fff !important;
}

.fd-wizard-wrapper .fd-btn-walkin {
    background: #fff;
    border: 2px solid #78909c;
    color: #37474f;
    font-weight: 600;
}
.fd-wizard-wrapper .fd-btn-walkin:hover {
    background: #eceff1;
    border-color: #546e7a;
    color: #263238;
}
.fd-wizard-wrapper .fd-btn-walkin.active {
    background: #fff8e1;
    border-color: #f9a825;
    color: #e65100;
    box-shadow: 0 0 0 2px rgba(249, 168, 37, 0.35);
}

/* ── Appointment cards ──────────────────────────────────── */
.fd-appt-card {
    border: 2px solid #e8eaed;
    border-radius: 8px;
    padding: 12px 16px;
    cursor: pointer;
    transition: border-color .15s, background .15s;
    margin-bottom: 8px;
}
.fd-appt-card:hover { border-color: #17a2b8; background: #f0fbff; }
.fd-appt-card.selected { border-color: #17a2b8; background: #d9f3fa; }

/* ── Success state ──────────────────────────────────────── */
.fd-success { text-align: center; padding: 40px 20px; }
.fd-success i { font-size: 3.5rem; color: #28a745; margin-bottom: 16px; }
.fd-success h5 { font-size: 1.4rem; font-weight: 700; color: #212529; margin-bottom: 8px; }
.fd-success p { color: #6c757d; }

/* ── Utilities ──────────────────────────────────────────── */
.fd-spinner { display: none; text-align: center; padding: 20px; }
.fd-alert-box { display: none; }
</style>

<div class="fd-wizard-wrapper">
    <div class="fd-card">
        <div class="fd-card-header">
            <h4>@icon('fa-clipboard-check', ['class' => 'mr-2'])Front-Desk Check-In</h4>
            <p>Record a client or walk-in arrival at {{ $officeName ?? 'the front desk' }}</p>
        </div>
        <div class="fd-card-body">

            {{-- Stepper --}}
            <div class="fd-stepper" id="fdStepper">
                <div class="fd-step active" data-step="1">
                    <div class="fd-step-circle">1</div>
                    <div class="fd-step-label">Contact</div>
                </div>
                <div class="fd-step" data-step="2">
                    <div class="fd-step-circle">2</div>
                    <div class="fd-step-label">Match</div>
                </div>
                <div class="fd-step" data-step="3">
                    <div class="fd-step-circle">3</div>
                    <div class="fd-step-label">Confirm</div>
                </div>
                <div class="fd-step" data-step="4">
                    <div class="fd-step-circle">4</div>
                    <div class="fd-step-label">Appointment</div>
                </div>
                <div class="fd-step" data-step="5">
                    <div class="fd-step-circle">5</div>
                    <div class="fd-step-label">Reason</div>
                </div>
            </div>

            <div class="fd-alert-box alert alert-danger" id="fdGlobalAlert" role="alert"></div>

            {{-- ── STEP 1: Phone + Email ─────────────────────────── --}}
            <div class="fd-wizard-step active" id="fdStep1">
                <h6 class="fd-step-title mb-3 text-uppercase small">Step 1 — Contact Details</h6>
                <div class="form-group">
                    <label for="fdPhone" class="font-weight-600">Phone <span class="text-danger">*</span></label>
                    <input type="tel" class="form-control form-control-lg" id="fdPhone" inputmode="numeric" pattern="[0-9]*" placeholder="e.g. 0412345678" maxlength="10" autocomplete="off">
                    <small class="form-text text-muted">Digits only — Australian 10-digit number (with or without the leading 0). No +, letters, or spaces.</small>
                    <div class="invalid-feedback" id="fdPhoneError"></div>
                </div>
                <div class="form-group">
                    <label for="fdEmail" class="font-weight-600">Email <span class="text-muted">(optional — narrows results)</span></label>
                    <input type="email" class="form-control" id="fdEmail" placeholder="e.g. john@example.com" autocomplete="off">
                </div>
                <div class="text-right">
                    <button type="button" class="btn btn-lg px-5 fd-btn-action" id="fdLookupBtn">
                        @icon('fa-search', ['class' => 'mr-2'])Look Up
                    </button>
                </div>
                <div class="fd-spinner mt-3" id="fdLookupSpinner">
                    <div class="spinner-border text-primary" role="status"><span class="sr-only">Searching…</span></div>
                    <p class="mt-2 text-muted">Searching CRM…</p>
                </div>
            </div>

            {{-- ── STEP 2: Match selection ───────────────────────── --}}
            <div class="fd-wizard-step" id="fdStep2">
                <h6 class="fd-step-title mb-1 text-uppercase small">Step 2 — Select Match</h6>
                <p class="text-muted small mb-3" id="fdMatchSubtitle"></p>
                <div id="fdMatchList"></div>

                <div class="border-top pt-3 mt-2">
                    <p class="text-muted small mb-2">Not in the list?</p>
                    <button type="button" class="btn btn-sm fd-btn-walkin" id="fdWalkInBtn">
                        @icon('fa-user-slash', ['class' => 'mr-1'])Continue as Walk-In (no CRM record)
                    </button>
                </div>

                <div class="text-right mt-4">
                    <button class="btn btn-light mr-2" id="fdStep2Back">@icon('fa-arrow-left', ['class' => 'mr-1'])Back</button>
                    <button type="button" class="btn fd-btn-action" id="fdStep2Next" disabled>
                        Confirm Selection @icon('fa-arrow-right', ['class' => 'ml-1'])
                    </button>
                </div>
            </div>

            {{-- ── STEP 2b: New client? (zero-match branch) ─────── --}}
            <div class="fd-wizard-step" id="fdStepNewClient">
                <h6 class="fd-step-title mb-2 text-uppercase small">Not Found in Our System</h6>
                <p class="fd-lead-question mb-4">Are you visiting as a new client today?</p>

                <div class="fd-appt-choices mb-4">
                    <button type="button" class="fd-choice-btn fd-choice-yes" id="fdNewClientYes">
                        @icon('fa-user-plus', ['class' => 'mr-2', 'aria-hidden' => 'true'])Yes — I'm a new client
                    </button>
                    <button type="button" class="fd-choice-btn fd-choice-no" id="fdNewClientNo">
                        @icon('fa-user-check', ['class' => 'mr-2', 'aria-hidden' => 'true'])No — I already have a file
                    </button>
                </div>

                <div class="text-right mt-2">
                    <button class="btn btn-light" id="fdStepNewClientBack">@icon('fa-arrow-left', ['class' => 'mr-1'])Back</button>
                </div>
            </div>

            {{-- ── STEP 2c: New lead form (Migration Client Enquiry fields) ── --}}
            <div class="fd-wizard-step" id="fdStepLeadForm">
                <h6 class="text-uppercase small text-muted mb-3">01 — Personal &amp; Contact Information</h6>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">First Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="fdLeadFirstName" maxlength="70" autocomplete="off" placeholder="Enter first name">
                            <div class="invalid-feedback" id="fdLeadFirstNameError"></div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Last Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="fdLeadLastName" maxlength="70" autocomplete="off" placeholder="Enter last name">
                            <div class="invalid-feedback" id="fdLeadLastNameError"></div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Phone / WhatsApp Number <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="fdLeadPhoneDisplay" readonly>
                            <div class="invalid-feedback" id="fdLeadPhoneError"></div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Email Address <span class="text-danger">*</span></label>
                            <input type="email" class="form-control" id="fdLeadEmailDisplay" maxlength="150" autocomplete="email" placeholder="e.g. john@example.com">
                            <div class="invalid-feedback" id="fdLeadEmailError"></div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Date of Birth <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="fdLeadDob">
                            <div class="invalid-feedback" id="fdLeadDobError"></div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Marital Status <span class="text-danger">*</span></label>
                            <select class="form-control" id="fdLeadMaritalStatus">
                                <option value="">Select</option>
                                @foreach (['Single','Married','De facto','Separated / Divorced','Widowed'] as $opt)
                                    <option value="{{ $opt }}">{{ $opt }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback" id="fdLeadMaritalStatusError"></div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Gender <span class="text-danger">*</span></label>
                            <select class="form-control" id="fdLeadGender">
                                <option value="">Select</option>
                                @foreach (['Male','Female','Other'] as $opt)
                                    <option value="{{ $opt }}">{{ $opt }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback" id="fdLeadGenderError"></div>
                        </div>
                    </div>
                </div>

                <hr class="my-3">
                <h6 class="text-uppercase small text-muted mb-3">02 — Location &amp; Visa Information</h6>

                <div class="row">
                    <div class="col-sm-12">
                        <div class="form-group">
                            <label class="font-weight-600">Address</label>
                            <div class="position-relative">
                                <input type="text" class="form-control" id="fdLeadAddress" maxlength="255" autocomplete="off" placeholder="Start typing to search address">
                                <div id="fdLeadAddressSuggestions" class="list-group position-absolute w-100 shadow-sm" style="z-index: 30; display:none; max-height: 240px; overflow:auto;"></div>
                            </div>
                            <input type="hidden" id="fdLeadAddressLine1">
                            <input type="hidden" id="fdLeadAddressLine2">
                            <input type="hidden" id="fdLeadAddressSuburb">
                            <input type="hidden" id="fdLeadAddressState">
                            <input type="hidden" id="fdLeadAddressPostcode">
                            <input type="hidden" id="fdLeadAddressCountry" value="Australia">
                            <input type="hidden" id="fdLeadAddressRegionalCode">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">City / State / Country</label>
                            <input type="text" class="form-control" id="fdLeadCity" maxlength="120" placeholder="e.g. Melbourne, VIC">
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Current Australian Visa (if applicable)</label>
                            <select class="form-control" id="fdLeadCurrentVisa">
                                <option value="">Select (optional)</option>
                                @foreach (\App\Support\LeadMigrateInviteChannels::currentVisaOptions() as $opt)
                                    <option value="{{ $opt }}">{{ $opt }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Current Visa Expiry Date</label>
                            <input type="date" class="form-control" id="fdLeadVisaExpiry">
                        </div>
                    </div>
                </div>

                <hr class="my-3">
                <h6 class="text-uppercase small text-muted mb-3">03 — Qualification</h6>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Highest Completed Qualification</label>
                            <select class="form-control" id="fdLeadQualification">
                                <option value="">Select (optional)</option>
                                @foreach (\App\Support\LeadMigrateInviteChannels::qualificationLevels() as $opt)
                                    <option value="{{ $opt }}">{{ \App\Support\LeadMigrateInviteChannels::qualificationLevelLabel($opt) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Stream</label>
                            <input type="text" class="form-control" id="fdLeadQualificationName" maxlength="255" autocomplete="off" placeholder="Enter stream">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Type</label>
                            <select class="form-control" id="fdLeadQualificationType">
                                <option value="">Select (optional)</option>
                                <option value="completed">Completed</option>
                                <option value="pursuing">Pursuing</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-6" id="fdLeadQualificationDateWrap" style="display:none;">
                        <div class="form-group">
                            <label class="font-weight-600" id="fdLeadQualificationDateLabel">Completed Date</label>
                            <input type="date" class="form-control" id="fdLeadQualificationDate">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Have you passed IELTS?</label>
                            <select class="form-control" id="fdLeadIeltsPassed">
                                <option value="">Select (optional)</option>
                                <option value="yes">Yes</option>
                                <option value="no">No</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-6" id="fdLeadIeltsScoreWrap" style="display:none;">
                        <div class="form-group">
                            <label class="font-weight-600">IELTS score</label>
                            <input type="number" class="form-control" id="fdLeadIeltsScore" min="0" max="9" step="0.5" placeholder="e.g. 7.0">
                            <div class="invalid-feedback" id="fdLeadIeltsScoreError"></div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Have you passed PTE?</label>
                            <select class="form-control" id="fdLeadPtePassed">
                                <option value="">Select (optional)</option>
                                <option value="yes">Yes</option>
                                <option value="no">No</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-6" id="fdLeadPteScoreWrap" style="display:none;">
                        <div class="form-group">
                            <label class="font-weight-600">PTE score</label>
                            <input type="number" class="form-control" id="fdLeadPteScore" min="10" max="90" step="1" placeholder="e.g. 65">
                            <div class="invalid-feedback" id="fdLeadPteScoreError"></div>
                        </div>
                    </div>
                </div>

                <hr class="my-3">
                <h6 class="text-uppercase small text-muted mb-3">04 — Work Experience</h6>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Current / Most Recent Occupation</label>
                            <input type="text" class="form-control" id="fdLeadOccupation" maxlength="130" placeholder="e.g. Chef, Accountant, Engineer">
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-sm-6">
                        <div class="form-group">
                            <label class="font-weight-600">Have you any job experience?</label>
                            <select class="form-control" id="fdLeadHasJobExperience">
                                <option value="">Select (optional)</option>
                                <option value="yes">Yes</option>
                                <option value="no">No</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-6" id="fdLeadJobYearsWrap" style="display:none;">
                        <div class="form-group">
                            <label class="font-weight-600">No of Years</label>
                            <input type="number" class="form-control" id="fdLeadJobYears" min="0" max="60" step="0.5" placeholder="e.g. 3">
                            <div class="invalid-feedback" id="fdLeadJobYearsError"></div>
                        </div>
                    </div>
                </div>

                <hr class="my-3">
                <h6 class="text-uppercase small text-muted mb-3">05 — Visit</h6>

                <div class="form-group">
                    <label class="font-weight-600">Reason for Visit <span class="text-danger">*</span></label>
                    <select class="form-control" id="fdLeadVisitReason">
                        <option value="">— Select reason —</option>
                        @foreach($visitReasons as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="invalid-feedback" id="fdLeadVisitReasonError"></div>
                </div>

                <div class="form-group">
                    <label class="font-weight-600">How did you hear about us? <span class="text-danger">*</span></label>
                    <select class="form-control" id="fdLeadSource">
                        <option value="">- Source -</option>
                        @foreach (\App\Services\LeadEnquiryProfileService::heardAboutOptions() as $opt)
                            <option value="{{ $opt }}">{{ $opt }}</option>
                        @endforeach
                    </select>
                    <div class="invalid-feedback" id="fdLeadSourceError"></div>
                </div>

                <div class="form-group" id="fdLeadVisitNotesGroup">
                    <label class="font-weight-600">
                        Notes
                        <span id="fdLeadNotesRequired" class="text-danger" style="display:none;">*</span>
                    </label>
                    <textarea class="form-control" id="fdLeadVisitNotes" rows="3" placeholder="Additional notes…" maxlength="2000"></textarea>
                    <div class="invalid-feedback" id="fdLeadVisitNotesError"></div>
                </div>

                <div class="text-right mt-4">
                    <button class="btn btn-light mr-2" id="fdStepLeadFormBack">@icon('fa-arrow-left', ['class' => 'mr-1'])Back</button>
                    <button type="button" class="btn btn-lg px-5 fd-btn-confirm" id="fdLeadSubmitBtn">
                        @icon('fa-paper-plane', ['class' => 'mr-2'])Submit Check-In
                    </button>
                </div>
                <div class="fd-spinner mt-3" id="fdLeadSubmitSpinner">
                    <div class="spinner-border text-success" role="status"><span class="sr-only">Saving…</span></div>
                    <p class="mt-2 text-muted">Creating record and saving check-in…</p>
                </div>
            </div>

            {{-- ── STEP 2d: Not a client — dead end ─────────────── --}}
            <div class="fd-wizard-step" id="fdStepNotClient">
                <div class="fd-success" style="padding: 30px 20px;">
                    @icon('fa-hand-paper', ['style' => 'font-size:3rem; color:#607d8b; margin-bottom:16px;'])
                    <h5 style="color:#212529;">Please speak with our receptionist</h5>
                    <p class="text-muted mb-4">Our front-desk team will be happy to help you locate your file.</p>
                    <button type="button" class="btn fd-btn-action" id="fdNotClientStartOver">
                        @icon('fa-redo', ['class' => 'mr-2'])Start Over
                    </button>
                </div>
            </div>

            {{-- ── STEP 3: Confirm details ───────────────────────── --}}
            <div class="fd-wizard-step" id="fdStep3">
                <h6 class="fd-step-title mb-3 text-uppercase small">Step 3 — Confirm Details</h6>
                <div id="fdConfirmSummary"></div>
                <div class="text-right mt-4">
                    <button class="btn btn-light mr-2" id="fdStep3Back">@icon('fa-arrow-left', ['class' => 'mr-1'])Back</button>
                    <button type="button" class="btn fd-btn-confirm" id="fdStep3Next">
                        Details Correct @icon('fa-check', ['class' => 'ml-1'])
                    </button>
                </div>
            </div>

            {{-- ── STEP 4: Has appointment? ──────────────────────── --}}
            <div class="fd-wizard-step" id="fdStep4">
                <h6 class="fd-step-title mb-3 text-uppercase small">Step 4 — Appointment</h6>
                <p class="fd-lead-question mb-4">Does the visitor have a scheduled appointment today?</p>

                <div class="fd-appt-choices mb-4">
                    <button type="button" class="fd-choice-btn fd-choice-yes" id="fdHasApptYes">
                        @icon('fa-calendar-check', ['class' => 'mr-2', 'aria-hidden' => 'true'])Yes, has appointment
                    </button>
                    <button type="button" class="fd-choice-btn fd-choice-no" id="fdHasApptNo">
                        @icon('fa-calendar-times', ['class' => 'mr-2', 'aria-hidden' => 'true'])No appointment
                    </button>
                </div>

                {{-- Appointment list (shown when Yes) --}}
                <div id="fdApptSection" style="display:none;">
                    <div class="fd-spinner" id="fdApptSpinner">
                        <div class="spinner-border text-info" role="status"><span class="sr-only">Loading…</span></div>
                    </div>
                    <div id="fdApptList"></div>
                    <p class="text-muted small mt-2" id="fdApptNoneMsg" style="display:none;">
                        No appointments found for this visitor today. You can still continue.
                    </p>
                </div>

                <div class="text-right mt-4">
                    <button class="btn btn-light mr-2" id="fdStep4Back">@icon('fa-arrow-left', ['class' => 'mr-1'])Back</button>
                    <button type="button" class="btn fd-btn-action" id="fdStep4Next" disabled>
                        Continue @icon('fa-arrow-right', ['class' => 'ml-1'])
                    </button>
                </div>
            </div>

            {{-- ── STEP 5: Reason ────────────────────────────────── --}}
            <div class="fd-wizard-step" id="fdStep5">
                <h6 class="fd-step-title mb-3 text-uppercase small">Step 5 — Visit Reason</h6>

                <div class="form-group">
                    <label class="font-weight-600">Reason for Visit <span class="text-muted">(optional)</span></label>
                    <select class="form-control" id="fdVisitReason">
                        <option value="">— Select reason —</option>
                        @foreach($visitReasons as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group" id="fdVisitNotesGroup">
                    <label class="font-weight-600">
                        Notes
                        <span id="fdNotesRequired" class="text-danger" style="display:none;">*</span>
                    </label>
                    <textarea class="form-control" id="fdVisitNotes" rows="3" placeholder="Additional notes…" maxlength="2000"></textarea>
                    <div class="invalid-feedback" id="fdVisitNotesError"></div>
                </div>

                <div class="text-right mt-4">
                    <button class="btn btn-light mr-2" id="fdStep5Back">@icon('fa-arrow-left', ['class' => 'mr-1'])Back</button>
                    <button type="button" class="btn btn-lg px-5 fd-btn-confirm" id="fdSubmitBtn">
                        @icon('fa-paper-plane', ['class' => 'mr-2'])Submit Check-In
                    </button>
                </div>
                <div class="fd-spinner mt-3" id="fdSubmitSpinner">
                    <div class="spinner-border text-success" role="status"><span class="sr-only">Saving…</span></div>
                    <p class="mt-2 text-muted">Saving check-in…</p>
                </div>
            </div>

            {{-- ── SUCCESS ───────────────────────────────────────── --}}
            <div class="fd-wizard-step" id="fdStepSuccess">
                <div class="fd-success">
                    @icon('fa-check-circle')
                    <h5>Check-In Recorded!</h5>
                    <p id="fdSuccessMsg" class="mb-4"></p>
                    <button type="button" class="btn fd-btn-action" id="fdStartOver">
                        @icon('fa-redo', ['class' => 'mr-2'])New Check-In
                    </button>
                    <a href="{{ route('officevisits.waiting') }}" class="btn btn-outline-secondary ml-2">
                        @icon('fa-list', ['class' => 'mr-2'])Office Visits
                    </a>
                </div>
            </div>

        </div>{{-- /fd-card-body --}}
    </div>{{-- /fd-card --}}
</div>

<script>
(function () {
    'use strict';

    var CSRF  = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var BASE  = '{{ url("/front-desk/checkin") }}';
    var ADDRESS_BASE = '{{ url("/office-check-in") }}';

    /* ── State ──────────────────────────────────────────────── */
    var state = {
        phone:            '',
        phoneNormalized:  '',
        email:            '',
        adminId:          null,   // matched admin id (or null = walk-in)
        adminType:        null,   // 'client' | 'lead' | null
        adminName:        '',
        adminEmail:       '',
        adminPhone:       '',
        appointmentId:    null,
        claimedAppointment: false,
        visitReason:      '',
        visitNotes:       '',
        currentStep:      1,
        path:             null,   // null | 'existing_match' | 'new_lead' | 'not_client'
    };

    /* ── DOM helpers ────────────────────────────────────────── */
    function $(sel) { return document.querySelector(sel); }
    // Always set an explicit 'block' so CSS-class-hidden elements (e.g. .fd-spinner) are shown.
    function show(el, display) { if (el) el.style.display = display || 'block'; }
    function hide(el) { if (el) el.style.display = 'none'; }
    function showAlert(msg) {
        var el = $('#fdGlobalAlert');
        el.textContent = msg;
        el.style.display = 'block';
        el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    function hideAlert() { $('#fdGlobalAlert').style.display = 'none'; }

    /* ── Stepper ────────────────────────────────────────────── */
    var OFF_PATH_STEPS = ['new-client', 'lead-form', 'not-client'];

    function setStep(n) {
        state.currentStep = n;
        // Activate wizard panel
        document.querySelectorAll('.fd-wizard-step').forEach(function (el) {
            el.classList.remove('active');
        });
        var panelMap = {
            'success':    '#fdStepSuccess',
            'new-client': '#fdStepNewClient',
            'lead-form':  '#fdStepLeadForm',
            'not-client': '#fdStepNotClient',
        };
        var panel = panelMap[n] || ('#fdStep' + n);
        var el = document.querySelector(panel);
        if (el) el.classList.add('active');

        // Hide stepper for off-path panels; show for main numbered steps
        var stepper = document.getElementById('fdStepper');
        if (stepper) {
            stepper.style.display = (OFF_PATH_STEPS.indexOf(n) !== -1) ? 'none' : '';
        }

        // Update stepper circles
        document.querySelectorAll('.fd-step').forEach(function (step) {
            var sn = parseInt(step.getAttribute('data-step'), 10);
            step.classList.remove('active', 'done');
            if (typeof n === 'number') {
                if (sn < n)  step.classList.add('done');
                if (sn === n) step.classList.add('active');
            }
        });
        hideAlert();
    }

    /* ── AJAX helper ────────────────────────────────────────── */
    function post(url, data) {
        return fetch(url, {
            method:  'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': CSRF,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(data),
        }).then(function (r) {
            return r.text().then(function (text) {
                var j = {};
                try {
                    j = text ? JSON.parse(text) : {};
                } catch (e) {
                    return Promise.reject(new Error('Invalid server response.'));
                }
                if (!r.ok) {
                    var msg = j.message || j.error;
                    if (!msg && j.errors) {
                        msg = Object.values(j.errors).flat().join(' ');
                    }
                    if (!msg) {
                        msg = 'Request failed (' + r.status + ').';
                    }
                    var err = new Error(msg);
                    err.payload = j;
                    err.status = r.status;
                    return Promise.reject(err);
                }
                return j;
            });
        });
    }

    /* ── Step 1: Lookup ─────────────────────────────────────── */
    function digitsOnlyPhone(value) {
        return String(value || '').replace(/\D/g, '').slice(0, 10);
    }
    function sanitizeFdPhoneInput() {
        var el = $('#fdPhone');
        var cleaned = digitsOnlyPhone(el.value);
        if (el.value !== cleaned) {
            el.value = cleaned;
        }
    }
    $('#fdPhone').addEventListener('input', sanitizeFdPhoneInput);
    $('#fdPhone').addEventListener('paste', function () {
        setTimeout(sanitizeFdPhoneInput, 0);
    });

    $('#fdLookupBtn').addEventListener('click', function () {
        sanitizeFdPhoneInput();
        var phone = $('#fdPhone').value.trim();
        if (!phone || phone.length < 6) {
            $('#fdPhone').classList.add('is-invalid');
            $('#fdPhoneError').textContent = 'Please enter a valid phone number.';
            return;
        }
        $('#fdPhone').classList.remove('is-invalid');
        state.phone = phone;
        state.email = $('#fdEmail').value.trim();

        show($('#fdLookupSpinner'));
        $('#fdLookupBtn').disabled = true;

        post(BASE + '/lookup', { phone: phone, email: state.email })
            .then(function (data) {
                hide($('#fdLookupSpinner'));
                $('#fdLookupBtn').disabled = false;

                if (data.error) { showAlert(data.error); return; }

                state.phoneNormalized = data.phone_normalized || '';
                // renderMatches calls setStep itself (either 2 or 'new-client')
                renderMatches(data.matches || []);
            })
            .catch(function (err) {
                hide($('#fdLookupSpinner'));
                $('#fdLookupBtn').disabled = false;
                showAlert(err && err.message ? err.message : 'Network error — please try again.');
            });
    });

    $('#fdPhone').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') $('#fdLookupBtn').click();
    });

    /* ── Step 2: Render matches ─────────────────────────────── */
    // NOTE: this function is responsible for calling setStep — the lookup
    // handler must NOT call setStep(2) after this, as the zero-match branch
    // routes to 'new-client' and an unconditional setStep(2) would override it.
    function renderMatches(matches) {
        var container = $('#fdMatchList');
        container.innerHTML = '';

        var subtitle = $('#fdMatchSubtitle');
        if (matches.length === 0) {
            // No CRM record — ask if they are a new client (off-path panel)
            setStep('new-client');
            return;
        }
        subtitle.textContent = matches.length + ' record' + (matches.length > 1 ? 's' : '') + ' found — select one or continue as walk-in.';

        matches.forEach(function (m) {
            var div = document.createElement('div');
            div.className = 'fd-match-card';
            div.setAttribute('data-id', m.id);
            div.setAttribute('data-type', m.type);
            div.setAttribute('data-name', m.name || '');
            div.setAttribute('data-email', m.email || '');
            div.setAttribute('data-phone', m.phone || '');

            var badge = m.type === 'client'
                ? '<span class="badge badge-success">Client</span>'
                : '<span class="badge badge-warning">Lead</span>';

            div.innerHTML = '<div class="d-flex justify-content-between align-items-start">' +
                '<div>' +
                    '<strong>' + escHtml(m.name || 'Unknown') + '</strong> ' + badge +
                    (m.is_company && m.company_name ? '<span class="text-muted small ml-1">(' + escHtml(m.company_name) + ')</span>' : '') +
                    '<br><small class="text-muted">' + escHtml(m.email || '—') + ' &bull; ' + escHtml(m.phone || '—') + '</small>' +
                '</div>' +
                '<span data-checkmark style="display:none;">' + crmI('fas fa-check-circle', { class: 'text-primary mt-1' }) + '</span>' +
                '</div>';

            div.addEventListener('click', function () {
                document.querySelectorAll('.fd-match-card').forEach(function (c) {
                    c.classList.remove('selected');
                    c.querySelector('[data-checkmark]').style.display = 'none';
                });
                div.classList.add('selected');
                div.querySelector('[data-checkmark]').style.display = '';
                state.adminId    = parseInt(m.id, 10);
                state.adminType  = m.type;
                state.adminName  = m.name || '';
                state.adminEmail = m.email || '';
                state.adminPhone = m.phone || '';
                state.path = 'existing_match';
                $('#fdStep2Next').disabled = false;
                $('#fdWalkInBtn').classList.remove('active');
            });

            container.appendChild(div);
        });

        if (typeof refreshLucideIcons === 'function') {
            refreshLucideIcons(container);
        }

        setStep(2);
    }

    /* Walk-in selection (when matches exist but visitor is not listed) */
    $('#fdWalkInBtn').addEventListener('click', function () {
        document.querySelectorAll('.fd-match-card').forEach(function (c) {
            c.classList.remove('selected');
            c.querySelector('[data-checkmark]').style.display = 'none';
        });
        state.adminId   = null;
        state.adminType = null;
        state.adminName = 'Walk-in';
        state.adminEmail = '';
        state.adminPhone = '';
        state.path = 'existing_match';
        $('#fdWalkInBtn').classList.toggle('active');
        $('#fdStep2Next').disabled = false;
    });

    $('#fdStep2Next').addEventListener('click', function () { buildConfirm(); setStep(3); });
    $('#fdStep2Back').addEventListener('click', function () { setStep(1); });

    /* ── Step 2b: New client? ───────────────────────────────── */
    $('#fdNewClientYes').addEventListener('click', function () {
        state.path = 'new_lead';
        // Pre-fill phone (read-only) and email from step-1 state
        $('#fdLeadPhoneDisplay').value = state.phone;
        // Clear any previous lead-form values and validation state
        $('#fdLeadFirstName').value          = '';
        $('#fdLeadLastName').value           = '';
        $('#fdLeadEmailDisplay').value       = state.email || '';
        $('#fdLeadDob').value                = '';
        $('#fdLeadMaritalStatus').value      = '';
        $('#fdLeadGender').value             = '';
        $('#fdLeadAddress').value            = '';
        $('#fdLeadCity').value               = '';
        $('#fdLeadCurrentVisa').value        = '';
        $('#fdLeadVisaExpiry').value         = '';
        $('#fdLeadQualification').value      = '';
        $('#fdLeadQualificationName').value  = '';
        $('#fdLeadQualificationType').value  = '';
        $('#fdLeadQualificationDate').value  = '';
        $('#fdLeadQualificationDateLabel').textContent = 'Completed Date';
        $('#fdLeadOccupation').value         = '';
        $('#fdLeadHasJobExperience').value   = '';
        $('#fdLeadJobYears').value           = '';
        $('#fdLeadIeltsPassed').value        = '';
        $('#fdLeadIeltsScore').value         = '';
        $('#fdLeadPtePassed').value          = '';
        $('#fdLeadPteScore').value           = '';
        hide($('#fdLeadQualificationDateWrap'));
        hide($('#fdLeadJobYearsWrap'));
        hide($('#fdLeadIeltsScoreWrap'));
        hide($('#fdLeadPteScoreWrap'));
        $('#fdLeadVisitReason').value        = '';
        $('#fdLeadSource').value             = '';
        $('#fdLeadVisitNotes').value         = '';
        ['fdLeadFirstName','fdLeadLastName','fdLeadPhoneDisplay','fdLeadEmailDisplay','fdLeadDob','fdLeadMaritalStatus','fdLeadGender','fdLeadJobYears','fdLeadIeltsScore','fdLeadPteScore','fdLeadVisitReason','fdLeadSource','fdLeadVisitNotes'].forEach(function (id) {
            $('#' + id).classList.remove('is-invalid');
        });
        ['fdLeadFirstNameError','fdLeadLastNameError','fdLeadPhoneError','fdLeadEmailError','fdLeadDobError','fdLeadMaritalStatusError','fdLeadGenderError','fdLeadJobYearsError','fdLeadIeltsScoreError','fdLeadPteScoreError','fdLeadVisitReasonError','fdLeadSourceError','fdLeadVisitNotesError'].forEach(function (id) {
            $('#' + id).textContent = '';
        });
        hide($('#fdLeadNotesRequired'));
        setStep('lead-form');
    });

    $('#fdLeadQualificationType').addEventListener('change', function () {
        if (this.value === 'completed' || this.value === 'pursuing') {
            show($('#fdLeadQualificationDateWrap'));
            $('#fdLeadQualificationDateLabel').textContent = this.value === 'pursuing'
                ? 'Completion Date'
                : 'Completed Date';
        } else {
            hide($('#fdLeadQualificationDateWrap'));
            $('#fdLeadQualificationDate').value = '';
            $('#fdLeadQualificationDateLabel').textContent = 'Completed Date';
        }
    });
    $('#fdLeadHasJobExperience').addEventListener('change', function () {
        if (this.value === 'yes') {
            show($('#fdLeadJobYearsWrap'));
        } else {
            hide($('#fdLeadJobYearsWrap'));
            $('#fdLeadJobYears').value = '';
            $('#fdLeadJobYears').classList.remove('is-invalid');
            $('#fdLeadJobYearsError').textContent = '';
        }
    });
    $('#fdLeadIeltsPassed').addEventListener('change', function () {
        if (this.value === 'yes') {
            show($('#fdLeadIeltsScoreWrap'));
        } else {
            hide($('#fdLeadIeltsScoreWrap'));
            $('#fdLeadIeltsScore').value = '';
            $('#fdLeadIeltsScore').classList.remove('is-invalid');
            $('#fdLeadIeltsScoreError').textContent = '';
        }
    });
    $('#fdLeadPtePassed').addEventListener('change', function () {
        if (this.value === 'yes') {
            show($('#fdLeadPteScoreWrap'));
        } else {
            hide($('#fdLeadPteScoreWrap'));
            $('#fdLeadPteScore').value = '';
            $('#fdLeadPteScore').classList.remove('is-invalid');
            $('#fdLeadPteScoreError').textContent = '';
        }
    });

    $('#fdNewClientNo').addEventListener('click', function () {
        state.path = 'not_client';
        setStep('not-client');
    });

    $('#fdStepNewClientBack').addEventListener('click', function () {
        state.path = null;
        setStep(1);
    });

    /* ── Step 2c: Lead form ─────────────────────────────────── */
    $('#fdLeadVisitReason').addEventListener('change', function () {
        var isOther = this.value === 'other';
        if (isOther) {
            show($('#fdLeadNotesRequired'));
        } else {
            hide($('#fdLeadNotesRequired'));
            $('#fdLeadVisitNotes').classList.remove('is-invalid');
            $('#fdLeadVisitNotesError').textContent = '';
        }
    });

    $('#fdStepLeadFormBack').addEventListener('click', function () {
        setStep('new-client');
    });

    var fdAddressTimer = null;
    function clearFdStructuredAddress() {
        ['fdLeadAddressLine1','fdLeadAddressLine2','fdLeadAddressSuburb','fdLeadAddressState','fdLeadAddressPostcode','fdLeadAddressRegionalCode'].forEach(function (id) {
            if ($('#' + id)) $('#' + id).value = '';
        });
        if ($('#fdLeadAddressCountry')) $('#fdLeadAddressCountry').value = 'Australia';
        var box = $('#fdLeadAddressSuggestions');
        if (box) { box.innerHTML = ''; box.style.display = 'none'; }
    }
    function setFdStructuredAddress(fields) {
        $('#fdLeadAddressLine1').value = fields.address_line_1 || '';
        $('#fdLeadAddressLine2').value = fields.address_line_2 || '';
        $('#fdLeadAddressSuburb').value = fields.suburb || '';
        $('#fdLeadAddressState').value = fields.state || '';
        $('#fdLeadAddressPostcode').value = fields.zip || '';
        $('#fdLeadAddressCountry').value = fields.country || 'Australia';
        $('#fdLeadAddressRegionalCode').value = fields.regional_code || '';
        var cityBits = [fields.suburb, fields.state, fields.country && fields.country !== 'Australia' ? fields.country : null].filter(Boolean);
        if (cityBits.length) $('#fdLeadCity').value = cityBits.join(', ');
        if (fields.address) $('#fdLeadAddress').value = fields.address;
    }
    function parseFdPlaceComponents(result) {
        var components = (result && result.address_components) || [];
        var unitNumber = '', streetNumber = '', streetName = '', establishment = '';
        var suburb = '', state = '', postcode = '', country = 'Australia';
        components.forEach(function (component) {
            var types = component.types || [];
            if (types.indexOf('subpremise') !== -1) unitNumber = component.long_name || '';
            if (types.indexOf('street_number') !== -1) streetNumber = component.long_name || '';
            if (types.indexOf('route') !== -1) streetName = component.long_name || '';
            if (types.indexOf('establishment') !== -1 || types.indexOf('point_of_interest') !== -1 || types.indexOf('airport') !== -1) {
                establishment = component.long_name || '';
            }
            if (types.indexOf('locality') !== -1 || types.indexOf('sublocality') !== -1) suburb = component.long_name || '';
            if (types.indexOf('administrative_area_level_1') !== -1) state = component.short_name || component.long_name || '';
            if (types.indexOf('postal_code') !== -1) postcode = component.long_name || '';
            if (!postcode && types.indexOf('postal_code_prefix') !== -1) postcode = component.long_name || '';
            if (types.indexOf('country') !== -1) country = component.long_name || 'Australia';
        });
        var line1 = '';
        if (unitNumber && streetNumber && streetName) line1 = unitNumber + '/' + streetNumber + ' ' + streetName;
        else if (streetNumber && streetName) line1 = streetNumber + ' ' + streetName;
        else if (unitNumber && streetName) line1 = unitNumber + '/' + streetName;
        else if (streetName) line1 = streetName;
        else if (establishment) line1 = establishment;
        if (!line1 && result && result.formatted_address) line1 = String(result.formatted_address).split(',')[0].trim();
        var display = [line1, suburb, state, postcode, country !== 'Australia' ? country : null].filter(Boolean).join(', ');
        return {
            address: display || (result && result.formatted_address) || '',
            address_line_1: line1 || null,
            address_line_2: null,
            suburb: suburb || null,
            state: state || null,
            zip: postcode || null,
            country: country || 'Australia',
            regional_code: null
        };
    }
    function renderFdAddressSuggestions(predictions) {
        var box = $('#fdLeadAddressSuggestions');
        if (!box) return;
        box.innerHTML = '';
        if (!predictions || !predictions.length) {
            box.style.display = 'none';
            return;
        }
        predictions.slice(0, 5).forEach(function (prediction) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'list-group-item list-group-item-action';
            btn.textContent = prediction.description || '';
            btn.addEventListener('click', function () {
                box.style.display = 'none';
                $('#fdLeadAddress').value = prediction.description || '';
                post(ADDRESS_BASE + '/place-details', {
                    place_id: prediction.place_id,
                    description: prediction.description || ''
                }).then(function (data) {
                    setFdStructuredAddress(parseFdPlaceComponents((data && data.result) || {}));
                }).catch(function () { /* keep typed address */ });
            });
            box.appendChild(btn);
        });
        box.style.display = 'block';
    }
    if ($('#fdLeadAddress')) {
        $('#fdLeadAddress').addEventListener('input', function () {
            clearFdStructuredAddress();
            var q = this.value.trim();
            if (fdAddressTimer) clearTimeout(fdAddressTimer);
            if (q.length < 2) {
                renderFdAddressSuggestions([]);
                return;
            }
            fdAddressTimer = setTimeout(function () {
                post(ADDRESS_BASE + '/search-address', { query: q }).then(function (data) {
                    renderFdAddressSuggestions((data && data.predictions) || []);
                }).catch(function () {
                    renderFdAddressSuggestions([]);
                });
            }, 280);
        });
        document.addEventListener('click', function (e) {
            var box = $('#fdLeadAddressSuggestions');
            var input = $('#fdLeadAddress');
            if (!box || !input) return;
            if (e.target !== input && !box.contains(e.target)) {
                renderFdAddressSuggestions([]);
            }
        });
    }

    $('#fdLeadSubmitBtn').addEventListener('click', function () {
        var firstName = $('#fdLeadFirstName').value.trim();
        var lastName  = $('#fdLeadLastName').value.trim();
        var email     = $('#fdLeadEmailDisplay').value.trim();
        var dob       = $('#fdLeadDob').value;
        var marital   = $('#fdLeadMaritalStatus').value;
        var gender    = $('#fdLeadGender').value;
        var reason    = $('#fdLeadVisitReason').value;
        var source    = $('#fdLeadSource').value;
        var notes     = $('#fdLeadVisitNotes').value.trim();
        var valid     = true;

        function requireField(inputId, errorId, message, value) {
            if (!value) {
                $('#' + inputId).classList.add('is-invalid');
                $('#' + errorId).textContent = message;
                valid = false;
            } else {
                $('#' + inputId).classList.remove('is-invalid');
                $('#' + errorId).textContent = '';
            }
        }

        requireField('fdLeadFirstName', 'fdLeadFirstNameError', 'First name is required.', firstName);
        requireField('fdLeadLastName', 'fdLeadLastNameError', 'Last name is required.', lastName);
        requireField('fdLeadPhoneDisplay', 'fdLeadPhoneError', 'Phone is required.', state.phone);
        requireField('fdLeadEmailDisplay', 'fdLeadEmailError', 'Email is required.', email);
        requireField('fdLeadDob', 'fdLeadDobError', 'Date of birth is required.', dob);
        requireField('fdLeadMaritalStatus', 'fdLeadMaritalStatusError', 'Marital status is required.', marital);
        requireField('fdLeadGender', 'fdLeadGenderError', 'Gender is required.', gender);
        requireField('fdLeadVisitReason', 'fdLeadVisitReasonError', 'Please select a reason for the visit.', reason);
        requireField('fdLeadSource', 'fdLeadSourceError', 'Please tell us how you heard about us.', source);

        var hasJobExp = $('#fdLeadHasJobExperience').value;
        var jobYears = $('#fdLeadJobYears').value.trim();
        var ieltsPassed = $('#fdLeadIeltsPassed').value;
        var ptePassed = $('#fdLeadPtePassed').value;
        var ieltsScore = $('#fdLeadIeltsScore').value.trim();
        var pteScore = $('#fdLeadPteScore').value.trim();
        if (hasJobExp === 'yes') {
            requireField('fdLeadJobYears', 'fdLeadJobYearsError', 'Please enter number of years.', jobYears);
        } else {
            $('#fdLeadJobYears').classList.remove('is-invalid');
            $('#fdLeadJobYearsError').textContent = '';
        }
        if (ieltsPassed === 'yes') {
            requireField('fdLeadIeltsScore', 'fdLeadIeltsScoreError', 'Please enter the IELTS score.', ieltsScore);
        } else {
            $('#fdLeadIeltsScore').classList.remove('is-invalid');
            $('#fdLeadIeltsScoreError').textContent = '';
        }
        if (ptePassed === 'yes') {
            requireField('fdLeadPteScore', 'fdLeadPteScoreError', 'Please enter the PTE score.', pteScore);
        } else {
            $('#fdLeadPteScore').classList.remove('is-invalid');
            $('#fdLeadPteScoreError').textContent = '';
        }

        if (reason === 'other' && !notes) {
            $('#fdLeadVisitNotes').classList.add('is-invalid');
            $('#fdLeadVisitNotesError').textContent = 'Notes are required when selecting "Other".';
            valid = false;
        } else {
            $('#fdLeadVisitNotes').classList.remove('is-invalid');
        }

        if (!valid) { return; }

        state.email = email;
        show($('#fdLeadSubmitSpinner'));
        $('#fdLeadSubmitBtn').disabled = true;

        post(BASE + '/create-lead', {
            first_name:   firstName,
            last_name:    lastName,
            phone:        state.phone,
            email:        email,
            dob:          dob,
            marital_status: marital,
            gender:       gender,
            address:      $('#fdLeadAddress').value.trim() || null,
            city:         $('#fdLeadCity').value.trim() || null,
            address_line_1: $('#fdLeadAddressLine1').value.trim() || null,
            address_line_2: $('#fdLeadAddressLine2').value.trim() || null,
            address_suburb: $('#fdLeadAddressSuburb').value.trim() || null,
            address_state: $('#fdLeadAddressState').value.trim() || null,
            address_postcode: $('#fdLeadAddressPostcode').value.trim() || null,
            address_country: $('#fdLeadAddressCountry').value.trim() || null,
            address_regional_code: $('#fdLeadAddressRegionalCode').value.trim() || null,
            current_visa: $('#fdLeadCurrentVisa').value || null,
            visa_expiry:  $('#fdLeadVisaExpiry').value || null,
            qualification: $('#fdLeadQualification').value || null,
            qualification_name: $('#fdLeadQualificationName').value.trim() || null,
            qualification_type: $('#fdLeadQualificationType').value || null,
            qualification_date: ($('#fdLeadQualificationType').value === 'completed' || $('#fdLeadQualificationType').value === 'pursuing')
                ? ($('#fdLeadQualificationDate').value || null)
                : null,
            occupation:   $('#fdLeadOccupation').value.trim() || null,
            has_job_experience: hasJobExp || null,
            job_experience_years: hasJobExp === 'yes' ? (jobYears || null) : null,
            ielts_passed: ieltsPassed || null,
            ielts_score:  ieltsPassed === 'yes' ? (ieltsScore || null) : null,
            pte_passed:   ptePassed || null,
            pte_score:    ptePassed === 'yes' ? (pteScore || null) : null,
            visit_reason: reason || null,
            visit_notes:  notes  || null,
            source:       source,
        }).then(function (data) {
            hide($('#fdLeadSubmitSpinner'));
            $('#fdLeadSubmitBtn').disabled = false;

            if (data.success) {
                var msg = 'Check-in #' + data.check_in_id + ' saved for ' + (data.lead_name || 'new lead') + '.';
                if (data.notified_staff) {
                    msg += ' Notification sent to ' + data.notified_staff + '.';
                }
                $('#fdSuccessMsg').textContent = msg;
                setStep('success');
            } else {
                showAlert(data.message || 'Could not save check-in. Please try again.');
            }
        }).catch(function (err) {
            hide($('#fdLeadSubmitSpinner'));
            $('#fdLeadSubmitBtn').disabled = false;
            showAlert(err && err.message ? err.message : 'Network error — please try again.');
        });
    });

    /* ── Step 2d: Not a client — dead end ───────────────────── */
    $('#fdNotClientStartOver').addEventListener('click', function () { resetWizard(); });

    /* ── Step 3: Confirm ────────────────────────────────────── */
    function buildConfirm() {
        var rows = [
            ['Phone entered', state.phone],
            ['Email entered', state.email || '—'],
        ];
        if (state.adminId) {
            rows.push(['CRM Match', state.adminName + ' (' + state.adminType + ')']);
            rows.push(['CRM Email', state.adminEmail || '—']);
            rows.push(['CRM Phone', state.adminPhone || '—']);
        } else {
            rows.push(['CRM Match', 'Walk-in (no record)']);
        }

        var html = rows.map(function (r) {
            return '<div class="fd-summary-row">' +
                '<span class="fd-summary-label">' + escHtml(r[0]) + '</span>' +
                '<span class="fd-summary-value">' + escHtml(r[1]) + '</span>' +
                '</div>';
        }).join('');

        $('#fdConfirmSummary').innerHTML = html;
    }

    $('#fdStep3Next').addEventListener('click', function () { setStep(4); loadAppointmentSection(); });
    $('#fdStep3Back').addEventListener('click', function () { setStep(2); });

    /* ── Step 4: Appointment ────────────────────────────────── */
    function loadAppointmentSection() {
        // Reset
        hide($('#fdApptSection'));
        $('#fdStep4Next').disabled = true;
        document.querySelectorAll('.fd-appt-card').forEach(function(c){ c.remove(); });
        $('#fdHasApptYes').classList.remove('fd-choice--selected');
        $('#fdHasApptNo').classList.remove('fd-choice--selected');
        state.appointmentId = null;
        state.claimedAppointment = false;
    }

    $('#fdHasApptYes').addEventListener('click', function () {
        $('#fdHasApptYes').classList.add('fd-choice--selected');
        $('#fdHasApptNo').classList.remove('fd-choice--selected');
        state.claimedAppointment = true;

        show($('#fdApptSection'), 'block');

        if (!state.adminId) {
            $('#fdApptList').innerHTML =
                '<p class="text-muted">' + crmI('fas fa-info-circle', { class: 'mr-1' }) +
                'Walk-in visitor — no CRM record to match an appointment against. ' +
                'The visit will still be recorded.</p>';
            if (typeof refreshLucideIcons === 'function') {
                refreshLucideIcons($('#fdApptList'));
            }
            hide($('#fdApptSpinner'));
            hide($('#fdApptNoneMsg'));
            $('#fdStep4Next').disabled = false;
            return;
        }

        show($('#fdApptSpinner'), 'block');
        hide($('#fdApptNoneMsg'));
        $('#fdApptList').innerHTML = '';

        post(BASE + '/appointments', { admin_id: state.adminId })
            .then(function (data) {
                hide($('#fdApptSpinner'));
                var appts = data.appointments || [];
                if (appts.length === 0) {
                    show($('#fdApptNoneMsg'));
                    $('#fdStep4Next').disabled = false;
                    return;
                }
                renderAppointments(appts);
            })
            .catch(function (err) {
                hide($('#fdApptSpinner'));
                showAlert(err && err.message ? err.message : 'Could not load appointments. You may continue.');
                $('#fdStep4Next').disabled = false;
            });
    });

    $('#fdHasApptNo').addEventListener('click', function () {
        $('#fdHasApptNo').classList.add('fd-choice--selected');
        $('#fdHasApptYes').classList.remove('fd-choice--selected');
        state.claimedAppointment = false;
        state.appointmentId = null;
        hide($('#fdApptSection'));
        $('#fdStep4Next').disabled = false;
    });

    function renderAppointments(appts) {
        var container = $('#fdApptList');
        container.innerHTML = '<p class="font-weight-600 mb-2">Today\'s appointments:</p>';

        appts.forEach(function (a) {
            var div = document.createElement('div');
            div.className = 'fd-appt-card';
            div.setAttribute('data-id', a.id);

            var statusBadge = {
                confirmed: 'success', pending: 'warning', completed: 'info'
            }[a.status] || 'secondary';

            div.innerHTML = '<div class="d-flex justify-content-between align-items-center">' +
                '<div>' +
                    '<strong>' + escHtml(a.datetime || '—') + '</strong>' +
                    ' <span class="badge badge-' + statusBadge + '">' + escHtml(a.status) + '</span>' +
                    '<br><small class="text-muted">Consultant: ' + escHtml(a.consultant || '—') + ' &bull; ' + escHtml(a.location || '—') + '</small>' +
                '</div>' +
                '<span data-checkmark style="display:none;">' + crmI('fas fa-check-circle', { class: 'text-info' }) + '</span>' +
                '</div>';

            div.addEventListener('click', function () {
                document.querySelectorAll('.fd-appt-card').forEach(function (c) {
                    c.classList.remove('selected');
                    c.querySelector('[data-checkmark]').style.display = 'none';
                });
                div.classList.add('selected');
                div.querySelector('[data-checkmark]').style.display = '';
                state.appointmentId = parseInt(a.id, 10);
                $('#fdStep4Next').disabled = false;
            });

            container.appendChild(div);
        });

        if (typeof refreshLucideIcons === 'function') {
            refreshLucideIcons(container);
        }

        // Allow proceeding without selecting one
        var skipP = document.createElement('p');
        skipP.className = 'text-muted small mt-2';
        skipP.innerHTML = 'Select an appointment above or click <strong>Continue</strong> to proceed without linking one.';
        container.appendChild(skipP);
        $('#fdStep4Next').disabled = false;
    }

    $('#fdStep4Next').addEventListener('click', function () { setStep(5); });
    $('#fdStep4Back').addEventListener('click', function () { state.appointmentId = null; state.claimedAppointment = false; setStep(3); });

    /* ── Step 5: Reason ─────────────────────────────────────── */
    $('#fdVisitReason').addEventListener('change', function () {
        var isOther = this.value === 'other';
        if (isOther) {
            show($('#fdNotesRequired'));
        } else {
            hide($('#fdNotesRequired'));
            $('#fdVisitNotes').classList.remove('is-invalid');
        }
    });

    $('#fdSubmitBtn').addEventListener('click', function () {
        var reason = $('#fdVisitReason').value;
        var notes  = $('#fdVisitNotes').value.trim();

        if (reason === 'other' && !notes) {
            $('#fdVisitNotes').classList.add('is-invalid');
            $('#fdVisitNotesError').textContent = 'Notes are required when selecting "Other".';
            return;
        }
        $('#fdVisitNotes').classList.remove('is-invalid');

        state.visitReason = reason;
        state.visitNotes  = notes;

        show($('#fdSubmitSpinner'));
        $('#fdSubmitBtn').disabled = true;

        post(BASE + '/submit', {
            phone:               state.phone,
            email:               state.email || null,
            admin_id:            state.adminId,
            admin_type:          state.adminType,
            appointment_id:      state.appointmentId,
            claimed_appointment: state.claimedAppointment,
            visit_reason:        state.visitReason || null,
            visit_notes:         state.visitNotes  || null,
        }).then(function (data) {
            hide($('#fdSubmitSpinner'));
            $('#fdSubmitBtn').disabled = false;

            if (data.success) {
                var msg = 'Check-in #' + data.check_in_id + ' saved.';
                if (data.notified_staff) {
                    msg += ' Notification sent to ' + data.notified_staff + '.';
                }
                $('#fdSuccessMsg').textContent = msg;
                setStep('success');
            } else {
                showAlert(data.message || 'Could not save check-in. Please try again.');
            }
        }).catch(function (err) {
            hide($('#fdSubmitSpinner'));
            $('#fdSubmitBtn').disabled = false;
            showAlert(err && err.message ? err.message : 'Network error — please try again.');
        });
    });

    $('#fdStep5Back').addEventListener('click', function () { setStep(4); });

    /* ── Start over ─────────────────────────────────────────── */
    function resetWizard() {
        state = {
            phone: '', phoneNormalized: '', email: '',
            adminId: null, adminType: null, adminName: '', adminEmail: '', adminPhone: '',
            appointmentId: null, claimedAppointment: false,
            visitReason: '', visitNotes: '', currentStep: 1,
            path: null,
        };
        $('#fdPhone').value           = '';
        $('#fdEmail').value           = '';
        $('#fdVisitReason').value     = '';
        $('#fdVisitNotes').value      = '';
        $('#fdLeadFirstName').value   = '';
        $('#fdLeadLastName').value    = '';
        $('#fdLeadVisitReason').value = '';
        $('#fdLeadSource').value      = '';
        $('#fdLeadVisitNotes').value  = '';
        $('#fdMatchList').innerHTML   = '';
        $('#fdApptList').innerHTML    = '';
        $('#fdStep2Next').disabled    = true;
        $('#fdStep4Next').disabled    = true;
        setStep(1);
    }

    $('#fdStartOver').addEventListener('click', function () { resetWizard(); });

    /* ── XSS helper ─────────────────────────────────────────── */
    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

})();
</script>
@endsection
