<?php

use App\Enums\UserRole;
use App\Mail\UserActivatedMail;
use App\Mail\UserDeactivatedMail;
use App\Models\User;
use App\Notifications\SpartaResetPasswordNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

test('super admin can list users with search including wildcards, role and status filters, sorting, and pagination', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'name' => 'Root Super Admin',
        'email' => 'root@desqoosparta.local',
    ]);

    User::factory()->create([
        'name' => 'Alice 100% Operator',
        'email' => 'alice_100@desqoosparta.local',
        'role' => UserRole::Operator,
        'is_active' => true,
    ]);

    User::factory()->create([
        'name' => 'Bob Supervisor',
        'email' => 'bob@desqoosparta.local',
        'role' => UserRole::Supervisor,
        'is_active' => false,
    ]);

    User::factory()->count(14)->create([
        'role' => UserRole::Viewer,
        'is_active' => true,
    ]);

    // Default listing + per_page = 10
    $this->actingAs($superAdmin)
        ->get(route('users.index', ['per_page' => 10]))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Users/Index')
            ->has('users.data', 10)
            ->where('users.meta.per_page', 10)
            ->where('summary.total', 17)
            ->where('summary.active', 16)
            ->where('summary.inactive', 1)
            ->where('summary.admins', 1)
        );

    // Search with literal '%' wildcard should only match Alice 100% Operator
    $this->actingAs($superAdmin)
        ->get(route('users.index', ['search' => '100%']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.email', 'alice_100@desqoosparta.local')
        );

    // Search with literal '_' wildcard should only match alice_100
    $this->actingAs($superAdmin)
        ->get(route('users.index', ['search' => 'alice_100']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.email', 'alice_100@desqoosparta.local')
        );

    // Role & status filter
    $this->actingAs($superAdmin)
        ->get(route('users.index', ['role' => UserRole::Supervisor->value, 'status' => 'inactive']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 1)
            ->where('users.data.0.email', 'bob@desqoosparta.local')
        );

    // Sorting ascending by name
    $sortedResponse = $this->actingAs($superAdmin)
        ->get(route('users.index', ['sort' => 'name', 'direction' => 'asc', 'per_page' => 25]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.sort', 'name')
            ->where('filters.direction', 'asc')
        );

    $sortedNames = collect($sortedResponse->viewData('page')['props']['users']['data'])
        ->pluck('name')
        ->all();
    $expectedNames = $sortedNames;
    sort($expectedNames, SORT_STRING | SORT_FLAG_CASE);
    expect($sortedNames)->toBe($expectedNames);

    // Array query parameter should not throw 500
    $this->actingAs($superAdmin)
        ->get('/users?search[]=x&role[]=admin&status[]=active&sort[]=name&direction[]=asc&per_page[]=10')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Users/Index')
            ->where('filters.search', '')
            ->where('filters.role', '')
            ->where('filters.status', 'all')
        );
});

test('super admin can create a user and validation rejects duplicate email and weak passwords', function () {
    $superAdmin = User::factory()->superAdmin()->create();

    $this->actingAs($superAdmin)
        ->post(route('users.store'), [
            'name' => 'New Operator',
            'email' => '  New.Operator@DesqooSparta.local ',
            'role' => UserRole::Operator->value,
            'is_active' => true,
            'password' => 'StrongPass1',
            'password_confirmation' => 'StrongPass1',
        ])
        ->assertRedirect();

    $created = User::query()->where('email', 'new.operator@desqoosparta.local')->first();
    expect($created)->not->toBeNull();
    expect($created->role)->toBe(UserRole::Operator);
    expect($created->is_active)->toBeTrue();
    expect($created->is_system)->toBeFalse();

    // Duplicate email
    $this->actingAs($superAdmin)
        ->post(route('users.store'), [
            'name' => 'Duplicate',
            'email' => 'new.operator@desqoosparta.local',
            'role' => UserRole::Operator->value,
            'is_active' => true,
            'password' => 'StrongPass1',
            'password_confirmation' => 'StrongPass1',
        ])
        ->assertSessionHasErrors('email');

    // Weak password & missing fields
    $this->actingAs($superAdmin)
        ->post(route('users.store'), [
            'name' => '',
            'email' => 'weak@desqoosparta.local',
            'role' => UserRole::Operator->value,
            'password' => 'weak',
            'password_confirmation' => 'mismatch',
        ])
        ->assertSessionHasErrors(['name', 'password']);

    // Password exceeding 72 chars rejected (SEC-009)
    $longPass = str_repeat('Aa1', 25); // 75 chars
    $this->actingAs($superAdmin)
        ->post(route('users.store'), [
            'name' => 'Long Pass',
            'email' => 'longpass@desqoosparta.local',
            'role' => UserRole::Operator->value,
            'password' => $longPass,
            'password_confirmation' => $longPass,
        ])
        ->assertSessionHasErrors('password');
});

