<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Deployment;
use App\Services\Ssh\SshClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Throwable;

class RunDeploymentJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    /** Leaves the job time to record the outcome before the worker kills it. */
    private const int SSH_MARGIN_SECONDS = 20;

    public function __construct(private readonly Deployment $deployment) {}

    public function handle(SshClient $ssh): void
    {
        $script = $this->deployment->deploymentScript()->firstOrFail();
        $server = $script->server()->firstOrFail();

        try {
            $result = $ssh->withTimeout($this->timeout - self::SSH_MARGIN_SECONDS)->run($server, $script->script);

            $this->finish(
                $result->successful ? 'succeeded' : 'failed',
                $result->successful ? $result->output : $result->output."\n".$result->errorOutput,
            );
        } catch (Throwable $e) {
            $this->finish('failed', $e->getMessage());
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($this->deployment->fresh()?->status === 'running') {
            $this->finish('failed', $e?->getMessage() ?? 'The deployment job failed.');
        }
    }

    private function finish(string $status, string $output): void
    {
        $this->deployment->forceFill([
            'status' => $status,
            'output' => $output,
            'finished_at' => Date::now(),
        ])->save();
    }
}
