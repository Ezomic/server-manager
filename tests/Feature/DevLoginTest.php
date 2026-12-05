<?php

declare(strict_types=1);

use App\Models\User;

beforeEach(function () {
    config(['app.dev_login_enabled' => true]);
});

it('logs in as the dev user when enabled, local and from loopback', function () {
    $this->post(route('dev-login'))
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();
    expect(User::where('email', 'dev@server-manager.test')->exists())->toBeTrue();
});

it('accepts an IPv6 loopback client', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '::1'])
        ->post(route('dev-login'))
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticated();
});

it('reuses the existing dev user on subsequent logins', function () {
    $this->post(route('dev-login'));
    $first = User::where('email', 'dev@server-manager.test')->sole();

    auth()->logout();
    $this->post(route('dev-login'));

    expect(User::where('email', 'dev@server-manager.test')->count())->toBe(1)
        ->and(auth()->id())->toBe($first->id);
});

it('is unavailable when the flag is off', function () {
    config(['app.dev_login_enabled' => false]);

    $this->post('/dev-login')->assertNotFound();

    $this->assertGuest();
});

it('is unavailable outside local and testing environments', function () {
    app()->instance('env', 'production');

    $this->post('/dev-login')->assertNotFound();

    $this->assertGuest();
});

it('is unavailable from a non-loopback client', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->post('/dev-login')
        ->assertNotFound();

    $this->assertGuest();
});

it('hides the dev login button unless dev login is allowed', function () {
    $this->get(route('login'))
        ->assertInertia(fn ($page) => $page->where('devLoginEnabled', true));

    config(['app.dev_login_enabled' => false]);

    $this->get(route('login'))
        ->assertInertia(fn ($page) => $page->where('devLoginEnabled', false));
});