test('updating user profile preserves existing password and rejects duplicate email', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $other = User::factory()->create(['email' => 'other@desqoosparta.local']);
    $target = User::factory()->create([
        'name' => 'Old Name',
        'email' => 'target@desqoosparta.local',
        'password' => Hash::make('OriginalPass1'),
        'role' => UserRole::Operator,
    ]);

    $originalPasswordHash = $target->password;

    $this->actingAs($superAdmin)
        ->put(route('users.update', $target), [
            'name' => 'Updated Name',
            'email' => 'updated@desqoosparta.local',
            'role' => UserRole::Supervisor->value,
            'is_active' => true,
            'password' => 'ShouldBeIgnored1',
        ])
        ->assertRedirect();

    $target->refresh();
    expect($target->name)->toBe('Updated Name');
    expect($target->email)->toBe('updated@desqoosparta.local');
    expect($target->role)->toBe(UserRole::Supervisor);
    expect($target->password)->toBe($originalPasswordHash);

    // Duplicate email rejected
    $this->actingAs($superAdmin)
        ->put(route('users.update', $target), [
            'name' => 'Updated Name',
            'email' => $other->email,
            'role' => UserRole::Supervisor->value,
            'is_active' => true,
        ])
        ->assertSessionHasErrors('email');

    // Invalid status rejected instead of silently coerced (SEC-011)
    $this->actingAs($superAdmin)
        ->put(route('users.update', $target), [
            'name' => 'Updated Name',
            'email' => 'updated@desqoosparta.local',
            'role' => UserRole::Supervisor->value,
            'status' => 'bogus_status',
        ])
        ->assertSessionHasErrors('status');

    // Email change clears email_verified_at and password_reset_tokens (SEC-008)
    DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))->insert([
        'email' => 'updated@desqoosparta.local',
        'token' => 'stale-token',
        'created_at' => now(),
    ]);

    $this->actingAs($superAdmin)
        ->put(route('users.update', $target), [
            'name' => 'Updated Name',
            'email' => 'new-email@desqoosparta.local',
            'role' => UserRole::Supervisor->value,
            'is_active' => true,
        ])
        ->assertRedirect();

    expect($target->fresh()->email_verified_at)->toBeNull();
    expect(
        DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))
            ->where('email', 'updated@desqoosparta.local')
            ->count()
    )->toBe(0);
});

