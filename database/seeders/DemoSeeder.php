<?php

namespace Database\Seeders;

use App\Enums\RoleSlug;
use App\Enums\TicketResult;
use App\Enums\TicketStatus;
use App\Enums\UserType;
use App\Models\Department;
use App\Models\Role;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\TicketWorkflow;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * LOCAL DEVELOPMENT ONLY. Sample departments and one account per role.
 * Refuses to run in production.
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Demo accounts use the password from DEMO_PASSWORD (default "password").
 *
 * Hosted test deployments can opt in with DEMO_ALLOW_PRODUCTION=true, plus
 * DEMO_EMAIL_DOMAIN (default example.edu) and DEMO_PASSWORDS, a JSON object of
 * {"admin": "...", "supervisor": "...", ...} keyed by the address's local part.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() && ! filter_var(env('DEMO_ALLOW_PRODUCTION', false), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('DemoSeeder must not be run in production.');
        }

        $this->call(DatabaseSeeder::class);

        $departments = collect([
            ['MIS', 'Management Information Systems Office'],
            ['CCS', 'College of Computer Studies'],
            ['CED', 'College of Education'],
            ['CBA', 'College of Business Administration'],
            ['REG', 'Office of the Registrar'],
            ['ACCT', 'Accounting Office'],
            ['LIB', 'University Library'],
        ])->map(fn ($d) => Department::firstOrCreate(['code' => $d[0]], ['name' => $d[1]]));

        $mis = $departments->first();
        $password = env('DEMO_PASSWORD', 'password');
        $passwords = json_decode((string) env('DEMO_PASSWORDS', '{}'), true) ?: [];
        $domain = env('DEMO_EMAIL_DOMAIN', 'example.edu');

        if (app()->isProduction() && count($passwords) < 6) {
            throw new RuntimeException('DEMO_PASSWORDS must set a password for every demo account in production.');
        }

        $accounts = [
            ['admin@example.edu', 'System Administrator', RoleSlug::Administrator, UserType::NonAcademic, $mis, 'F', null],
            ['supervisor@example.edu', 'MIS Supervisor', RoleSlug::Supervisor, UserType::NonAcademic, $mis, 'M', null],
            ['staff1@example.edu', 'MIS Staff One', RoleSlug::MisStaff, UserType::NonAcademic, $mis, 'F', null],
            ['staff2@example.edu', 'MIS Staff Two', RoleSlug::MisStaff, UserType::NonAcademic, $mis, 'M', null],
            ['faculty@example.edu', 'Maria L. Santos', RoleSlug::Requester, UserType::Faculty, $departments[2], 'F', 'EMP-0421'],
            ['student@example.edu', 'Juan P. Dela Cruz', RoleSlug::Requester, UserType::Student, $departments[1], 'M', '26-LN-0001'],
        ];

        $users = [];
        foreach ($accounts as [$email, $name, $roleSlug, $type, $department, $sex, $idNumber]) {
            $local = Str::before($email, '@');
            $email = $local.'@'.$domain;
            $user = User::firstOrNew(['email' => $email]);

            if (! $user->exists) {
                $user->fill([
                    'name' => $name,
                    'password' => $passwords[$local] ?? $password,
                    'user_type' => $type,
                    'sex' => $sex,
                    'id_number' => $idNumber,
                    'phone' => '0917'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
                    'department_id' => $department->id,
                ]);
                $user->role()->associate(Role::findBySlug($roleSlug));
                $user->forceFill(['email_verified_at' => now(), 'is_active' => true])->save();
            }
            $users[$local] = $user;
        }

        $this->sampleTransactions($users);

        $this->command?->info('Demo accounts ready: '.implode(', ', array_map(fn ($u) => $u->email, $users)));
    }

    /** A few transactions in different states, created through the real workflow. */
    private function sampleTransactions(array $u): void
    {
        if (Ticket::exists()) {
            return;
        }

        $wf = app(TicketWorkflow::class);
        $cat = fn (string $slug) => TicketCategory::where('slug', $slug)->value('id');
        $staff = $u['staff1'];

        // Online request waiting in the queue.
        $wf->submit($u['student'], [
            'category_id' => $cat('password-reset'),
            'description' => 'I cannot log in to the student portal after the semester break. It says my password is incorrect.',
        ]);

        // Online request being worked on.
        $t = $wf->submit($u['faculty'], [
            'category_id' => $cat('class-list-correction'),
            'details' => ['subject_section' => 'IT 312 - BSIT 3A', 'school_year_term' => '2026-2027, 1st Semester'],
            'description' => 'Two enrolled students are missing from my class list for IT 312.',
        ]);
        $wf->claim($t, $staff);
        $wf->changeStatus($t, TicketStatus::InProgress, $staff);

        // Walk-in visitor, accomplished on the spot.
        $wf->recordResult($wf->logWalkIn($staff, [
            'client_type' => 'visitor', 'client_id_number' => null, 'client_last_name' => 'Reyes', 'client_first_name' => 'Ana',
            'client_middle_initial' => 'M', 'client_sex' => 'F', 'client_contact_number' => '09171234567', 'requester_id' => null,
        ], ['category_id' => $cat('usage-assistance')]), TicketResult::AccomplishedFirst, $staff, 'Guided client through the portal registration.');

        // Walk-in student, for follow-up.
        $wf->recordResult($wf->logWalkIn($staff, [
            'client_type' => 'student', 'client_id_number' => '26-LN-2171', 'client_last_name' => 'Canare', 'client_first_name' => 'Crishelle Mae',
            'client_middle_initial' => 'P', 'client_sex' => 'F', 'client_contact_number' => '09181234567', 'requester_id' => null,
        ], ['category_id' => $cat('others'), 'details' => ['specify' => 'Creation of institutional email']]), TicketResult::ForFollowUp, $staff, 'Account request forwarded; awaiting provisioning.');
    }
}
