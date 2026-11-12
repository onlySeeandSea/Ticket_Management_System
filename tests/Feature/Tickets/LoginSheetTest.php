<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketResult;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\TicketWorkflow;
use Database\Seeders\TicketCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoginSheetTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TicketCatalogSeeder::class);
        $this->staff = User::factory()->staff()->create();

        $wf = app(TicketWorkflow::class);
        $client = fn ($last, $first, $sex) => [
            'client_type' => 'student', 'client_id_number' => null, 'client_last_name' => $last, 'client_first_name' => $first,
            'client_middle_initial' => null, 'client_sex' => $sex, 'client_contact_number' => '09170000000', 'requester_id' => null,
        ];
        $cat = TicketCategory::where('slug', 'enrollment-assistance')->value('id');

        $wf->recordResult($wf->logWalkIn($this->staff, $client('Gotta', 'Kenny', 'M'), ['category_id' => $cat]), TicketResult::AccomplishedFirst, $this->staff);
        $wf->logWalkIn($this->staff, $client('=HYPERLINK("evil")', 'Mallory', 'F'), ['category_id' => $cat], assistNow: false);
    }

    public function test_sheet_lists_todays_transactions_with_paper_statuses(): void
    {
        Livewire::actingAs($this->staff)->test('pages::reports.login-sheet')
            ->assertSee('Gotta, Kenny')
            ->assertSee('00001')
            ->assertSee('Completed')
            ->assertSee('Pending')
            ->set('status', 'Completed')
            ->assertSee('Gotta, Kenny')
            ->assertDontSee('Mallory');
    }

    public function test_print_view_matches_the_paper_sheet(): void
    {
        $this->actingAs($this->staff)->get(route('reports.login-sheet.print'))
            ->assertOk()
            ->assertSee("CLIENTS' LOGIN SHEET", false)
            ->assertSee('Enrollment Assistance')
            ->assertSee('COMPLETED');
    }

    public function test_csv_export_escapes_formula_injection(): void
    {
        $csv = $this->actingAs($this->staff)->get(route('reports.login-sheet.csv'))->assertOk()->streamedContent();

        $this->assertStringContainsString('Transaction Number', $csv);
        $this->assertStringContainsString('"Gotta, Kenny"', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',"=HYPERLINK', $csv);
    }
}