test('deleting user soft-deletes, blocks protected system accounts and last super admin, and handles fk constraints', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $systemUser = User::factory()->superAdmin()->system()->create();
    $regularUser = User::factory()->create();

    // Soft-delete regular user
    $this->actingAs($superAdmin)
        ->delete(route('users.destroy', $regularUser))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(User::withTrashed()->find($regularUser->id)->trashed())->toBeTrue();
    expect(User::withTrashed()->find($regularUser->id)->is_active)->toBeFalse();

    // Protected system account blocked with 403
    $this->actingAs($superAdmin)
        ->delete(route('users.destroy', $systemUser))
        ->assertForbidden();

    expect(User::query()->find($systemUser->id))->not->toBeNull();

    // System account role change blocked with 403
    $this->actingAs($superAdmin)
        ->put(route('users.update', $systemUser), [
            'name' => $systemUser->name,
            'email' => $systemUser->email,
            'role' => UserRole::Operator->value,
        ])
        ->assertForbidden();

    expect($systemUser->fresh()->role)->toBe(UserRole::SuperAdmin);

    // Last active SuperAdmin protection: when a second active SuperAdmin exists, they can be demoted,
    // leaving the remaining active SuperAdmin protected from self-demotion/deactivation/deletion (403).
    $systemUser->forceFill(['is_active' => false])->save();
    $otherSuperAdmin = User::factory()->superAdmin()->create(['is_active' => true]);

    $this->actingAs($superAdmin)
        ->put(route('users.update', $otherSuperAdmin), [
            'name' => $otherSuperAdmin->name,
            'email' => $otherSuperAdmin->email,
            'role' => UserRole::Operator->value,
            'is_active' => true,
        ])
        ->assertRedirect();

    expect($otherSuperAdmin->fresh()->role)->toBe(UserRole::Operator);

    $this->actingAs($superAdmin)
        ->put(route('users.update', $superAdmin), [
            'name' => $superAdmin->name,
            'email' => $superAdmin->email,
            'role' => UserRole::Operator->value,
            'is_active' => false,
        ])
        ->assertForbidden();

    expect($superAdmin->fresh()->role)->toBe(UserRole::SuperAdmin);
    expect($superAdmin->fresh()->is_active)->toBeTrue();

    // Test FK constraint handling on delete
    $fkUser = User::factory()->create();
    Schema::create('user_fk_test_records', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
    });

    // Enable SQLite foreign keys and insert referencing row
    DB::statement('PRAGMA foreign_keys = ON;');
    DB::table('user_fk_test_records')->insert(['user_id' => $fkUser->id]);

    // Soft delete itself doesn't trigger FK delete unless hard deleted, so this verifies normal soft delete works even with FK rows
    $this->actingAs($superAdmin)
        ->delete(route('users.destroy', $fkUser))
        ->assertRedirect();

    Schema::dropIfExists('user_fk_test_records');
});

test('send password reset link sends notification, hides token, enforces rate limit, rejects inactive user, and handles transport failure', function () {
    Notification::fake();

    $superAdmin = User::factory()->superAdmin()->create();
    $activeUser = User::factory()->create(['is_active' => true]);
    $inactiveUser = User::factory()->inactive()->create();

    // Valid active user
    $response = $this->actingAs($superAdmin)
        ->post(route('users.send-reset-link', $activeUser));

    $response->assertRedirect()
        ->assertSessionHas('success');

    expect($response->headers->get('Location'))->not->toContain('reset-password/');

    Notification::assertSentTo($activeUser, SpartaResetPasswordNotification::class);

    // Inactive user rejected
    $this->actingAs($superAdmin)
        ->postJson(route('users.send-reset-link', $inactiveUser))
        ->assertStatus(422)
        ->assertJson(['message' => 'Cannot send a password reset link to an inactive user.']);

    // Rate limiting (10/min)
    $rateLimitedAdmin = User::factory()->superAdmin()->create();

    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($rateLimitedAdmin)
            ->post(route('users.send-reset-link', $activeUser))
            ->assertRedirect();
    }

    $this->actingAs($rateLimitedAdmin)
        ->post(route('users.send-reset-link', $activeUser))
        ->assertStatus(429);

    // Transport failure handled honestly and cleans up orphaned reset token
    $brokerMock = Mockery::mock();
    $brokerMock->shouldReceive('sendResetLink')->once()->andThrow(new RuntimeException('SMTP down'));
    $brokerMock->shouldReceive('deleteToken')->once()->with(Mockery::on(fn ($u) => $u->is($activeUser)));
    Password::shouldReceive('broker')->twice()->andReturn($brokerMock);

    $this->actingAs($superAdmin)
        ->postJson(route('users.send-reset-link', $activeUser))
        ->assertStatus(500)
        ->assertJson(['message' => 'Unable to send password reset link due to a mail transport error.']);
});

