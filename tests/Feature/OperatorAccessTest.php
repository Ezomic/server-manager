<?php

declare(strict_types=1);

use App\Models\Server;
use App\Models\User;

it('has no public registration', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Visitor',
        'email' => 'visitor@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    expect(User::count())->toBe(0);
});

it('forbids an account that is not an operator', function () {
    $server = Server::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertForbidden();
    $this->get(route('servers.index'))->assertForbidden();
    $this->get(route('servers.show', $server))->assertForbidden();
    $this->get(route('ssh-keys.index'))->assertForbidden();
    $this->delete(route('servers.destroy', $server))->assertForbidden();

    expect(Server::count())->toBe(1);
});

it('lets an operator in', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('servers.index'))->assertOk();
});

it('sends an unverified operator to verify the email address', function () {
    $this->actingAs(User::factory()->admin()->unverified()->create());

    $this->get(route('servers.index'))->assertRedirect(route('verification.notice'));
});

it('creates an operator from the console', function () {
    $this->artisan('admin:create', ['email' => 'ops@example.com', 'name' => 'Ops'])
        ->expectsQuestion('Password', 'a long operator password')
        ->assertSuccessful();

    expect(User::where('email', 'ops@example.com')->sole())
        ->is_admin->toBeTrue()
        ->email_verified_at->not->toBeNull();
});

it('promotes an existing account from the console', function () {
    $user = User::factory()->create();

    $this->artisan('admin:create', ['email' => $user->email])->assertSuccessful();

    expect($user->fresh()?->is_admin)->toBeTrue();
});
