<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Server;
use Illuminate\Http\RedirectResponse;

class ServerHostKeyController extends Controller
{
    public function destroy(Server $server): RedirectResponse
    {
        $server->forceFill(['host_key' => null])->save();

        return to_route('servers.show', $server);
    }
}
