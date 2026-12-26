<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered_with_security_headers(): void
    {
        $response = $this->get(route('login'));

        $response->assertStatus(200)
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('auth.user', null)
                ->where('appName', config('app.name'))
            );
    }

    public function test_users_can_authenticate_with_valid_credentials_and_normalized_email(): void
    {
        $user = User::factory()->create([
            'email' => 'operator@spartacolt.local',
        ]);

        $this->get(route('login'));
        $initialSessionId = session()->getId();

        $response = $this->post(route('login.store'), [
            'email' => '  OPERATOR@SPARTACOLT.LOCAL  ',
            'password' => 'password',
            'remember' => true,
        ]);

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($initialSessionId, session()->getId());
        $response->assertRedirect(route('dashboard'))
            ->assertCookie(Auth::guard('web')->getRecallerName());
    }

    public function test_remember_cookie_is_not_set_when_remember_is_unchecked(): void
    {
        $user = User::factory()->create([
            'email' => 'operator@spartacolt.local',
        ]);

        $response = $this->post(route('login.store'), [
            'email' => 'operator@spartacolt.local',
            'password' => 'password',
            'remember' => false,
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard'))
            ->assertCookieMissing(Auth::guard('web')->getRecallerName());
    }

    public function test_users_cannot_authenticate_with_invalid_password_or_non_existent_email(): void
    {
        User::factory()->create([
            'email' => 'operator@spartacolt.local',
        ]);

        $wrongPasswordResponse = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'operator@spartacolt.local',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $wrongPasswordResponse->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $wrongPasswordErrors = session('errors')->get('email');

        $nonExistentResponse = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'nobody@spartacolt.local',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $nonExistentResponse->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $nonExistentErrors = session('errors')->get('email');

        $this->assertSame([trans('auth.failed')], $wrongPasswordErrors);
        $this->assertSame($wrongPasswordErrors, $nonExistentErrors);
    }

    public function test_login_validates_required_fields(): void
    {
        $missingBoth = $this->from(route('login'))->post(route('login.store'), []);
        $missingBoth->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();

        $missingEmail = $this->from(route('login'))->post(route('login.store'), [
            'password' => 'password',
        ]);
        $missingEmail->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $missingPassword = $this->from(route('login'))->post(route('login.store'), [
            'email' => 'operator@spartacolt.local',
        ]);
        $missingPassword->assertRedirect(route('login'))
            ->assertSessionHasErrors('password');
    }

    public function test_login_is_rate_limited_after_five_failed_attempts_and_uppercase_does_not_bypass(): void
    {
        Event::fake([Lockout::class]);

        User::factory()->create([
            'email' => 'operator@spartacolt.local',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), [
                'email' => 'operator@spartacolt.local',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $response = $this->post(route('login.store'), [
            'email' => 'OPERATOR@SPARTACOLT.LOCAL',
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
        Event::assertDispatched(Lockout::class);

        RateLimiter::clear('operator@spartacolt.local|127.0.0.1');
    }

    public function test_successful_login_clears_rate_limiter(): void
    {
        User::factory()->create([
            'email' => 'operator@spartacolt.local',
        ]);

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('login.store'), [
                'email' => 'operator@spartacolt.local',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $this->assertSame(4, RateLimiter::attempts('operator@spartacolt.local|127.0.0.1'));

        $this->post(route('login.store'), [
            'email' => 'operator@spartacolt.local',
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(0, RateLimiter::attempts('operator@spartacolt.local|127.0.0.1'));
    }

    public function test_coarse_ip_throttle_returns_429_on_excessive_login_requests(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post(route('login.store'), [
                'email' => "user{$i}@spartacolt.local",
                'password' => 'wrong-password',
            ])->assertStatus(302);
        }

        $this->post(route('login.store'), [
            'email' => 'user20@spartacolt.local',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    public function test_authenticated_users_can_view_dashboard_and_logout_invalidates_session(): void
    {
        $user = User::factory()->create();

        $dashboardResponse = $this->actingAs($user)->get(route('dashboard'));
        $dashboardResponse->assertStatus(200)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Index')
                ->where('auth.user.id', $user->id)
                ->where('auth.user.email', $user->email)
            );

        $sessionIdBeforeLogout = session()->getId();
        $csrfBeforeLogout = csrf_token();

        $logoutResponse = $this->actingAs($user)->post(route('logout'));
        $this->assertGuest();
        $this->assertNotSame($sessionIdBeforeLogout, session()->getId());
        $this->assertNotSame($csrfBeforeLogout, csrf_token());
        $logoutResponse->assertRedirect(route('login'));

        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_get_logout_returns_method_not_allowed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/logout')
            ->assertStatus(405);
    }

    public function test_guests_are_redirected_to_login_from_dashboard(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_users_are_redirected_from_login_to_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_home_route_redirects_guests_to_login_and_authenticated_users_to_dashboard(): void
    {
        $this->get(route('home'))
            ->assertRedirect(route('login'));

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertRedirect(route('dashboard'));
    }
}
