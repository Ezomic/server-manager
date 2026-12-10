<?php

declare(strict_types=1);

use App\Jobs\RunDeploymentJob;
use App\Models\Deployment;
use App\Models\DeploymentScript;
use App\Models\Server;
use App\Models\User;
use App\Services\Ssh\SshClient;
use App\Services\Ssh\SshResult;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
    $this->server = Server::factory()->create();
});

it('creates a deployment script', function () {
    $this->post(route('servers.deployment-scripts.store', $this->server), [
        'name' => 'deploy',
        'script' => 'git pull',
    ])->assertRedirect();

    expect(DeploymentScript::sole())
        ->name->toBe('deploy')
        ->server_id->toBe($this->server->id);
});

it('runs a deployment script and captures output', function () {
    app()->instance(SshClient::class, new class extends SshClient
    {
        public function run(Server $server, string $command): SshResult
        {
            return new SshResult(true, 'Already up to date.');
        }
    });

    $script = DeploymentScript::factory()->create(['server_id' => $this->server->id]);

    $this->postJson(route('servers.deployments.store', [$this->server, $script]))
        ->assertCreated();

    $deployment = Deployment::sole();

    expect($deployment->status)->toBe('succeeded')
        ->and($deployment->output)->toBe('Already up to date.')
        ->and($deployment->finished_at)->not->toBeNull();
});

it('records a failed deployment', function () {
    app()->instance(SshClient::class, new class extends SshClient
    {
        public function run(Server $server, string $command): SshResult
        {
            return new SshResult(false, '', 'fatal: could not read from remote repository');
        }
    });

    $script = DeploymentScript::factory()->create(['server_id' => $this->server->id]);

    $this->postJson(route('servers.deployments.store', [$this->server, $script]));

    expect(Deployment::sole())
        ->status->toBe('failed')
        ->output->toContain('fatal: could not read from remote repository');
});

it('lists deployment history for a server', function () {
    Deployment::factory()->count(2)->create(['server_id' => $this->server->id]);
    Deployment::factory()->create();

    $this->getJson(route('servers.deployments.index', $this->server))
        ->assertOk()
        ->assertJsonCount(2, 'deployments');
});

it('rejects running a script that belongs to another server', function () {
    $otherServer = Server::factory()->create();
    $script = DeploymentScript::factory()->create(['server_id' => $otherServer->id]);

    $this->postJson(route('servers.deployments.store', [$this->server, $script]))
        ->assertNotFound();
});

it('gives a deployment the job time instead of the default ssh timeout', function () {
    $fake = new class extends SshClient
    {
        public static ?int $usedTimeout = null;

        public function run(Server $server, string $command): SshResult
        {
            self::$usedTimeout = $this->timeout;

            return new SshResult(true, 'done');
        }
    };
    app()->instance(SshClient::class, $fake);

    $script = DeploymentScript::factory()->create(['server_id' => $this->server->id]);
    $this->postJson(route('servers.deployments.store', [$this->server, $script]))->assertCreated();

    expect(Deployment::sole()->status)->toBe('succeeded')
        ->and($fake::$usedTimeout)->toBe(280);
});

it('marks a deployment failed when ssh times out instead of leaving it running', function () {
    app()->instance(SshClient::class, new class extends SshClient
    {
        public function run(Server $server, string $command): SshResult
        {
            throw new ProcessTimedOutException(Process::fromShellCommandline('sleep 1'), ProcessTimedOutException::TYPE_GENERAL);
        }
    });

    $script = DeploymentScript::factory()->create(['server_id' => $this->server->id]);
    $this->postJson(route('servers.deployments.store', [$this->server, $script]))->assertCreated();

    expect(Deployment::sole())
        ->status->toBe('failed')
        ->output->toContain('exceeded the timeout')
        ->finished_at->not->toBeNull();
});

it('marks a running deployment failed when the job itself fails', function () {
    $deployment = Deployment::factory()->create(['server_id' => $this->server->id, 'status' => 'running', 'finished_at' => null]);

    (new RunDeploymentJob($deployment))->failed(new RuntimeException('Job has timed out.'));

    expect($deployment->fresh())
        ->status->toBe('failed')
        ->output->toBe('Job has timed out.');
});

it('marks a deployment failed with a friendly message when the server has no ssh key', function () {
    $script = DeploymentScript::factory()->create(['server_id' => $this->server->id]);

    $this->postJson(route('servers.deployments.store', [$this->server, $script]))
        ->assertCreated();

    expect(Deployment::sole())
        ->status->toBe('failed')
        ->output->toBe("Server {$this->server->name} has no SSH key configured.");
});