test('role authorization blocks non-managers and enforces admin privilege boundaries', function () {
    $operator = User::factory()->create(['role' => UserRole::Operator]);
    $admin = User::factory()->admin()->create();
    $superAdmin = User::factory()->superAdmin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $systemUser = User::factory()->create(['is_system' => true]);
    $regularTarget = User::factory()->create(['role' => UserRole::Operator]);

    // Non-manager gets 403 on all endpoints
    $this->actingAs($operator)->get(route('users.index'))->assertForbidden();
    $this->actingAs($operator)->post(route('users.store'), [])->assertForbidden();
    $this->actingAs($operator)->put(route('users.update', $regularTarget), [])->assertForbidden();
    $this->actingAs($operator)->delete(route('users.destroy', $regularTarget))->assertForbidden();
    $this->actingAs($operator)->post(route('users.send-reset-link', $regularTarget))->assertForbidden();

    // Admin cannot assign privileged roles
    $this->actingAs($admin)
        ->post(route('users.store'), [
            'name' => 'Escalated',
            'email' => 'escalated@desqoosparta.local',
            'role' => UserRole::Admin->value,
            'password' => 'StrongPass1',
            'password_confirmation' => 'StrongPass1',
        ])
        ->assertForbidden();

    // Admin cannot mutate SuperAdmin, Admin, or System accounts
    $this->actingAs($admin)->put(route('users.update', $superAdmin), ['name' => 'Hacked'])->assertForbidden();
    $this->actingAs($admin)->put(route('users.update', $otherAdmin), ['name' => 'Hacked'])->assertForbidden();
    $this->actingAs($admin)->put(route('users.update', $systemUser), ['name' => 'Hacked'])->assertForbidden();
    $this->actingAs($admin)->delete(route('users.destroy', $otherAdmin))->assertForbidden();
    $this->actingAs($admin)->post(route('users.send-reset-link', $superAdmin))->assertForbidden();

    // Admin CAN manage non-privileged regular users
    $this->actingAs($admin)
        ->put(route('users.update', $regularTarget), [
            'name' => 'Managed By Admin',
            'email' => $regularTarget->email,
            'role' => UserRole::Supervisor->value,
            'is_active' => true,
        ])
        ->assertRedirect();

    expect($regularTarget->fresh()->role)->toBe(UserRole::Supervisor);
});

test('account status toggle works for regular users and blocks protected system accounts', function () {
    $superAdmin = User::factory()->superAdmin()->create();
    $systemUser = User::factory()->superAdmin()->system()->create();
    $regularUser = User::factory()->create(['is_active' => true]);

    $this->actingAs($superAdmin)
        ->patch(route('users.update', $regularUser), ['is_active' => false])
        ->assertRedirect();

    expect($regularUser->fresh()->is_active)->toBeFalse();

    $this->actingAs($superAdmin)
        ->patch(route('users.update', $regularUser), ['is_active' => true])
        ->assertRedirect();

    expect($regularUser->fresh()->is_active)->toBeTrue();

    // System account cannot be deactivated
    $this->actingAs($superAdmin)
        ->patch(route('users.update', $systemUser), ['is_active' => false])
        ->assertForbidden();

    expect($systemUser->fresh()->is_active)->toBeTrue();
});

test('own account restrictions return 403 for edit, delete, send reset link, and status toggle without modifying data', function () {
    $superAdmin = User::factory()->superAdmin()->create([
        'name' => 'Original Self Name',
        'is_active' => true,
    ]);

    // 1. Edit self
    $this->actingAs($superAdmin)
        ->put(route('users.update', $superAdmin), [
            'name' => 'Changed Self Name',
            'email' => $superAdmin->email,
            'role' => UserRole::Operator->value,
            'is_active' => true,
        ])
        ->assertForbidden();

    expect($superAdmin->fresh()->name)->toBe('Original Self Name');
    expect($superAdmin->fresh()->role)->toBe(UserRole::SuperAdmin);

    // 2. Toggle status on self
    $this->actingAs($superAdmin)
        ->patch(route('users.update', $superAdmin), ['is_active' => false])
        ->assertForbidden();

    expect($superAdmin->fresh()->is_active)->toBeTrue();

    // 3. Delete self
    $this->actingAs($superAdmin)
        ->delete(route('users.destroy', $superAdmin))
        ->assertForbidden();

    expect(User::query()->find($superAdmin->id))->not->toBeNull();

    // 4. Send reset link to self
    Notification::fake();
    $this->actingAs($superAdmin)
        ->post(route('users.send-reset-link', $superAdmin))
        ->assertForbidden();

    Notification::assertNothingSent();
});

