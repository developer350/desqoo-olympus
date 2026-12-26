<?php

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

test('inactive user cannot log in', function () {
    $inactiveUser = User::factory()->inactive()->create([
        'password' => Hash::make('StrongPass1'),
    ]);

    $this->post(route('login.store'), [
        'email' => $inactiveUser->email,
        'password' => 'StrongPass1',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('successful login updates last_login_at without changing updated_at', function () {
    $originalUpdatedAt = Carbon::parse('2026-01-01 10:00:00');

    $user = User::factory()->create([
        'password' => Hash::make('StrongPass1'),
        'last_login_at' => null,
    ]);

    DB::table('users')->where('id', $user->id)->update([
        'updated_at' => $originalUpdatedAt->toDateTimeString(),
    ]);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'StrongPass1',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);

    $fresh = $user->fresh();
    expect($fresh->last_login_at)->not->toBeNull();
    expect($fresh->updated_at->toDateTimeString())->toBe($originalUpdatedAt->toDateTimeString());
});

test('guest password reset is blocked for inactive users', function () {
    Notification::fake();

    $inactiveUser = User::factory()->inactive()->create([
        'password' => Hash::make('OriginalPass1'),
    ]);

    // Forgot password does not send notification to inactive user
    $this->post(route('password.email'), [
        'email' => $inactiveUser->email,
    ])->assertRedirect();

    Notification::assertNothingSent();

    // Even if a token existed, Password::reset rejects inactive user
    $token = Password::broker()->createToken($inactiveUser);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => $inactiveUser->email,
        'password' => 'NewStrongPass1',
        'password_confirmation' => 'NewStrongPass1',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('OriginalPass1', $inactiveUser->fresh()->password))->toBeTrue();
});

test('deactivating a user invalidates active sessions under array driver', function () {
    config(['session.driver' => 'array']);

    $superAdmin = User::factory()->superAdmin()->create();
    $target = User::factory()->create(['is_active' => true]);
    $oldRememberToken = $target->remember_token;

    $this->actingAs($superAdmin)
        ->patch(route('users.update', $target), ['is_active' => false])
        ->assertRedirect();

    expect($target->fresh()->remember_token)->not->toBe($oldRememberToken);

    // Deactivated user's next request is logged out and redirected to login
    $this->actingAs($target->fresh())
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();

    // JSON request returns 401
    $this->actingAs($target->fresh())
        ->getJson(route('dashboard'))
        ->assertStatus(401)
        ->assertJson(['message' => 'Your account is no longer active.']);
});

test('deactivating a user deletes database session rows and invalidates session under database driver', function () {
    config(['session.driver' => 'database']);

    $superAdmin = User::factory()->superAdmin()->create();
    $target = User::factory()->create(['is_active' => true]);

    DB::table(config('session.table', 'sessions'))->insert([
        'id' => 'test-session-id-123',
        'user_id' => $target->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'PestTest',
        'payload' => base64_encode('test'),
        'last_activity' => time(),
    ]);

    expect(DB::table(config('session.table', 'sessions'))->where('user_id', $target->id)->count())->toBe(1);

    $this->actingAs($superAdmin)
        ->patch(route('users.update', $target), ['is_active' => false])
        ->assertRedirect();

    expect(DB::table(config('session.table', 'sessions'))->where('user_id', $target->id)->count())->toBe(0);
});

test('session_version invalidates prior session under array driver even if user is re-activated', function () {
    config(['session.driver' => 'array']);

    $superAdmin = User::factory()->superAdmin()->create();
    $target = User::factory()->create([
        'is_active' => true,
        'password' => Hash::make('StrongPass1'),
    ]);

    // Target logs in and receives session_version = 1 in session
    $this->post(route('login.store'), [
        'email' => $target->email,
        'password' => 'StrongPass1',
    ])->assertRedirect(route('dashboard', absolute: false));

    $staleSessionVersion = session('auth.session_version');
    expect($staleSessionVersion)->toBe(1);

    // Clear target's session before acting as a separate admin user
    $this->flushSession();

    // Admin deactivates and then re-activates target (increments session_version to 2)
    $this->actingAs($superAdmin)
        ->patch(route('users.update', $target), ['is_active' => false])
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->actingAs($superAdmin)
        ->patch(route('users.update', $target), ['is_active' => true])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($target->fresh()->session_version)->toBe(2);

    // Target's stale session with auth.session_version = 1 is still rejected even though user is active again
    $this->actingAs($target->fresh())
        ->withSession(['auth.session_version' => $staleSessionVersion])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});
