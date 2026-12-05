<?php

declare(strict_types=1);

use App\Exceptions\RefusedSshCommandException;
use App\Models\Server;
use App\Models\SshKey;
use App\Models\User;
use App\Services\Ssh\SshClient;
use Spatie\Ssh\Ssh;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
});

function serverPayload(array $overrides = []): array
{
    return [
        'name' => 'web-1',
        'hostname' => 'web-1.example.com',
        'port' => 22,
        'ssh_user' => 'deploy',
        'type' => 'web',
        ...$overrides,
    ];
}

it('refuses hostnames that reach the panel itself', function (string $hostname) {
    $this->post(route('servers.store'), serverPayload(['hostname' => $hostname]))
        ->assertSessionHasErrors('hostname');

    expect(Server::count())->toBe(0);
})->with([
    'localhost', 'LOCALHOST', 'local', 'app.localhost', '127.0.0.1', '127.0.1.1', '0.0.0.0', '::1',
    '169.254.169.254', '127.1', '2130706433', '0x7f000001',
]);

it('refuses the panel\'s own hostname', function () {
    config(['app.url' => 'https://servers.example.com']);

    $this->post(route('servers.store'), serverPayload(['hostname' => 'Servers.Example.com']))
        ->assertSessionHasErrors('hostname');
});

it('refuses hostnames that would inject into the ssh command line', function (string $hostname) {
    $this->post(route('servers.store'), serverPayload(['hostname' => $hostname]))
        ->assertSessionHasErrors('hostname');
})->with(['x; touch /tmp/pwned #', 'host$(id)', '-oProxyCommand=id', 'a b']);

it('refuses ssh users that would inject into the ssh command line', function (string $user) {
    $this->post(route('servers.store'), serverPayload(['ssh_user' => $user]))
        ->assertSessionHasErrors('ssh_user');
})->with(['x; touch /tmp/pwned #', 'root@evil', '-oProxyCommand=id', 'Root', '']);

it('accepts ordinary remote hosts', function (string $hostname) {
    $this->post(route('servers.store'), serverPayload(['hostname' => $hostname]))
        ->assertSessionHasNoErrors();
})->with(['10.0.0.1', '192.168.1.20', '135.181.251.55', '2a01:4f9:c010::1', 'web-1.example.com', 'web1']);

it('refuses a deployment script that ends the ssh heredoc', function () {
    $server = Server::factory()->create();

    $this->post(route('servers.deployment-scripts.store', $server), [
        'name' => 'escape',
        'script' => "echo remote\nEOF-SPATIE-SSH\ntouch /tmp/pwned",
    ])->assertSessionHasErrors('script');

    expect($server->deploymentScripts()->count())->toBe(0);
});

it('refuses to run anything for a server stored with a local target', function (array $attributes) {
    $server = Server::factory()->create(['ssh_key_id' => SshKey::factory()->create()->id]);
    $server->forceFill($attributes)->save();

    app(SshClient::class)->run($server, 'id');
})->with([
    'localhost' => [['hostname' => 'localhost']],
    'loopback ip' => [['hostname' => '127.0.0.1']],
    'numeric loopback' => [['hostname' => '127.1']],
    'injected host' => [['hostname' => 'x; id #']],
    'injected user' => [['ssh_user' => 'x; id #']],
])->throws(RefusedSshCommandException::class);

it('refuses to run a command that ends the ssh heredoc', function () {
    $server = Server::factory()->create(['ssh_key_id' => SshKey::factory()->create()->id]);

    app(SshClient::class)->run($server, "true\nEOF-SPATIE-SSH\nid");
})->throws(RefusedSshCommandException::class);

it('quotes user and host in the ssh command line', function () {
    $server = Server::factory()->make(['hostname' => '10.0.0.5', 'ssh_user' => 'deploy']);

    $client = new class extends SshClient
    {
        public function build(Server $server): Ssh
        {
            return $this->connection($server, '/tmp/key', '/tmp/known_hosts');
        }
    };

    expect($client->build($server)->getExecuteCommand('true'))
        ->toContain("'deploy'@'10.0.0.5'")
        ->toContain("-i '/tmp/key'")
        ->toContain('EOF-SPATIE-SSH');
});
