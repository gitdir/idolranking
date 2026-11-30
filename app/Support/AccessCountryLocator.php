<?php

namespace App\Support;

use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;
use Illuminate\Support\Facades\Log;

final class AccessCountryLocator
{
    public function countryCode(?string $ip): ?string
    {
        if ($ip === null || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        $path = config('geoip.country_database');
        if (!is_string($path) || !is_file($path) || !is_readable($path)) {
            return null;
        }

        $reader = null;
        try {
            $reader = new Reader($path);
            $code = $reader->country($ip)->country->isoCode;

            return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) && in_array($code, Countries::codes(), true)
                ? $code : null;
        } catch (AddressNotFoundException) {
            return null;
        } catch (\Throwable $exception) {
            Log::warning('Local GeoLite2 Country lookup failed.', ['exception' => $exception::class]);

            return null;
        } finally {
            $reader?->close();
        }
    }
}
