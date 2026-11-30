<?php

namespace App\Support;

use Illuminate\Http\Request;

final class ClientIp
{
    public static function fromRequest(Request $request): ?string
    {
        // Laravel resolves X-Forwarded-For only for configured, trusted ingress IPs.
        $ip = $request->ip();

        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }
}
