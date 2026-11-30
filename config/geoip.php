<?php

return [
    'country_database' => env('GEOLITE2_COUNTRY_DB') ?: storage_path('app/private/geoip/GeoLite2-Country.mmdb'),
];
