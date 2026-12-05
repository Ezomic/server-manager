<?php

declare(strict_types=1);

use App\Models\Metric;
use App\Models\Server;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('generates an install script with a fresh token', function () {
    $server = Server::factory()->create();

    $response = $this->post(route('servers.agent-script', $server))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/x-shellscript; charset=UTF-8');

    $token = tokenFromScript((string) $response->getContent());

    expect($response->getContent())->toContain('servermanager-agent.timer')
        ->and($server->refresh()->agent_token_hash)->toBe(hash('sha256', $token));
});

it('stores only a hash of the agent token', function () {
    $server = Server::factory()->create();

    $token = tokenFromScript((string) $this->post(route('servers.agent-script', $server))->getContent());

    expect($server->refresh()->agent_token_hash)
        ->not->toBe($token)
        ->toHaveLength(64);
});

it('revokes the previous token when regenerating', function () {
    $server = Server::factory()->create();

    $this->post(route('servers.agent-script', $server));
    $first = $server->refresh()->agent_token_hash;

    $this->post(route('servers.agent-script', $server));

    expect($server->refresh()->agent_token_hash)->not->toBe($first);
});

it('shows server detail with metrics', function () {
    $server = Server::factory()->create();
    Metric::factory()->count(3)->create(['server_id' => $server->id]);

    $this->get(route('servers.show', $server))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('servers/Show')
            ->has('metrics', 3)
            ->where('latestMetric.server_id', $server->id));
});

it('never exposes the agent token on the show page', function () {
    $server = Server::factory()->create();
    $token = tokenFromScript((string) $this->post(route('servers.agent-script', $server))->getContent());

    $this->get(route('servers.show', $server->refresh()))
        ->assertOk()
        ->assertDontSee($token)
        ->assertDontSee((string) $server->agent_token_hash);
});

function tokenFromScript(string $script): string
{
    preg_match('/__TOKEN__\|([A-Za-z0-9]{48})\|/', $script, $matches);

    return $matches[1];
}
