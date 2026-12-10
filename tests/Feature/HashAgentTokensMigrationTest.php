<?php

declare(strict_types=1);

use App\Models\Server;
use Illuminate\Support\Facades\DB;

it('hashes existing plaintext agent tokens', function () {
    $migration = require database_path('migrations/2026_12_05_000002_hash_agent_tokens_on_servers_table.php');
    $withToken = Server::factory()->create();
    $withoutToken = Server::factory()->create();

    $migration->down();
    DB::table('servers')->where('id', $withToken->id)->update(['agent_token' => 'plain-token']);
    $migration->up();

    expect($withToken->refresh()->agent_token_hash)->toBe(hash('sha256', 'plain-token'))
        ->and($withoutToken->refresh()->agent_token_hash)->toBeNull();
});