test('deactivating an active user sends UserDeactivatedMail and non-deactivating updates do not', function () {
    Mail::fake();

    $superAdmin = User::factory()->superAdmin()->create();
    $activeUser = User::factory()->create([
        'name' => 'Active Operator',
        'email' => 'active-op@desqoosparta.local',
        'role' => UserRole::Operator,
        'is_active' => true,
    ]);
    $inactiveUser = User::factory()->create([
        'name' => 'Inactive Viewer',
        'email' => 'inactive-viewer@desqoosparta.local',
        'role' => UserRole::Viewer,
        'is_active' => false,
    ]);

    // 1. Updating non-status fields on an active user does NOT send deactivation email
    $this->actingAs($superAdmin)
        ->put(route('users.update', $activeUser), [
            'name' => 'Updated Active Operator',
            'email' => $activeUser->email,
            'role' => UserRole::Supervisor->value,
            'is_active' => true,
        ])
        ->assertRedirect();

    Mail::assertNotSent(UserDeactivatedMail::class);

    // 2. Updating an already-inactive user does NOT send deactivation email
    $this->actingAs($superAdmin)
        ->put(route('users.update', $inactiveUser), [
            'name' => 'Updated Inactive Viewer',
            'email' => $inactiveUser->email,
            'role' => UserRole::Viewer->value,
            'is_active' => false,
        ])
        ->assertRedirect();

    Mail::assertNotSent(UserDeactivatedMail::class);

    // 3. Activating (reactivating) an inactive user does NOT send deactivation email
    $this->actingAs($superAdmin)
        ->patch(route('users.update', $inactiveUser), ['is_active' => true])
        ->assertRedirect();

    Mail::assertNotSent(UserDeactivatedMail::class);

    // 4. Deactivating an active user via status toggle DOES send UserDeactivatedMail
    $this->actingAs($superAdmin)
        ->patch(route('users.update', $activeUser), ['is_active' => false])
        ->assertRedirect();

    Mail::assertSent(UserDeactivatedMail::class, function (UserDeactivatedMail $mail) use ($activeUser): bool {
        return $mail->hasTo($activeUser->email)
            && $mail->user->is($activeUser)
            && $mail->user->is_active === false;
    });
    Mail::assertSent(UserDeactivatedMail::class, 1);

    // 5. Deactivating an active user via full update DOES send UserDeactivatedMail
    $secondActiveUser = User::factory()->create([
        'name' => 'Second Active User',
        'email' => 'second-active@desqoosparta.local',
        'role' => UserRole::Operator,
        'is_active' => true,
    ]);

    $this->actingAs($superAdmin)
        ->put(route('users.update', $secondActiveUser), [
            'name' => 'Second Active User',
            'email' => $secondActiveUser->email,
            'role' => UserRole::Operator->value,
            'is_active' => false,
        ])
        ->assertRedirect();

    Mail::assertSent(UserDeactivatedMail::class, function (UserDeactivatedMail $mail) use ($secondActiveUser): bool {
        return $mail->hasTo($secondActiveUser->email)
            && $mail->user->is($secondActiveUser);
    });
    Mail::assertSent(UserDeactivatedMail::class, 2);
});

test('UserDeactivatedMail renders cleanly with branding, embedded logo, and user details', function () {
    $user = User::factory()->create([
        'name' => 'Alex Mercer',
        'email' => 'alex@desqoosparta.local',
        'is_active' => false,
    ]);

    $mailable = new UserDeactivatedMail($user);

    $mailable->assertHasSubject('Desqoo Olympus — Account Deactivated');
    $mailable->assertSeeInHtml('Desqoo Olympus');
    $mailable->assertSeeInHtml('PRODUCTION MANAGEMENT');
    $mailable->assertSeeInHtml('Hello Alex Mercer,');
    $mailable->assertSeeInHtml('alex@desqoosparta.local');
    $mailable->assertSeeInHtml('deactivated by an administrator');
    $mailable->assertSeeInHtml('alt="Desqoo Olympus Logo"', false);
    $mailable->assertSeeInHtml('data:image/png;base64,', false);
    expect(file_exists(public_path('images/desqoo-olympus-logo.png')))->toBeTrue();
});

