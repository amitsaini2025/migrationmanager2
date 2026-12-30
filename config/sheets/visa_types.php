<?php

use App\Models\ClientMatterReference;

/**
 * Visa type sheet configuration.
 * Add new visa types here to enable additional sheets (Visitor, Student, PR, etc.).
 *
 * Each visa type requires:
 * - reference_table: client_matter_references (unified table for client matters)
 * - reference_type: type value for filtering (tr, visitor, student, pr, employer-sponsored)
 * - lead_reference_table: lead_matter_references (unified table for leads in Checklist tab)
 * - reminders_table: matter_reminders (unified table)
 * - lead_reminders_table: lead_reminders (unified table)
 * - checklist_status_column: column on client_matters for checklist tab status (e.g. tr_checklist_status)
 * - matter identification + stage mappings
 */
return [
    'tr' => [
        'title' => 'TR Sheet',
        'route' => 'clients.sheets.visa-type',
        'reference_table' => 'client_matter_references',
        'reference_type' => 'tr',
        'lead_reference_table' => 'lead_matter_references',
        'lead_reminders_table' => 'lead_reminders',
        'reference_model' => ClientMatterReference::class,
        'reference_alias' => 'tr_ref',
        'reminders_table' => 'matter_reminders',
        'checklist_status_column' => 'tr_checklist_status',
        'session_prefix' => 'tr_sheet_',

        'matter_nick_names' => ['tvg', 'pt'],
        'matter_title_patterns' => ['485'],

        'ongoing_stages' => [
            'Cost Agreement, form 956 and First email Sent',
            'Cost Agreement, form 956 Received',
            'Pending documents and payment requested',
            'Documents Completed and Preparing for Lodgement',
            'Verification: Payment, Service Agreement, Forms',
            'Ready for Lodgement/Draft Application sent for confirmation',
            'Draft Application confirmation received',
        ],
        // Lodged: Application Lodged through Ready to Close (Decision Received included).
        'lodged_stages' => [
            'Application Lodged',
            'Immi Request Received',
            'Decision Received',
            'Ready to Close',
        ],
        'checklist_early_stages' => ['Checklist'],
        // Checklist tab: workflow stage Checklist only (do not keep later stages via cp_doc_checklists).
        'checklist_match_doc_checklists' => false,
        // Discontinue: File Closed stage only (inactive matters still appear via matter_status = 0).
        'discontinue_stages' => ['File Closed'],
        'checklist_convert_to_client_stage' => 'Cost Agreement, form 956 and First email Sent',

        'has_need_to_update' => true,
        'has_refused_visa_type' => true,
        'refused_visa_type_from_matter' => true,
        'refused_visa_type_label' => 'TR Stream',
        'refused_visa_type_options' => [
            'post-vocational' => 'Post-Vocational',
            'post-higher' => 'Post-Higher',
            'second-post-higher' => 'Second Post-Higher',
            'subsequent' => 'Subsequent Entrant',
        ],
        // First match wins. "second post higher" must stay above "post higher".
        // Do not match the word "graduate": every 485 title contains it.
        'refused_visa_type_suggest' => [
            'second-post-higher' => ['second post-higher', 'second post higher', '2nd post-higher', '485sph'],
            'subsequent' => ['subsequent'],
            'post-vocational' => ['post-vocational', 'post vocational', 'vocational', '485v'],
            'post-higher' => ['post-study', 'post study', 'post-higher', 'post higher', '485ps'],
        ],
    ],

    'art-matters' => [
        'title' => 'ART Matters Sheet',
        'route' => 'clients.sheets.visa-type',
        'reference_table' => 'client_matter_references',
        'reference_type' => 'art-matters',
        'lead_reference_table' => 'lead_matter_references',
        'lead_reminders_table' => 'lead_reminders',
        'reference_model' => ClientMatterReference::class,
        'reference_alias' => 'art_ref',
        'reminders_table' => 'matter_reminders',
        'checklist_status_column' => 'art_checklist_status',
        'session_prefix' => 'art_matters_sheet_',

        'matter_nick_names' => ['art'],
        'matter_title_patterns' => ['administrative appeals', 'tribunal'],

        'ongoing_stages' => [
            'Cost Agreement, form 956 and First email Sent',
            'Cost Agreement, form 956 Received',
            'Pending documents and payment requested',
            'Documents Completed and Preparing for Lodgement',
            'Verification: Payment, Service Agreement, Forms',
            'Ready for Lodgement/Draft Application sent for confirmation',
            'Draft Application confirmation received',
        ],
        // Lodged: Application Lodged through Ready to Close (Decision Received included).
        'lodged_stages' => [
            'Application Lodged',
            'Immi Request Received',
            'Decision Received',
            'Ready to Close',
        ],
        'checklist_early_stages' => ['Checklist'],
        // Checklist tab: workflow stage Checklist only (do not keep later stages via cp_doc_checklists).
        'checklist_match_doc_checklists' => false,
        // Discontinue: File Closed stage only (inactive matters still appear via matter_status = 0).
        'discontinue_stages' => ['File Closed'],
        'checklist_convert_to_client_stage' => 'Cost Agreement, form 956 and First email Sent',

        'has_refused_visa_type' => true,
        'refused_visa_type_sheet_editable' => false,
        'refused_visa_type_label' => 'Refused For',
        'refused_visa_type_options' => [],
        'refused_visa_type_groups' => [],
        'refused_visa_type_suggest' => [],
    ],

    'visitor' => [
        'title' => 'Visitor Visa Sheet',
        'route' => 'clients.sheets.visa-type',
        'reference_table' => 'client_matter_references',
        'reference_type' => 'visitor',
        'lead_reference_table' => 'lead_matter_references',
        'lead_reminders_table' => 'lead_reminders',
        'reference_model' => ClientMatterReference::class,
        'reference_alias' => 'visitor_ref',
        'reminders_table' => 'matter_reminders',
        'checklist_status_column' => 'visitor_checklist_status',
        'session_prefix' => 'visitor_sheet_',

        'matter_nick_names' => ['outside australia', 'vbv', 'vvd', 'vsf', 'inside australia'],
        'matter_title_patterns' => ['600 -'],

        'ongoing_stages' => [
            'Cost Agreement, form 956 and First email Sent',
            'Cost Agreement, form 956 Received',
            'Pending documents and payment requested',
            'Documents Completed and Preparing for Lodgement',
            'Verification: Payment, Service Agreement, Forms',
            'Ready for Lodgement/Draft Application sent for confirmation',
            'Draft Application confirmation received',
        ],
        // Lodged: Application Lodged through Ready to Close (Decision Received included).
        'lodged_stages' => [
            'Application Lodged',
            'Immi Request Received',
            'Decision Received',
            'Ready to Close',
        ],
        'checklist_early_stages' => ['Checklist'],
        // Checklist tab: workflow stage Checklist only (do not keep later stages via cp_doc_checklists).
        'checklist_match_doc_checklists' => false,
        // Discontinue: File Closed stage only (inactive matters still appear via matter_status = 0).
        'discontinue_stages' => ['File Closed'],
        'checklist_convert_to_client_stage' => 'Cost Agreement, form 956 and First email Sent',

        'has_refused_visa_type' => true,
        'refused_visa_type_label' => 'Visit Purpose',
        'refused_visa_type_options' => [
            'tourist' => 'Tourist',
            'family' => 'Family',
            'business' => 'Business',
        ],
        'refused_visa_type_suggest' => [
            'family' => ['family', 'sponsored family', 'relative'],
            'business' => ['business', 'conference', 'work event', 'commercial'],
            'tourist' => ['tourist', 'tourism', 'holiday', 'sightseeing', 'vbv', 'vvd', 'vsf'],
        ],
    ],

    'student' => [
        'title' => 'Student Visa Sheet',
        'route' => 'clients.sheets.visa-type',
        'reference_table' => 'client_matter_references',
        'reference_type' => 'student',
        'lead_reference_table' => 'lead_matter_references',
        'lead_reminders_table' => 'lead_reminders',
        'reference_model' => ClientMatterReference::class,
        'reference_alias' => 'student_ref',
        'reminders_table' => 'matter_reminders',
        'checklist_status_column' => 'student_checklist_status',
        'session_prefix' => 'student_sheet_',

        'matter_nick_names' => ['s', 'sse'],
        'matter_title_patterns' => ['500 -'],

        'ongoing_stages' => [
            'Cost Agreement, form 956 and First email Sent',
            'Cost Agreement, form 956 Received',
            'Pending documents and payment requested',
            'Documents Completed and Preparing for Lodgement',
            'Verification: Payment, Service Agreement, Forms',
            'Ready for Lodgement/Draft Application sent for confirmation',
            'Draft Application confirmation received',
        ],
        // Lodged: Application Lodged through Ready to Close (Decision Received included).
        'lodged_stages' => [
            'Application Lodged',
            'Immi Request Received',
            'Decision Received',
            'Ready to Close',
        ],
        'checklist_early_stages' => ['Checklist'],
        // Checklist tab: workflow stage Checklist only (do not keep later stages via cp_doc_checklists).
        'checklist_match_doc_checklists' => false,
        // Discontinue: File Closed stage only (inactive matters still appear via matter_status = 0).
        'discontinue_stages' => ['File Closed'],
        'checklist_convert_to_client_stage' => 'Cost Agreement, form 956 and First email Sent',

        'has_refused_visa_type' => true,
        'refused_visa_type_label' => 'Application Type',
        'refused_visa_type_options' => [
            'single' => 'Single',
            'couple' => 'Couple',
            'family' => 'Family',
            'dependent' => 'Dependent',
        ],
        'refused_visa_type_suggest' => [
            'couple' => ['couple', 'spouse', 'partner applicant'],
            'family' => ['family', 'family unit'],
            'dependent' => ['dependent', 'dependant', 'child', 'children'],
            'single' => ['single', 'primary applicant', 'main applicant'],
        ],
    ],

    'pr' => [
        'title' => 'Visa Application Sheet',
        'route' => 'clients.sheets.visa-type',
        'reference_table' => 'client_matter_references',
        'reference_type' => 'pr',
        'lead_reference_table' => 'lead_matter_references',
        'lead_reminders_table' => 'lead_reminders',
        'reference_model' => ClientMatterReference::class,
        'reference_alias' => 'pr_ref',
        'reminders_table' => 'matter_reminders',
        'checklist_status_column' => 'pr_checklist_status',
        'session_prefix' => 'pr_sheet_',

        'matter_nick_names' => ['si', 'sn', 'sh', 'nn', 'swr', 'ph', 'rps'],
        'matter_title_patterns' => ['189', '190', '191', '491'],

        'ongoing_stages' => [
            'Cost Agreement, form 956 and First email Sent',
            'Cost Agreement, form 956 Received',
            'Pending documents and payment requested',
            'Documents Completed and Preparing for Lodgement',
            'Verification: Payment, Service Agreement, Forms',
            'Ready for Lodgement/Draft Application sent for confirmation',
            'Draft Application confirmation received',
            'Checklist & Initial Email Sent',
            'Agreement Signed & Payment Requested',
            'Documents & Payment Received',
            'Nomination Preparation',
            'Nomination Senior Verification',
            'Nomination Submitted',
            'Awaiting Nomination Outcome',
            'Visa Application Preparation',
            'Visa Senior Verification',
        ],
        // Lodged: Application Lodged through Ready to Close (Decision Received included).
        'lodged_stages' => [
            'Application Lodged',
            'Immi Request Received',
            'Decision Received',
            'Ready to Close',
            'Visa Application Lodged',
            'Awaiting Decision',
        ],
        'checklist_early_stages' => ['Checklist', 'Nomination Decision'],
        // Checklist tab: workflow stage Checklist only (do not keep later stages via cp_doc_checklists).
        'checklist_match_doc_checklists' => false,
        // Discontinue: File Closed stage only (inactive matters still appear via matter_status = 0).
        'discontinue_stages' => ['File Closed'],
        'checklist_convert_to_client_stage' => 'Checklist & Initial Email Sent',
    ],

    'employer-sponsored' => [
        'title' => 'Employer Sponsored Visa Sheet',
        'route' => 'clients.sheets.visa-type',
        'reference_table' => 'client_matter_references',
        'reference_type' => 'employer-sponsored',
        'lead_reference_table' => 'lead_matter_references',
        'lead_reminders_table' => 'lead_reminders',
        'reference_model' => ClientMatterReference::class,
        'reference_alias' => 'emp_ref',
        'reminders_table' => 'matter_reminders',
        'checklist_status_column' => 'employer_sponsored_checklist_status',
        'session_prefix' => 'employer_sponsored_sheet_',

        'matter_nick_names' => ['en', 'es', 'ee', 'st', 'sd', 'ls', 'ssr', 'ses', '407'],
        'matter_title_patterns' => ['482', '494', '186', '407'],

        'ongoing_stages' => [
            'Cost Agreement, form 956 and First email Sent',
            'Cost Agreement, form 956 Received',
            'Pending documents and payment requested',
            'Documents Completed and Preparing for Lodgement',
            'Verification: Payment, Service Agreement, Forms',
            'Ready for Lodgement/Draft Application sent for confirmation',
            'Draft Application confirmation received',
        ],
        // Lodged: Application Lodged through Ready to Close (Decision Received included).
        'lodged_stages' => [
            'Application Lodged',
            'Immi Request Received',
            'Decision Received',
            'Ready to Close',
        ],
        'checklist_early_stages' => ['Checklist'],
        // Checklist tab: workflow stage Checklist only (do not keep later stages via cp_doc_checklists).
        'checklist_match_doc_checklists' => false,
        // Discontinue: File Closed stage only (inactive matters still appear via matter_status = 0).
        'discontinue_stages' => ['File Closed'],
        'checklist_convert_to_client_stage' => 'Cost Agreement, form 956 and First email Sent',
    ],

    'employer' => [
        'title' => 'Employers / Sponsors Sheet',
        'route' => 'clients.sheets.visa-type',
        'sponsor_sheet' => true,
        'reference_table' => 'client_matter_references',
        'reference_type' => 'employer',
        'lead_reference_table' => 'lead_matter_references',
        'lead_reminders_table' => 'lead_reminders',
        'reference_model' => ClientMatterReference::class,
        'reference_alias' => 'sponsor_ref',
        'reminders_table' => 'matter_reminders',
        'checklist_status_column' => 'employer_checklist_status',
        'session_prefix' => 'employer_sheet_',

        // Live ENS nick is "Nomination ENS" (space); NominationENS/DE/nomination kept for legacy.
        'matter_nick_names' => ['SBS', 'DAMA', 'TAS', 'Nomination ENS', 'NominationENS', 'DE', 'SESR', 'SIDCoreSkills', 'TN 407', 'nomination'],
        'matter_title_patterns' => [],
        'sponsor_type_labels' => [
            'sbs' => 'SBS',
            'tas' => 'TAS',
            'dama' => 'Labour agreement',
            'sidcoreskills' => 'Nomination — Core Skills',
            'nomination' => 'Nomination',
            'nomination ens' => 'Nomination — ENS',
            'nominationens' => 'Nomination — ENS',
            'de' => 'Nomination — ENS',
            'sesr' => 'Nomination — Regional',
            'tn 407' => 'Nomination — 407',
        ],

        'ongoing_stages' => [
            'Cost Agreement, form 956 and First email Sent',
            'Cost Agreement, form 956 Received',
            'Pending documents and payment requested',
            'Documents Completed and Preparing for Lodgement',
            'Verification: Payment, Service Agreement, Forms',
            'Ready for Lodgement/Draft Application sent for confirmation',
            'Draft Application confirmation received',
        ],
        // Lodged: Application Lodged through Ready to Close (Decision Received included).
        'lodged_stages' => [
            'Application Lodged',
            'Immi Request Received',
            'Decision Received',
            'Ready to Close',
        ],
        'checklist_early_stages' => ['Checklist'],
        // Checklist tab: workflow stage Checklist only (do not keep later stages via cp_doc_checklists).
        'checklist_match_doc_checklists' => false,
        // Discontinue: File Closed stage only (inactive matters still appear via matter_status = 0).
        'discontinue_stages' => ['File Closed'],
        'checklist_convert_to_client_stage' => 'Cost Agreement, form 956 and First email Sent',
    ],

    'partner' => [
        'title' => 'Partner Visa Sheet',
        'route' => 'clients.sheets.visa-type',
        'reference_table' => 'client_matter_references',
        'reference_type' => 'partner',
        'lead_reference_table' => 'lead_matter_references',
        'lead_reminders_table' => 'lead_reminders',
        'reference_model' => ClientMatterReference::class,
        'reference_alias' => 'partner_ref',
        'reminders_table' => 'matter_reminders',
        'checklist_status_column' => 'partner_checklist_status',
        'session_prefix' => 'partner_sheet_',

        'matter_nick_names' => ['pv', 'pa', 'pm'],
        'matter_title_patterns' => ['820', '801', '309', '100', '300'],

        'ongoing_stages' => [
            'Cost Agreement, form 956 and First email Sent',
            'Cost Agreement, form 956 Received',
            'Pending documents and payment requested',
            'Documents Completed and Preparing for Lodgement',
            'Verification: Payment, Service Agreement, Forms',
            'Ready for Lodgement/Draft Application sent for confirmation',
            'Draft Application confirmation received',
        ],
        // Lodged: Application Lodged through Ready to Close (Decision Received included).
        'lodged_stages' => [
            'Application Lodged',
            'Immi Request Received',
            'Decision Received',
            'Ready to Close',
        ],
        'checklist_early_stages' => ['Checklist'],
        // Checklist tab: workflow stage Checklist only (do not keep later stages via cp_doc_checklists).
        'checklist_match_doc_checklists' => false,
        // Discontinue: File Closed stage only (inactive matters still appear via matter_status = 0).
        'discontinue_stages' => ['File Closed'],
        'checklist_convert_to_client_stage' => 'Cost Agreement, form 956 and First email Sent',
    ],

    'parents' => [
        'title' => 'Parents Visa Sheet',
        'route' => 'clients.sheets.visa-type',
        'reference_table' => 'client_matter_references',
        'reference_type' => 'parents',
        'lead_reference_table' => 'lead_matter_references',
        'lead_reminders_table' => 'lead_reminders',
        'reference_model' => ClientMatterReference::class,
        'reference_alias' => 'parents_ref',
        'reminders_table' => 'matter_reminders',
        'checklist_status_column' => 'parents_checklist_status',
        'session_prefix' => 'parents_sheet_',

        'matter_nick_names' => ['cp', 'ap', 'prt'],
        'matter_title_patterns' => ['103', '143', '173', '804', '838', '864', '884', '870'],

        'ongoing_stages' => [
            'Cost Agreement, form 956 and First email Sent',
            'Cost Agreement, form 956 Received',
            'Pending documents and payment requested',
            'Documents Completed and Preparing for Lodgement',
            'Verification: Payment, Service Agreement, Forms',
            'Ready for Lodgement/Draft Application sent for confirmation',
            'Draft Application confirmation received',
        ],
        // Lodged: Application Lodged through Ready to Close (Decision Received included).
        'lodged_stages' => [
            'Application Lodged',
            'Immi Request Received',
            'Decision Received',
            'Ready to Close',
        ],
        'checklist_early_stages' => ['Checklist'],
        // Checklist tab: workflow stage Checklist only (do not keep later stages via cp_doc_checklists).
        'checklist_match_doc_checklists' => false,
        // Discontinue: File Closed stage only (inactive matters still appear via matter_status = 0).
        'discontinue_stages' => ['File Closed'],
        'checklist_convert_to_client_stage' => 'Cost Agreement, form 956 and First email Sent',
    ],
];
