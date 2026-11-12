<?php

/*
|--------------------------------------------------------------------------
| MIS Helpdesk configuration
|--------------------------------------------------------------------------
|
| Deployment-level settings that should NOT be editable from the UI.
| Runtime, admin-editable settings live in the `system_settings` table.
|
*/

return [

    'institution_name' => env('HELPDESK_INSTITUTION_NAME', 'Pangasinan State University'),

    // Printed on the Transactions Form and Clients' Login Sheet headers ("______ Campus").
    'campus' => env('HELPDESK_CAMPUS', ''),
    'division' => env('HELPDESK_DIVISION', ''),
    'office_name' => env('HELPDESK_OFFICE', 'Management Information Systems Office'),

    // Document control codes of the paper forms this system replaces.
    'forms' => [
        'transaction_form' => ['code' => 'FM-TM-MIS-03', 'revision' => 'Rev. 0', 'effectivity' => '03-Oct-2017'],
        'login_sheet' => ['code' => env('HELPDESK_LOGIN_SHEET_CODE', ''), 'revision' => '', 'effectivity' => ''],
    ],

    /*
     | Transaction numbers: PREFIX-YEAR-00001. The 5-digit sequence is what the
     | Clients' Login Sheet shows. "yearly" restarts at 00001 every January;
     | "never" keeps one continuous sequence.
     */
    'sequence_reset' => env('HELPDESK_SEQUENCE_RESET', 'yearly'),
    'sequence_digits' => 5,

    /*
     | Email domains allowed to own accounts (e.g. "university.edu.ph").
     | Empty = no restriction (local development only).
     */
    'allowed_email_domains' => array_values(array_filter(array_map(
        fn ($domain) => strtolower(trim($domain)),
        explode(',', (string) env('HELPDESK_ALLOWED_EMAIL_DOMAINS', ''))
    ))),

    'self_registration' => (bool) env('HELPDESK_SELF_REGISTRATION', true),

    'ticket_prefix' => env('HELPDESK_TICKET_PREFIX', 'MIS'),

    /*
     | Role assigned to newly self-registered accounts.
     */
    'default_role' => 'requester',

    'attachments' => [
        'disk' => env('HELPDESK_ATTACHMENT_DISK', 'local'),
        'max_kilobytes' => (int) env('HELPDESK_ATTACHMENT_MAX_KB', 10240),
        'max_files_per_upload' => 5,
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'txt', 'log', 'docx', 'xlsx', 'pptx', 'csv', 'zip'],
    ],

];
