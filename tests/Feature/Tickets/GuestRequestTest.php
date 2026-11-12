<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketResult;
use App\Enums\TicketSource;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\TicketWorkflow;
use Database\Seeders\TicketCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class GuestRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TicketCatalogSeeder::class);
        RateLimiter::clear('guest-ticket:ip:127.0.0.1');
    }

    /** Fills the form, then moves the clock forward like a human taking a few seconds. */
    private function fillForm($test, string $id = '26-LN-2171', bool $wait = true)
    {
        $test
            ->set('account', 'portal')
            ->set('client_type', 'student')
            ->set('client_first_name', 'Crishelle Mae')
            ->set('client_middle_initial', 'P')
            ->set('client_last_name', 'Canare')
            ->set('client_id_number', $id)
            ->set('client_sex', 'F')
            ->set('client_contact_number', '09181234567')
            ->set('consent', true);

        if ($wait) {
            $this->travel(10)->seconds();
        }

        return $test;
    }

    public function test_pages_are_public_and_linked_from_login(): void
    {
        $this->get(route('guest.account-help'))->assertOk()->assertSee('Can’t access your account?', false);
        $this->get(route('guest.track'))->assertOk();
        $this->get(route('login'))->assertSee(route('guest.account-help'));
    }

    public function test_locked_out_student_can_submit_a_password_reset_request(): void
    {
        RateLimiter::clear('guest-ticket:id:26-LN-2171');

        $component = $this->fillForm(Livewire::test('pages::guest.account-help'))
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('Request received');

        $ticket = Ticket::firstOrFail();
        $this->assertSame(TicketSource::Guest, $ticket->source);
        $this->assertNull($ticket->requester_id);
        $this->assertSame('password-reset', $ticket->category->slug);
        $this->assertSame('Canare, Crishelle Mae P.', $ticket->client_name);
        $this->assertSame('new', $ticket->status->value);
        $this->assertSame($ticket->ticket_number, $component->get('submittedNumber'));

        // The tracking code works and only its hash is stored.
        $code = $component->get('trackingCode');
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $code);
        $this->assertNotSame($code, $ticket->tracking_token_hash);
        $this->assertTrue(TicketWorkflow::findForTracking($ticket->ticket_number, strtolower($code))?->is($ticket));
        $this->assertNull(TicketWorkflow::findForTracking($ticket->ticket_number, 'WRONG123'));

        // It reaches the MIS queue.
        Livewire::actingAs(User::factory()->staff()->create())->test('pages::tickets.index')
            ->assertSee($ticket->ticket_number)
            ->assertSee('not logged in');
    }

    public function test_consent_and_required_fields_are_enforced(): void
    {
        $empty = Livewire::test('pages::guest.account-help');
        $this->travel(10)->seconds();
        $empty->call('submit')->assertHasErrors(['consent']);

        $this->fillForm(Livewire::test('pages::guest.account-help'))
            ->set('client_contact_number', '')
            ->set('client_id_number', 'bad id!')
            ->call('submit')
            ->assertHasErrors(['client_contact_number', 'client_id_number']);

        $this->assertSame(0, Ticket::count());
    }

    public function test_bots_are_silently_ignored(): void
    {
        $this->fillForm(Livewire::test('pages::guest.account-help'))
            ->set('website', 'http://spam.example')
            ->call('submit')
            ->assertSee('Request received'); // looks successful to the bot…

        $this->fillForm(Livewire::test('pages::guest.account-help'), wait: false)
            ->call('submit'); // submitted instantly

        $this->assertSame(0, Ticket::count()); // …but nothing is saved
    }

    public function test_repeated_requests_for_the_same_id_are_rate_limited(): void
    {
        RateLimiter::clear('guest-ticket:id:26-LN-9999');

        for ($i = 0; $i < 3; $i++) {
            $this->fillForm(Livewire::test('pages::guest.account-help'), '26-LN-9999')->call('submit')->assertHasNoErrors();
        }

        $this->fillForm(Livewire::test('pages::guest.account-help'), '26-LN-9999')
            ->call('submit')
            ->assertHasErrors(['client_id_number']);

        $this->assertSame(3, Ticket::count());
    }

    public function test_tracking_shows_status_and_mis_messages_but_never_internal_notes(): void
    {
        [$ticket, $code] = app(TicketWorkflow::class)->submitGuest([
            'account' => 'portal', 'client_type' => 'student', 'client_id_number' => '26-LN-0001',
            'client_last_name' => 'Dela Cruz', 'client_first_name' => 'Juan', 'client_sex' => 'M',
            'client_contact_number' => '09170000000',
        ]);

        $staff = User::factory()->staff()->create();
        $wf = app(TicketWorkflow::class);
        $wf->claim($ticket, $staff);
        $wf->addMessage($ticket, $staff, 'Please bring your school ID to the MIS office.');
        $wf->addInternalNote($ticket, $staff, 'INTERNAL: verified via registrar');
        $wf->recordResult($ticket, TicketResult::AccomplishedFirst, $staff, 'Password reset; temporary password given in person.');

        Livewire::test('pages::guest.track')
            ->set('number', $ticket->ticket_number)
            ->set('code', 'WRONGCODE')
            ->call('lookup')
            ->assertHasErrors('code')
            ->assertDontSee('Please bring your school ID');

        Livewire::test('pages::guest.track')
            ->set('number', $ticket->ticket_number)
            ->set('code', $code)
            ->call('lookup')
            ->assertHasNoErrors()
            ->assertSee('Completed')
            ->assertSee('Please bring your school ID')
            ->assertSee('Password reset; temporary password given in person.')
            ->assertDontSee('INTERNAL: verified');
    }

    public function test_tickets_from_logged_in_users_cannot_be_tracked_publicly(): void
    {
        $ticket = app(TicketWorkflow::class)->submit(User::factory()->create(), [
            'category_id' => TicketCategory::where('slug', 'password-reset')->value('id'),
            'description' => 'Logged-in request description.',
        ]);

        $this->assertNull($ticket->tracking_token_hash);
        $this->assertNull(TicketWorkflow::findForTracking($ticket->ticket_number, ''));
    }

    public function test_staff_see_an_identity_verification_warning(): void
    {
        [$ticket] = app(TicketWorkflow::class)->submitGuest([
            'account' => 'email', 'client_type' => 'faculty', 'client_id_number' => 'EMP-1',
            'client_last_name' => 'Santos', 'client_first_name' => 'Maria', 'client_sex' => 'F',
            'client_contact_number' => '09170000001', 'client_email' => 'maria@gmail.com',
        ]);

        $this->assertSame('account-access', $ticket->category->slug);
        $this->assertSame('Institutional email', $ticket->category_details[0]['value']);

        $this->actingAs(User::factory()->staff()->create())
            ->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee('verify identity first')
            ->assertSee('maria@gmail.com');
    }
}
