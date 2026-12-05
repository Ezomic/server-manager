<?php

declare(strict_types=1);

namespace App\Services\Ssh;

use App\Exceptions\MissingSshKeyException;
use App\Exceptions\RefusedSshCommandException;
use App\Models\Server;
use RuntimeException;
use Spatie\Ssh\Ssh;

class SshClient
{
    protected int $timeout = 30;

    public function withTimeout(int $seconds): static
    {
        $client = clone $this;
        $client->timeout = $seconds;

        return $client;
    }

    public function run(Server $server, string $command): SshResult
    {
        $key = $server->sshKey;

        if ($key === null) {
            throw new MissingSshKeyException("Server {$server->name} has no SSH key configured.");
        }

        $this->guard($server, $command);

        $keyPath = tempnam(sys_get_temp_dir(), 'sm_key_');

        if ($keyPath === false) {
            throw new RuntimeException('Could not create temporary key file.');
        }

        try {
            file_put_contents($keyPath, $key->private_key.PHP_EOL);
            chmod($keyPath, 0600);

            $process = $this->connection($server, $keyPath)
                ->disableStrictHostKeyChecking()
                ->setTimeout($this->timeout)
                ->execute($command);

            return new SshResult(
                successful: $process->isSuccessful(),
                output: trim($process->getOutput()),
                errorOutput: trim($process->getErrorOutput()),
            );
        } finally {
            unlink($keyPath);
        }
    }

    /**
     * spatie/ssh pastes user and host into a shell line unquoted, so both are quoted here.
     * Quoting also keeps its "run locally for localhost" shortcut from ever matching.
     */
    protected function connection(Server $server, string $keyPath): Ssh
    {
        return Ssh::create(escapeshellarg($server->ssh_user), escapeshellarg($server->hostname))
            ->usePort($server->port)
            ->usePrivateKey(escapeshellarg($keyPath));
    }

    private function guard(Server $server, string $command): void
    {
        if (preg_match(SshTarget::USER_PATTERN, $server->ssh_user) !== 1) {
            throw new RefusedSshCommandException("Server {$server->name} has an invalid SSH user.");
        }

        if (SshTarget::hostProblem($server->hostname) !== null || SshTarget::resolvesToPanel($server->hostname)) {
            throw new RefusedSshCommandException("Server {$server->name} points at this panel, not at a remote host.");
        }

        if (SshTarget::commandEndsHeredoc($command)) {
            throw new RefusedSshCommandException('The command contains a line that would end the SSH heredoc.');
        }
    }
}
