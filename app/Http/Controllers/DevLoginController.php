<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class DevLoginController extends Controller
{
    public function store(): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $user = User::query()->firstOrNew(['email' => 'dev@server-manager.test']);

        if (! $user->exists) {
            $user->forceFill(['name' => 'Dev', 'password' => bcrypt(Str::random(32)), 'email_verified_at' => now()]);
        }

        $user->forceFill(['is_admin' => true])->save();

        Auth::login($user);

        return to_route('dashboard');
    }
}
