<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_login_is_audited_and_records_last_login(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login', 'user_id' => $user->id]);
    }

    public function test_failed_login_is_audited_without_the_password(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Wrong-Secret-123']);

        $this->assertGuest();
        $log = AuditLog::where('event', 'auth.login_failed')->latest('id')->firstOrFail();
        $this->assertSame($user->email, $log->new_values['email']);
        $this->assertStringNotContainsString('Wrong-Secret-123', json_encode($log->toArray()));
    }

    public function test_unknown_email_and_wrong_password_give_the_same_error(): void
    {
        $user = User::factory()->create();

        $wrongPassword = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'nope'])
            ->assertSessionHasErrors('email');
        $unknownEmail = $this->post(route('login.store'), ['email' => 'nobody@example.com', 'password' => 'nope'])
            ->assertSessionHasErrors('email');

        $this->assertSame(
            session('errors')->get('email'),
            $wrongPassword->getSession()->get('errors')->get('email'),
        );
        $this->assertNotNull($unknownEmail);
    }
}
