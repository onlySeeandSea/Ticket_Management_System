<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketResult;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\TicketPriority;
use App\Models\User;
use App\Services\TicketWorkflow;
use Database\Seeders\TicketCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TicketWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private TicketWorkflow $wf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TicketCatalogSeeder::class);
        $this->wf = app(TicketWorkflow::class);
    }

    private function cat(string $slug): int
    {
        return TicketCategory::where('slug', $slug)->value('id');
    }

    private function submit(?User $requester = null, string $slug = 'password-reset'): Ticket
    {
        return $this->wf->submit($requester ?? User::factory()->create(), [
            'category_id' => $this->cat($slug),
            'description' => 'I cannot log in to the portal since this morning.',
        ]);
    }

    public function test_transaction_numbers_are_sequential_and_formatted(): void
    {
        $a = $this->submit();
        $b = $this->submit();
        $year = now()->year;

        $this->assertSame("MIS-{$year}-00001", $a->ticket_number);
        $this->assertSame("MIS-{$year}-00002", $b->ticket_number);
        $this->assertSame('00002', $b->sequence_label);
    }

    public function test_never_resetting_sequence_mode(): void
    {
        config(['helpdesk.sequence_reset' => 'never']);
        $this->submit();

        $this->assertDatabaseHas('ticket_sequences', ['year' => 0, 'last_number' => 1]);
    }

    public function test_online_submission_snapshots_the_basic_profile(): void
    {
        $user = User::factory()->create(['name' => 'Juan P. Dela Cruz', 'sex' => 'M', 'id_number' => '26-LN-0001', 'phone' => '09170000000']);
        $ticket = $this->submit($user);

        $this->assertSame(TicketStatus::New, $ticket->status);
        $this->assertSame('Dela Cruz, Juan P.', $ticket->client_name);
        $this->assertSame('M', $ticket->client_sex->value);
        $this->assertSame('26-LN-0001', $ticket->client_id_number);
        $this->assertSame('09170000000', $ticket->client_contact_number);
        $this->assertNotNull($ticket->resolution_due_at, 'SLA target should be set');
        $this->assertDatabaseHas('ticket_status_histories', ['ticket_id' => $ticket->id, 'to_status' => 'new']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'ticket.created', 'auditable_id' => $ticket->id]);
    }

    public function test_group_categories_and_missing_required_fields_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->expectException(ValidationException::class);
        $this->wf->submit($user, ['category_id' => $this->cat('portal'), 'description' => 'Group, not a type.']);
    }

    public function test_required_dynamic_field_is_enforced(): void
    {
        try {
            $this->wf->submit(User::factory()->create(), ['category_id' => $this->cat('class-list-correction'), 'description' => 'Missing students in list']);
            $this->fail('Expected validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('details.subject_section', $e->errors());
        }

        $this->assertSame(0, Ticket::count(), 'Nothing is saved (and no number consumed) when validation fails.');
    }

    public function test_requesters_cannot_self_assign_critical_priority(): void
    {
        $critical = TicketPriority::where('slug', 'critical')->value('id');

        $this->expectException(ValidationException::class);
        $this->wf->submit(User::factory()->create(), [
            'category_id' => $this->cat('password-reset'), 'description' => 'Please help me urgently.', 'priority_id' => $critical,
        ]);
    }

    public function test_a_ticket_can_only_be_claimed_once(): void
    {
        $ticket = $this->submit();
        [$a, $b] = User::factory()->staff()->count(2)->create();

        $this->wf->claim($ticket, $a);

        try {
            $this->wf->claim($ticket, $b);
            $this->fail('Second claim should fail');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($a->name, $e->errors()['ticket'][0]);
        }

        $ticket->refresh();
        $this->assertSame($a->id, $ticket->assigned_to_id);
        $this->assertSame(TicketStatus::Accepted, $ticket->status);
        $this->assertNotNull($ticket->first_responded_at);
        $this->assertDatabaseHas('ticket_assignments', ['ticket_id' => $ticket->id, 'assigned_to_id' => $a->id, 'type' => 'claim']);
    }

    public function test_results_map_to_the_right_status(): void
    {
        $staff = User::factory()->staff()->create();

        $t = $this->wf->claim($this->submit(), $staff);
        $t = $this->wf->recordResult($t, TicketResult::AccomplishedFirst, $staff, 'Password reset done.');
        $this->assertSame(TicketStatus::Resolved, $t->status);
        $this->assertSame($staff->id, $t->resolved_by_id);
        $this->assertNotNull($t->resolved_at);

        $t = $this->wf->recordResult($this->wf->claim($this->submit(), $staff), TicketResult::ForFollowUp, $staff);
        $this->assertSame(TicketStatus::InProgress, $t->status);
        $this->assertTrue($t->status->isOpen());

        $t = $this->wf->recordResult($t, TicketResult::AccomplishedFollowUp, $staff);
        $this->assertSame(TicketStatus::Resolved, $t->status);

        $t = $this->wf->recordResult($this->wf->claim($this->submit(), $staff), TicketResult::ForEndorsement, $staff, null, 'Accounting Office');
        $this->assertSame('Accounting Office', $t->endorsed_to);
        $this->assertSame(TicketStatus::InProgress, $t->status);
    }

    public function test_unaccomplished_requires_a_reason_and_closes(): void
    {
        $staff = User::factory()->staff()->create();
        $t = $this->wf->claim($this->submit(), $staff);

        try {
            $this->wf->recordResult($t, TicketResult::Unaccomplished, $staff);
            $this->fail('Reason should be required');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('remarks', $e->errors());
        }

        $t = $this->wf->recordResult($t, TicketResult::Unaccomplished, $staff, 'Client did not bring a valid ID.');
        $this->assertSame(TicketStatus::Closed, $t->status);
        $this->assertSame('Client did not bring a valid ID.', $t->resolution_summary);
    }

    public function test_endorsement_requires_an_endorsee(): void
    {
        $staff = User::factory()->staff()->create();

        $this->expectException(ValidationException::class);
        $this->wf->recordResult($this->wf->claim($this->submit(), $staff), TicketResult::ForEndorsement, $staff);
    }

    public function test_requester_confirmation_closes_and_reopen_returns_to_queue(): void
    {
        $requester = User::factory()->create();
        $staff = User::factory()->staff()->create();

        $t = $this->wf->recordResult($this->wf->claim($this->submit($requester), $staff), TicketResult::AccomplishedFirst, $staff);
        $t = $this->wf->acknowledge($t, $requester);

        $this->assertSame(TicketStatus::Closed, $t->status);
        $this->assertNotNull($t->client_acknowledged_at);

        $t = $this->wf->reopen($t, $requester, 'Still cannot log in.');
        $this->assertSame(TicketStatus::Reopened, $t->status);
        $this->assertSame(1, $t->reopened_count);
        $this->assertNull($t->result);
        $this->assertNull($t->client_acknowledged_at);
    }

    public function test_requester_reply_resumes_a_pending_ticket(): void
    {
        $requester = User::factory()->create();
        $staff = User::factory()->staff()->create();
        $t = $this->wf->claim($this->submit($requester), $staff);
        $t = $this->wf->changeStatus($t, TicketStatus::PendingRequester, $staff, 'Please send your student number.');

        $this->assertDatabaseHas('ticket_messages', ['ticket_id' => $t->id, 'body' => 'Please send your student number.']);

        $this->wf->addMessage($t, $requester, '26-LN-0001');
        $this->assertSame(TicketStatus::InProgress, $t->fresh()->status);
    }

    public function test_canceled_tickets_cannot_change_further(): void
    {
        $requester = User::factory()->create();
        $t = $this->wf->cancel($this->submit($requester), $requester, 'Solved it myself.');

        $this->assertSame(TicketStatus::Canceled, $t->status);
        $this->assertSame('Canceled', $t->status->loginSheetLabel());

        $this->expectException(ValidationException::class);
        $this->wf->claim($t, User::factory()->staff()->create());
    }

    public function test_walk_in_without_account_is_logged_and_assisted(): void
    {
        $staff = User::factory()->staff()->create();

        $t = $this->wf->logWalkIn($staff, [
            'client_type' => 'visitor', 'client_id_number' => null, 'client_last_name' => 'Reyes', 'client_first_name' => 'Ana',
            'client_middle_initial' => 'M.', 'client_sex' => 'F', 'client_contact_number' => '09171234567', 'requester_id' => null,
        ], ['category_id' => $this->cat('others'), 'details' => ['specify' => 'Wi-Fi password for seminar']]);

        $this->assertNull($t->requester_id);
        $this->assertSame($staff->id, $t->logged_by_id);
        $this->assertSame($staff->id, $t->assigned_to_id);
        $this->assertSame(TicketStatus::Accepted, $t->status);
        $this->assertSame('Reyes, Ana M.', $t->client_name);
        $this->assertSame('Others (Please specify): Wi-Fi password for seminar', $t->subject);
    }

    public function test_name_guessing_handles_compound_surnames(): void
    {
        $this->assertSame(['first_name' => 'Juan', 'middle_initial' => 'P', 'last_name' => 'Dela Cruz'], TicketWorkflow::guessName('Juan P. Dela Cruz'));
        $this->assertSame(['first_name' => 'Crishelle Mae', 'middle_initial' => null, 'last_name' => 'Canare'], TicketWorkflow::guessName('Crishelle Mae Canare'));
    }
}
