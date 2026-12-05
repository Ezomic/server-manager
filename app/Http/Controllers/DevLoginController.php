<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DevLoginGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class DevLoginController extends Controller
{
    public function store(Request $request, DevLoginGate $gate): RedirectResponse
    {
        abort_unless($gate->allows($request), 404);

        $user = User::firstOrCreate(
            ['email' => 'dev@server-manager.test'],
            ['name' => 'Dev', 'password' => bcrypt(Str::random(32)), 'email_verified_at' => now()],
        );

        Auth::login($user);

        return to_route('dashboard');
    }
}
