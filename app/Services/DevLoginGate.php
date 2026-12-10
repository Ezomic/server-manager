<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

class DevLoginGate
{
    public function allows(Request $request): bool
    {
        return config('app.dev_login_enabled') === true
            && app()->environment(['local', 'testing'])
            && IpUtils::checkIp((string) $request->ip(), ['127.0.0.0/8', '::1']);
    }
}
