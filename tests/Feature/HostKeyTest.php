<?php

declare(strict_types=1);

use App\Models\Server;
use App\Models\SshKey;
use App\Models\User;
use App\Services\Ssh\SshClient;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Ssh\Ssh;
use Symfony\Component\Process\Process;

const HOST_KEY = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIApGHAe3PkrSMm1m0fw9JEHgQK7l6aW3GBr4Y6xUQ98l';
// As printed by `ssh-keygen -lf` for HOST_KEY.
const HOST_KEY_FINGERPRINT = 'SHA256:xDMnujgVC1VRAB7qkcU5u9y8MyBvNhd+fBc4P7Koj9k';

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
});

/** An SshClient whose ssh offers HOST_KEY: it writes it to the known_hosts file it was given. */
function clientOfferingHostKey(): SshClient
{
    return new class extends SshClient
    {
        public static ?string $command = null;

        protected function connection(Server $server, string $keyPath, string $knownHostsPath): Ssh
        {
            self::$command = parent::connection($server, $keyPath, $knownHostsPath)->getExecuteCommand('true');

            return new class($server->hostname, $knownHostsPath) extends Ssh
            {
                public function __construct(private string $hostname, private string $knownHostsPath)
                {
                    parent::__construct('deploy', $hostname);
                }

                public function execute($command): Process
                {
                    if (file_get_contents($this->knownHostsPath) === '') {
                        file_put_contents($this->knownHostsPath, $this->hostname.' '.HOST_KEY."\n");
                    }

                    $process = Process::fromShellCommandline('true');
                    $process->run();

                    return $process;
                }
            };
        }
    };
}

it('pins the host key offered on the first connection', function () {
    $server = Server::factory()->create(['ssh_key_id' => SshKey::factory()->create()->id]);
    $client = clientOfferingHostKey();

    $client->run($server, 'uptime');

    expect($client::$command)->toContain('StrictHostKeyChecking=accept-new')
        ->and($server->fresh()?->host_key)->toBe($server->hostname.' '.HOST_KEY);
});

it('requires the pinned host key on later connections', function () {
    $server = Server::factory()->create(['ssh_key_id' => SshKey::factory()->create()->id]);
    $server->forceFill(['host_key' => $server->hostname.' '.HOST_KEY])->save();
    $client = clientOfferingHostKey();

    $client->run($server, 'uptime');

    expect($client::$command)
        ->toContain('StrictHostKeyChecking=yes')
        ->toContain('UserKnownHostsFile=')
        ->toContain('GlobalKnownHostsFile=/dev/null')
        ->not->toContain('StrictHostKeyChecking=no');
});

it('shows the fingerprint of the pinned host key', function () {
    $server = Server::factory()->create();
    $server->forceFill(['host_key' => $server->hostname.' '.HOST_KEY])->save();

    $this->get(route('servers.show', $server))
        ->assertInertia(fn (Assert $page) => $page
            ->where('hostKeyFingerprint', HOST_KEY_FINGERPRINT)
            ->missing('server.host_key'));
});

it('lets the operator forget a pinned host key', function () {
    $server = Server::factory()->create();
    $server->forceFill(['host_key' => $server->hostname.' '.HOST_KEY])->save();

    $this->delete(route('servers.host-key.destroy', $server))
        ->assertRedirect(route('servers.show', $server));

    expect($server->fresh()?->host_key)->toBeNull();
});

it('forgets the host key when the hostname or port changes', function (array $change, bool $kept) {
    $server = Server::factory()->create();
    $server->forceFill(['host_key' => $server->hostname.' '.HOST_KEY])->save();

    $this->put(route('servers.update', $server), [
        'name' => $server->name,
        'hostname' => $server->hostname,
        'port' => $server->port,
        'ssh_user' => $server->ssh_user,
        'type' => $server->type,
        ...$change,
    ])->assertRedirect();

    expect($server->fresh()?->host_key !== null)->toBe($kept);
})->with([
    'new hostname' => [['hostname' => '10.9.9.9'], false],
    'new port' => [['port' => 2222], false],
    'new name only' => [['name' => 'renamed'], true],
]);
