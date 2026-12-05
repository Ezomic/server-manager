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

        $keyPath = $this->temporaryFile('sm_key_', $key->private_key.PHP_EOL);
        $knownHostsPath = null;

        try {
            $knownHostsPath = $this->temporaryFile('sm_known_hosts_', (string) $server->host_key);

            $process = $this->connection($server, $keyPath, $knownHostsPath)
                ->setTimeout($this->timeout)
                ->execute($command);

            if ($server->host_key === null) {
                $this->pinHostKey($server, $knownHostsPath);
            }

            return new SshResult(
                successful: $process->isSuccessful(),
                output: trim($process->getOutput()),
                errorOutput: trim($process->getErrorOutput()),
            );
        } finally {
            unlink($keyPath);

            if ($knownHostsPath !== null) {
                unlink($knownHostsPath);
            }
        }
    }

    /**
     * spatie/ssh pastes user and host into a shell line unquoted, so both are quoted here.
     * Quoting also keeps its "run locally for localhost" shortcut from ever matching.
     * The first connection pins the host key it is offered; every later one must match it.
     */
    protected function connection(Server $server, string $keyPath, string $knownHostsPath): Ssh
    {
        $checking = $server->host_key === null ? 'accept-new' : 'yes';

        return Ssh::create(escapeshellarg($server->ssh_user), escapeshellarg($server->hostname))
            ->usePort($server->port)
            ->usePrivateKey(escapeshellarg($keyPath))
            ->addExtraOption('-o StrictHostKeyChecking='.$checking)
            ->addExtraOption('-o UserKnownHostsFile='.escapeshellarg($knownHostsPath))
            ->addExtraOption('-o GlobalKnownHostsFile=/dev/null');
    }

    private function pinHostKey(Server $server, string $knownHostsPath): void
    {
        $learned = trim((string) file_get_contents($knownHostsPath));

        if ($learned !== '') {
            $server->forceFill(['host_key' => $learned])->save();
        }
    }

    private function temporaryFile(string $prefix, string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);

        if ($path === false) {
            throw new RuntimeException('Could not create a temporary file.');
        }

        file_put_contents($path, $contents);
        chmod($path, 0600);

        return $path;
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