test('activating an inactive user sends UserActivatedMail and non-activating updates or deactivations do not', function () {
    Mail::fake();

    $superAdmin = User::factory()->superAdmin()->create();
    $activeUser = User::factory()->create([
        'name' => 'Active Operator',
        'email' => 'active-op-act@desqoosparta.local',
        'role' => UserRole::Operator,
        'is_active' => true,
    ]);
    $inactiveUser = User::factory()->create([
        'name' => 'Inactive Viewer',
        'email' => 'inactive-viewer-act@desqoosparta.local',
        'role' => UserRole::Viewer,
        'is_active' => false,
    ]);

    // 1. Updating an already-active user does NOT send UserActivatedMail
    $this->actingAs($superAdmin)
        ->put(route('users.update', $activeUser), [
            'name' => 'Updated Active Operator',
            'email' => $activeUser->email,
            'role' => UserRole::Supervisor->value,
            'is_active' => true,
        ])
        ->assertRedirect();

    Mail::assertNotSent(UserActivatedMail::class);

    // 2. Deactivating an active user does NOT send UserActivatedMail
    $this->actingAs($superAdmin)
        ->patch(route('users.update', $activeUser), ['is_active' => false])
        ->assertRedirect();

    Mail::assertNotSent(UserActivatedMail::class);

    // 3. Updating an inactive user while keeping is_active=false does NOT send UserActivatedMail
    $this->actingAs($superAdmin)
        ->put(route('users.update', $inactiveUser), [
            'name' => 'Still Inactive Viewer',
            'email' => $inactiveUser->email,
            'role' => UserRole::Viewer->value,
            'is_active' => false,
        ])
        ->assertRedirect();

    Mail::assertNotSent(UserActivatedMail::class);

    // 4. Activating an inactive user via status toggle DOES send UserActivatedMail
    $this->actingAs($superAdmin)
        ->patch(route('users.update', $inactiveUser), ['is_active' => true])
        ->assertRedirect();

    Mail::assertSent(UserActivatedMail::class, function (UserActivatedMail $mail) use ($inactiveUser): bool {
        return $mail->hasTo($inactiveUser->email)
            && $mail->user->is($inactiveUser)
            && $mail->user->is_active === true;
    });
    Mail::assertSent(UserActivatedMail::class, 1);

    // 5. Activating another inactive user via full update DOES send UserActivatedMail
    $secondInactiveUser = User::factory()->create([
        'name' => 'Second Inactive User',
        'email' => 'second-inactive@desqoosparta.local',
        'role' => UserRole::Operator,
        'is_active' => false,
    ]);

    $this->actingAs($superAdmin)
        ->put(route('users.update', $secondInactiveUser), [
            'name' => 'Second Inactive User',
            'email' => $secondInactiveUser->email,
            'role' => UserRole::Operator->value,
            'is_active' => true,
        ])
        ->assertRedirect();

    Mail::assertSent(UserActivatedMail::class, function (UserActivatedMail $mail) use ($secondInactiveUser): bool {
        return $mail->hasTo($secondInactiveUser->email)
            && $mail->user->is($secondInactiveUser);
    });
    Mail::assertSent(UserActivatedMail::class, 2);

    // 6. Mail transport failure does not fail the HTTP response or roll back activation
    $thirdInactiveUser = User::factory()->create([
        'name' => 'Third Inactive User',
        'email' => 'third-inactive@desqoosparta.local',
        'role' => UserRole::Operator,
        'is_active' => false,
    ]);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP connection refused'));

    $this->actingAs($superAdmin)
        ->patch(route('users.update', $thirdInactiveUser), ['is_active' => true])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($thirdInactiveUser->fresh()->is_active)->toBeTrue();
});

test('UserActivatedMail renders cleanly with branding, embedded logo, user details, and sign-off', function () {
    $user = User::factory()->create([
        'name' => 'Alex Mercer',
        'email' => 'alex@desqoosparta.local',
        'is_active' => true,
    ]);

    $mailable = new UserActivatedMail($user);

    $mailable->assertHasSubject('Desqoo Olympus — Account Activated');
    $mailable->assertSeeInHtml('Desqoo Olympus');
    $mailable->assertSeeInHtml('PRODUCTION MANAGEMENT');
    $mailable->assertSeeInHtml('Hello Alex Mercer,');
    $mailable->assertSeeInHtml('alex@desqoosparta.local');
    $mailable->assertSeeInHtml('activated by an administrator');
    $mailable->assertSeeInHtml(rtrim((string) config('app.url'), '/').'/login', false);
    $mailable->assertSeeInHtml('Sign In');
    $mailable->assertSeeInHtml('Regards,');
    $mailable->assertSeeInHtml('Desqoo Olympus Team');
    $mailable->assertSeeInHtml('alt="Desqoo Olympus Logo"', false);
    $mailable->assertSeeInHtml('data:image/png;base64,', false);
    expect(file_exists(public_path('images/desqoo-olympus-logo.png')))->toBeTrue();
});
