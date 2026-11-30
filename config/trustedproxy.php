<?php

$configured = array_map('trim', explode(',', (string) env('TRUSTED_PROXY_IPS', '')));

return [
    // Leave empty unless REMOTE_ADDR has been confirmed as a trusted ingress.
    // Wildcards and REMOTE_ADDR would allow spoofed forwarding headers.
    'proxies' => array_values(array_filter($configured, static function (string $proxy): bool {
        if (filter_var($proxy, FILTER_VALIDATE_IP)) {
            return true;
        }
        if (!str_contains($proxy, '/')) {
            return false;
        }
        [$address, $prefix] = explode('/', $proxy, 2);
        $maxPrefix = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 32
            : (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : -1);

        return $maxPrefix >= 0 && ctype_digit($prefix) && (int) $prefix <= $maxPrefix;
    })),
];
