<?php

namespace Tests\Feature\Auth;

use App\Mail\ResetPasswordMail;
use App\Models\User;
use App\Notifications\SpartaResetPasswordNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_screen_can_be_rendered(): void
    {
        $this->get(route('password.request'))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));
    }

    public function test_reset_link_returns_same_neutral_status_for_existing_and_non_existing_users(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'operator@spartacolt.local',
        ]);

        $existingResponse = $this->post(route('password.email'), [
            'email' => 'operator@spartacolt.local',
        ]);

        Notification::assertSentTo($user, SpartaResetPasswordNotification::class);
        $existingResponse->assertSessionHas(
            'status',
            'If an account exists for that email address, a password reset link has been sent.'
        );

        $missingResponse = $this->post(route('password.email'), [
            'email' => 'missing@spartacolt.local',
        ]);

        $missingResponse->assertSessionHas(
            'status',
            'If an account exists for that email address, a password reset link has been sent.'
        );
    }

    public function test_forgot_password_validates_email_field(): void
    {
        $this->from(route('password.request'))
            ->post(route('password.email'), [])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('email');

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'not-an-email'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHasErrors('email');
    }

    public function test_reset_password_screen_sets_no_referrer_policy_and_resets_password_and_clears_sessions(): void
    {
        Notification::fake();
        Event::fake([PasswordReset::class]);

        config(['session.driver' => 'database']);

        $user = User::factory()->create([
            'email' => 'operator@spartacolt.local',
        ]);

        DB::table(config('session.table', 'sessions'))->insert([
            'id' => 'existing-session-id',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('test'),
            'last_activity' => now()->timestamp,
        ]);

        $this->post(route('password.email'), [
            'email' => $user->email,
        ]);

        $capturedToken = '';

        Notification::assertSentTo($user, SpartaResetPasswordNotification::class, function (SpartaResetPasswordNotification $notification) use ($user, &$capturedToken): bool {
            $capturedToken = $notification->token;

            $screenResponse = $this->get(route('password.reset', [
                'token' => $notification->token,
                'email' => $user->email,
            ]));

            $screenResponse->assertStatus(200)
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Auth/ResetPassword')
                    ->where('token', $notification->token)
                    ->where('email', $user->email)
                );

            $resetResponse = $this->post(route('password.update'), [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'NewSpartaPass1',
                'password_confirmation' => 'NewSpartaPass1',
            ]);

            $resetResponse->assertRedirect(route('login'))
                ->assertSessionHas('status');

            return true;
        });

        $user->refresh();
        $this->assertTrue(Hash::check('NewSpartaPass1', $user->password));
        Event::assertDispatched(PasswordReset::class);

        $this->assertDatabaseMissing(config('session.table', 'sessions'), [
            'user_id' => $user->id,
        ]);

        // Token is invalidated after use.
        $this->post(route('password.update'), [
            'token' => $capturedToken,
            'email' => $user->email,
            'password' => 'AnotherPass123',
            'password_confirmation' => 'AnotherPass123',
        ])->assertSessionHasErrors('email');

        // User can log in with the new password.
        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'NewSpartaPass1',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_reset_password_validates_required_and_mismatched_fields(): void
    {
        $this->post(route('password.update'), [])
            ->assertSessionHasErrors(['token', 'email', 'password']);

        $this->post(route('password.update'), [
            'token' => 'some-token',
            'email' => 'operator@spartacolt.local',
            'password' => 'NewSpartaPass1',
            'password_confirmation' => 'DifferentPass1',
        ])->assertSessionHasErrors('password');
    }

    public function test_password_reset_rejects_invalid_and_expired_tokens(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'email' => 'operator@spartacolt.local',
        ]);

        $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'NewSpartaPass1',
            'password_confirmation' => 'NewSpartaPass1',
        ])->assertSessionHasErrors('email');

        $this->post(route('password.email'), [
            'email' => $user->email,
        ]);

        $capturedToken = '';
        Notification::assertSentTo($user, SpartaResetPasswordNotification::class, function (SpartaResetPasswordNotification $notification) use (&$capturedToken): bool {
            $capturedToken = $notification->token;

            return true;
        });

        DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->update(['created_at' => now()->subMinutes(120)]);

        $this->post(route('password.update'), [
            'token' => $capturedToken,
            'email' => $user->email,
            'password' => 'NewSpartaPass1',
            'password_confirmation' => 'NewSpartaPass1',
        ])->assertSessionHasErrors('email');
    }

    public function test_password_reset_rejects_weak_passwords(): void
    {
        $response = $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => 'operator@spartacolt.local',
            'password' => 'weak',
            'password_confirmation' => 'weak',
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_forgot_password_ignores_spoofed_host_header_and_uses_app_url(): void
    {
        Notification::fake();
        config(['app.url' => 'https://sparta.example.test']);

        $user = User::factory()->create([
            'email' => 'operator@spartacolt.local',
        ]);

        $this->withHeaders(['Host' => 'evil.example.com'])
            ->post(route('password.email'), [
                'email' => $user->email,
            ])
            ->assertSessionHas('status');

        Notification::assertSentTo($user, SpartaResetPasswordNotification::class, function (SpartaResetPasswordNotification $notification) use ($user): bool {
            $mailable = $notification->toMail($user);

            $this->assertInstanceOf(ResetPasswordMail::class, $mailable);
            $this->assertStringStartsWith('https://sparta.example.test/reset-password/', $mailable->resetUrl);
            $this->assertStringNotContainsString('evil.example.com', $mailable->resetUrl);

            return true;
        });
    }

    public function test_reset_password_notification_builds_mailable_with_embedded_logo_and_branding(): void
    {
        $user = User::factory()->create([
            'name' => 'Alex Mercer',
            'email' => 'alex@spartacolt.local',
        ]);

        $notification = new SpartaResetPasswordNotification('sample-reset-token');
        $mailable = $notification->toMail($user);

        $this->assertInstanceOf(ResetPasswordMail::class, $mailable);
        $this->assertTrue($mailable->hasTo($user->email));
        $mailable->assertHasSubject('Desqoo Olympus — Reset Password Notification');

        $mailable->assertSeeInHtml('Desqoo Olympus');
        $mailable->assertSeeInHtml('PRODUCTION MANAGEMENT');
        $mailable->assertSeeInHtml('Alex Mercer');
        $mailable->assertSeeInHtml('alt="Desqoo Olympus Logo"', false);
        $mailable->assertSeeInHtml('data:image/png;base64,', false);
        $mailable->assertSeeInHtml($mailable->resetUrl);
        $this->assertFileExists(public_path('images/desqoo-olympus-logo.png'));
    }

    public function test_array_email_input_returns_validation_error_instead_of_server_error(): void
    {
        $this->postJson(route('password.email'), [
            'email' => ['operator@spartacolt.local'],
        ])->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson(route('login.store'), [
            'email' => ['operator@spartacolt.local'],
            'password' => 'SpartaPass1',
        ])->assertStatus(422)->assertJsonValidationErrors('email');
    }
}
