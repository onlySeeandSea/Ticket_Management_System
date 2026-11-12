<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketResult;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\TicketWorkflow;
use Database\Seeders\TicketCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TicketAccessTest extends TestCase
{
    use RefreshDatabase;

    private TicketWorkflow $wf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TicketCatalogSeeder::class);
        $this->wf = app(TicketWorkflow::class);
    }

    private function ticketFor(User $requester): Ticket
    {
        return $this->wf->submit($requester, [
            'category_id' => TicketCategory::where('slug', 'grades-checking')->value('id'),
            'description' => 'My grade for IT 101 is not showing.',
        ]);
    }

    public function test_requesters_see_only_their_own_transactions(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ticket = $this->ticketFor($owner);

        $this->actingAs($owner)->get(route('tickets.show', $ticket))->assertOk()->assertSee($ticket->ticket_number);
        $this->actingAs($other)->get(route('tickets.show', $ticket))->assertForbidden();
        $this->actingAs($other)->get(route('tickets.print', $ticket))->assertForbidden();

        Livewire::actingAs($other)->test('pages::tickets.index')->assertDontSee($ticket->ticket_number);
    }

    public function test_requesters_cannot_open_mis_pages(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('tickets.index'))->assertForbidden();
        $this->get(route('tickets.walk-in'))->assertForbidden();
        $this->get(route('reports.login-sheet'))->assertForbidden();
        $this->get(route('reports.login-sheet.csv'))->assertForbidden();
    }

    public function test_staff_see_the_queue_but_not_tickets_assigned_to_colleagues(): void
    {
        $ticket = $this->ticketFor(User::factory()->create());
        [$a, $b] = User::factory()->staff()->count(2)->create();

        $this->actingAs($a)->get(route('tickets.show', $ticket))->assertOk(); // unassigned, in queue
        $this->wf->claim($ticket, $b);
        $this->actingAs($a)->get(route('tickets.show', $ticket))->assertForbidden();

        $this->actingAs(User::factory()->supervisor()->create())->get(route('tickets.show', $ticket))->assertOk();
    }

    public function test_internal_notes_are_never_shown_to_the_requester(): void
    {
        $owner = User::factory()->create();
        $staff = User::factory()->staff()->create();
        $ticket = $this->wf->claim($this->ticketFor($owner), $staff);
        $this->wf->addInternalNote($ticket, $staff, 'SECRET-NOTE: check the registrar records');

        $this->actingAs($staff)->get(route('tickets.show', $ticket))->assertSee('SECRET-NOTE');
        $this->actingAs($owner)->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('SECRET-NOTE');

        Livewire::actingAs($owner)->test('pages::tickets.show', ['ticket' => $ticket])
            ->set('note', 'sneaky')
            ->call('addNote')
            ->assertForbidden();
    }

    public function test_requesters_cannot_perform_staff_actions(): void
    {
        $owner = User::factory()->create();
        $ticket = $this->ticketFor($owner);

        Livewire::actingAs($owner)->test('pages::tickets.show', ['ticket' => $ticket])->call('claim')->assertForbidden();
        Livewire::actingAs($owner)->test('pages::tickets.show', ['ticket' => $ticket])
            ->set('result', TicketResult::AccomplishedFirst->value)->call('saveResult')->assertForbidden();

        $this->assertNull($ticket->fresh()->assigned_to_id);
    }

    public function test_full_flow_through_the_pages(): void
    {
        $owner = User::factory()->create();
        $staff = User::factory()->staff()->create();

        // Requester submits through the online form.
        Livewire::actingAs($owner)->test('pages::tickets.create')
            ->set('category_id', TicketCategory::where('slug', 'password-reset')->value('id'))
            ->set('contact_number', '09170000000')
            ->set('description', 'Forgot my portal password, please reset.')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect();

        $ticket = Ticket::firstOrFail();

        // Staff claims and records the result.
        Livewire::actingAs($staff)->test('pages::tickets.show', ['ticket' => $ticket])->call('claim')->assertHasNoErrors();
        Livewire::actingAs($staff)->test('pages::tickets.show', ['ticket' => $ticket])
            ->set('result', TicketResult::AccomplishedFirst->value)
            ->set('result_remarks', 'Temporary password issued in person.')
            ->call('saveResult')
            ->assertHasNoErrors();

        // Requester confirms.
        Livewire::actingAs($owner)->test('pages::tickets.show', ['ticket' => $ticket])->call('acknowledge')->assertHasNoErrors();

        $ticket->refresh();
        $this->assertSame('closed', $ticket->status->value);
        $this->assertSame($staff->id, $ticket->resolved_by_id);
        $this->assertNotNull($ticket->client_acknowledged_at);
    }

    public function test_staff_log_walk_in_with_result_through_the_page(): void
    {
        $staff = User::factory()->staff()->create();

        Livewire::actingAs($staff)->test('pages::tickets.walk-in')
            ->set('client_type', 'student')
            ->set('client_first_name', 'Crishelle Mae')
            ->set('client_middle_initial', 'P')
            ->set('client_last_name', 'Canare')
            ->set('client_id_number', '26-LN-2171')
            ->set('client_sex', 'F')
            ->set('category_id', TicketCategory::where('slug', 'others')->value('id'))
            ->set('details.specify', 'Creation of institutional email')
            ->set('result', TicketResult::Unaccomplished->value)
            ->call('save')
            ->assertHasErrors('remarks'); // reason required for unaccomplished

        $this->assertSame(0, Ticket::count(), 'Nothing saved when the result is invalid.');

        Livewire::actingAs($staff)->test('pages::tickets.walk-in')
            ->set('client_type', 'student')
            ->set('client_first_name', 'Crishelle Mae')
            ->set('client_last_name', 'Canare')
            ->set('client_sex', 'F')
            ->set('category_id', TicketCategory::where('slug', 'others')->value('id'))
            ->set('details.specify', 'Creation of institutional email')
            ->set('result', TicketResult::AccomplishedFirst->value)
            ->call('save')
            ->assertHasNoErrors();

        $t = Ticket::firstOrFail();
        $this->assertSame('resolved', $t->status->value);
        $this->assertSame($staff->id, $t->assigned_to_id);

        $this->actingAs($staff)->get(route('tickets.print', $t))
            ->assertOk()
            ->assertSee('TRANSACTIONS FORM')
            ->assertSee('FM-TM-MIS-03')
            ->assertSee('Canare')
            ->assertSee('Creation of institutional email');
    }
}
