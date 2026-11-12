<?php

namespace Database\Seeders;

use App\Models\FeedbackForm;
use App\Models\SlaPolicy;
use App\Models\TicketCategory;
use App\Models\TicketPriority;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Default priorities, categories, category form fields, SLA targets and the
 * initial feedback form. Uses firstOrCreate so administrator edits survive
 * re-seeding. All of these are editable from the admin dashboard (Phase 2-4).
 */
class TicketCatalogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $priorities = $this->priorities();
            $this->categories($priorities);
            $this->slaPolicies($priorities);
            $this->feedbackForm();
        });
    }

    /** @return array<string, TicketPriority> */
    private function priorities(): array
    {
        $rows = [
            ['slug' => 'low', 'name' => 'Low', 'level' => 1, 'color' => 'zinc', 'description' => 'Minor issue with little operational impact.'],
            ['slug' => 'normal', 'name' => 'Normal', 'level' => 2, 'color' => 'blue', 'description' => 'Standard technical request.'],
            ['slug' => 'high', 'name' => 'High', 'level' => 3, 'color' => 'amber', 'description' => 'Affects important work or multiple users.'],
            ['slug' => 'critical', 'name' => 'Critical', 'level' => 4, 'color' => 'red', 'description' => 'Major outage or issue affecting essential university operations.'],
        ];

        $out = [];
        foreach ($rows as $row) {
            $out[$row['slug']] = TicketPriority::firstOrCreate(['slug' => $row['slug']], $row);
        }

        return $out;
    }

    /** @param array<string, TicketPriority> $p */
    private function categories(array $p): void
    {
        // Transaction types from the Transactions Form (FM-TM-MIS-03), grouped exactly
        // like its check boxes, plus the technical support categories from the brief
        // under "Service Request". Groups are parents; tickets use the child category.
        $groups = [
            ['portal', 'Portal', 'Student / employee portal transactions.', 'computer-desktop', [
                ['class-list-correction', 'Class List Correction', 'normal', [
                    ['subject_section', 'Subject code / section', 'text', null, true],
                    ['school_year_term', 'School year and semester', 'text', null, false],
                ]],
                ['enrollment-assistance', 'Enrollment Assistance', 'normal', [
                    ['school_year_term', 'School year and semester', 'text', null, false],
                ]],
                ['grades-checking', 'Grades Checking', 'low', [
                    ['school_year_term', 'School year and semester', 'text', null, false],
                    ['subject_section', 'Subject code (if specific)', 'text', null, false],
                ]],
                ['password-reset', 'Password Reset', 'normal', []],
                ['profile-correction', 'Profile Correction', 'normal', [
                    ['field_to_correct', 'What needs to be corrected?', 'text', null, true],
                ]],
                ['usage-assistance', 'Usage Assistance', 'low', []],
            ]],
            ['accounts', 'Accounts', 'Assessment, balances and other account-related transactions.', 'banknotes', [
                ['assessment', 'Assessment', 'normal', [
                    ['school_year_term', 'School year and semester', 'text', null, false],
                ]],
                ['balance-checking', 'Balance Checking', 'low', []],
                ['clearance', 'Clearance', 'normal', []],
                ['correction-of-enrolled-subjects', 'Correction of Enrolled Subjects', 'normal', [
                    ['subject_section', 'Subject code(s) / section', 'text', null, true],
                ]],
                ['refund', 'Refund', 'normal', []],
                ['scholarship', 'Scholarship', 'normal', [
                    ['scholarship_name', 'Scholarship / grant name', 'text', null, false],
                ]],
            ]],
            ['others-group', 'Others', 'Biometrics, DTR, ID and other office services.', 'identification', [
                ['biometrics-profiling', 'Biometrics Profiling', 'normal', []],
                ['employee-dtr-printing', 'Employee DTR Printing', 'low', [
                    ['dtr_period', 'DTR period (month / cut-off)', 'text', null, true],
                ]],
                ['id-request-claiming', 'ID Request/Claiming', 'normal', []],
                ['others', 'Others (Please specify)', 'normal', [
                    ['specify', 'Please specify', 'text', null, true],
                ]],
            ]],
            ['service-request', 'Service Request (Technical Support)', 'Hardware, software, network and other IT support.', 'wrench-screwdriver', [
                ['hardware', 'Hardware', 'normal', [
                    ['equipment_type', 'Equipment type', 'select', ['Desktop', 'Laptop', 'Monitor', 'UPS / AVR', 'Projector', 'Other'], true],
                    ['brand_model', 'Brand and model', 'text', null, false],
                    ['asset_number', 'Property / asset number', 'text', null, false],
                ]],
                ['software', 'Software', 'normal', [
                    ['software_name', 'Software name', 'text', null, true],
                    ['software_version', 'Version (if known)', 'text', null, false],
                ]],
                ['network', 'Network and Internet', 'high', [
                    ['connection_type', 'Connection type', 'select', ['Wi-Fi', 'LAN (wired)', 'Both'], true],
                    ['network_name', 'Wi-Fi network name (SSID)', 'text', null, false],
                    ['affected_users', 'Number of affected users', 'number', null, false],
                ]],
                ['account-access', 'Account and Access (non-portal)', 'normal', [
                    ['account_type', 'Type of account', 'select', ['Institutional email', 'Learning management system', 'Computer / domain login', 'Other'], true],
                    ['service_affected', 'Application or service affected', 'text', null, false],
                ]],
                ['printer-peripheral', 'Printer and Peripheral', 'normal', [
                    ['device_type', 'Device type', 'select', ['Printer', 'Scanner', 'Keyboard / Mouse', 'Webcam / Headset', 'Other'], true],
                    ['brand_model', 'Brand and model', 'text', null, false],
                    ['asset_number', 'Property / asset number', 'text', null, false],
                ]],
                ['system-application', 'System and Application', 'high', [
                    ['system_name', 'System name', 'text', null, true],
                    ['error_message', 'Error message shown (if any)', 'textarea', null, false],
                ]],
                ['website-server', 'Website and Server', 'high', [
                    ['url', 'Website / page address', 'text', null, false],
                ]],
                ['email', 'Email Services', 'normal', [
                    ['email_client', 'Where do you read email?', 'select', ['Web browser', 'Outlook', 'Mobile app', 'Other'], false],
                ]],
                ['technical-assistance', 'Technical Assistance', 'low', [
                    ['needed_on', 'Date / time assistance is needed', 'text', null, false],
                ]],
            ]],
        ];

        foreach ($groups as $g => [$groupSlug, $groupName, $groupDescription, $icon, $children]) {
            $group = TicketCategory::firstOrCreate(['slug' => $groupSlug], [
                'name' => $groupName,
                'description' => $groupDescription,
                'icon' => $icon,
                'sort_order' => ($g + 1) * 100,
            ]);

            foreach ($children as $i => [$slug, $name, $priority, $fields]) {
                $category = TicketCategory::firstOrCreate(['slug' => $slug], [
                    'parent_id' => $group->id,
                    'name' => $name,
                    'icon' => $icon,
                    'default_priority_id' => $p[$priority]->id,
                    'sort_order' => ($g + 1) * 100 + ($i + 1) * 5,
                ]);

                foreach ($fields as $j => [$key, $label, $type, $options, $required]) {
                    $category->fields()->firstOrCreate(['key' => $key], [
                        'label' => $label,
                        'type' => $type,
                        'options' => $options,
                        'is_required' => $required,
                        'sort_order' => ($j + 1) * 10,
                    ]);
                }
            }
        }
    }

    /**
     * Starting SLA targets (calendar minutes). MIS should replace these with
     * the office's agreed service standards via the SLA settings page.
     *
     * @param  array<string, TicketPriority>  $p
     */
    private function slaPolicies(array $p): void
    {
        $targets = [
            'critical' => [15, 4 * 60, 30, 15],
            'high' => [60, 8 * 60, 2 * 60, 60],
            'normal' => [4 * 60, 3 * 24 * 60, 8 * 60, 4 * 60],
            'low' => [8 * 60, 5 * 24 * 60, 24 * 60, 8 * 60],
        ];

        foreach ($targets as $slug => [$response, $resolution, $escalate, $reminder]) {
            SlaPolicy::firstOrCreate(
                ['priority_id' => $p[$slug]->id, 'category_id' => null],
                [
                    'response_minutes' => $response,
                    'resolution_minutes' => $resolution,
                    'escalate_after_minutes' => $escalate,
                    'reminder_interval_minutes' => $reminder,
                ],
            );
        }
    }

    /**
     * Interim feedback form from the project brief. To be replaced by the
     * institution's official form (Phase 3) - questions are data, not schema.
     */
    private function feedbackForm(): void
    {
        if (FeedbackForm::exists()) {
            return;
        }

        $form = FeedbackForm::create([
            'name' => 'MIS Service Feedback (interim)',
            'version' => 1,
            'description' => 'Interim form pending the official institutional feedback form.',
            'is_active' => true,
        ]);

        $form->questions()->createMany([
            [
                'key' => 'resolved', 'label' => 'Was your issue successfully resolved?', 'type' => 'single_choice',
                'options' => [
                    ['value' => 'resolved', 'label' => 'Yes, completely resolved.'],
                    ['value' => 'partial', 'label' => 'Partially resolved.'],
                    ['value' => 'unresolved', 'label' => 'No, the issue remains.'],
                ],
                'maps_to' => 'resolution_outcome', 'sort_order' => 10,
            ],
            [
                'key' => 'overall_rating', 'label' => 'How would you rate the overall service?', 'type' => 'rating',
                'options' => [
                    ['value' => 5, 'label' => 'Excellent'],
                    ['value' => 4, 'label' => 'Very Satisfactory'],
                    ['value' => 3, 'label' => 'Satisfactory'],
                    ['value' => 2, 'label' => 'Needs Improvement'],
                    ['value' => 1, 'label' => 'Poor'],
                ],
                'maps_to' => 'overall_rating', 'sort_order' => 20,
            ],
            [
                'key' => 'responsive', 'label' => 'Was the MIS personnel responsive and accommodating?', 'type' => 'single_choice',
                'options' => [
                    ['value' => 'yes', 'label' => 'Yes'],
                    ['value' => 'somewhat', 'label' => 'Somewhat'],
                    ['value' => 'no', 'label' => 'No'],
                ],
                'sort_order' => 30,
            ],
            [
                'key' => 'comments', 'label' => 'Additional comments or suggestions', 'type' => 'textarea',
                'is_required' => false, 'maps_to' => 'comments', 'sort_order' => 40,
            ],
        ]);
    }
}
