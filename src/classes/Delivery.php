<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging the map and road-distance look-ups with Claude.
 * Mine: the delivery options and pricing rules (tricycle, Bolt, Yango, Uber).
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Delivery
 * How an order reaches the customer, and what it costs.
 *
 *  - OPTIONS: pickup, our own tricycle riders, or a Bolt / Yango / Uber driver the owner books
 *    in the ride app for the customer (those apps have no public booking API for small shops).
 *  - quote(): road distance from the chosen shop to the customer's pin, and the fee.
 *    Road distance comes from the free public OSRM route server; if it does not answer,
 *    straight-line distance × 1.3 is used so checkout never breaks.
 *  - geocode(): turns a typed address into a map point (OpenStreetMap Nominatim). Used when the
 *    customer has JavaScript turned off and so could not drop a pin.
 *
 * The browser only displays prices: checkout asks this class again before the order is saved,
 * so a changed price in the browser is ignored.
 */

declare(strict_types=1);

final class Delivery
{
    public const OPTIONS = [
        'pickup'   => ['name' => 'Pick up',          'short' => 'Pickup',   'logo' => null,                          'app' => null,
                       'blurb' => 'Collect it from the shop. Free.'],
        'tricycle' => ['name' => 'Our tricycle',     'short' => 'Tricycle', 'logo' => '/assets/img/couriers/tricycle.webp', 'app' => null,
                       'blurb' => 'Our own riders. Best for big orders nearby; they help you offload.'],
        'bolt'     => ['name' => 'Bolt',             'short' => 'Bolt',     'logo' => '/assets/img/couriers/bolt.png',  'app' => 'https://bolt.eu/en-gh/',
                       'blurb' => 'We book a Bolt driver for you.'],
        'yango'    => ['name' => 'Yango Delivery',   'short' => 'Yango',    'logo' => '/assets/img/couriers/yango.png', 'app' => 'https://yango.com/en_gh/',
                       'blurb' => 'We book a Yango driver for you.'],
        'uber'     => ['name' => 'Uber',             'short' => 'Uber',     'logo' => '/assets/img/couriers/uber.png',  'app' => 'https://www.uber.com/gh/en/',
                       'blurb' => 'We book an Uber driver for you.'],
    ];

    private const ROAD_FACTOR = 1.3;   // straight line to road distance, a common rule of thumb
    private const MAX_LOOKUPS = 40;    // route look-ups per visitor per 10 minutes (protects the free service)
    private const AGENT = 'SkydenWater/1.0 (student e-commerce project)';

    public static function name(string $method): string
    {
        return self::OPTIONS[$method]['name'] ?? $method;
    }

    /** Bolt, Yango or Uber: a driver the owner books in the ride app. */
    public static function isRideApp(string $method): bool
    {
        return in_array($method, ['bolt', 'yango', 'uber'], true);
    }

    public static function needsAddress(string $method): bool
    {
        return $method !== 'pickup' && isset(self::OPTIONS[$method]);
    }

    /** Is this point inside Ghana (roughly)? */
    public static function inGhana(float $lat, float $lng): bool
    {
        return $lat >= 4.5 && $lat <= 11.5 && $lng >= -3.5 && $lng <= 1.5;
    }

    /** The fee for a road distance, or null if that option does not go that far. */
    public static function fee(string $method, float $km): ?float
    {
        if ($method === 'pickup') {
            return 0.0;
        }
        if ($method === 'tricycle') {
            if ($km > (float) Settings::get('tricycle_max_km')) {
                return null;
            }
            return round((float) Settings::get('tricycle_base_fee') + (float) Settings::get('tricycle_per_km') * $km, 2);
        }
        if ($km > (float) Settings::get('ride_max_km')) {
            return null;
        }
        return round((float) Settings::get('ride_base_fee') + (float) Settings::get('ride_per_km') * $km + (float) Settings::get('ride_booking_fee'), 2);
    }

    /** Fees for every delivery option at this distance: ['tricycle' => 23.5, 'bolt' => ..., ...] (null = too far). */
    public static function fees(float $km): array
    {
        $out = [];
        foreach (array_keys(self::OPTIONS) as $method) {
            if ($method !== 'pickup') {
                $out[$method] = self::fee($method, $km);
            }
        }
        return $out;
    }

    /**
     * Distance from a shop to a point, with the fee for every option.
     * Returns ['ok' => true, 'km', 'minutes'|null, 'method' => 'road'|'estimate', 'fees' => [...], 'line' => [[lat, lng], ...]]
     * or ['ok' => false, 'error' => '...'].
     */
    public static function quote(array $shop, mixed $lat, mixed $lng): array
    {
        $lat = filter_var($lat, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($lng, FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lng === false || !self::inGhana($lat, $lng)) {
            return ['ok' => false, 'error' => 'Choose a delivery spot in Ghana on the map.'];
        }
        if ($shop['latitude'] === null || $shop['longitude'] === null) {
            return ['ok' => false, 'error' => 'This shop has no map location yet. Choose another shop or pick up.'];
        }
        // About 11 m precision is plenty, and lets nearby repeats reuse the answer.
        $key = sprintf('%d:%.4f,%.4f', $shop['id'], $lat, $lng);
        $cache = $_SESSION['delivery_quotes'] ?? [];
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $from = [(float) $shop['latitude'], (float) $shop['longitude']];
        $route = self::route($from, [$lat, $lng]) ?? [
            'km' => self::straightKm($from, [$lat, $lng]) * self::ROAD_FACTOR, 'minutes' => null, 'line' => [], 'method' => 'estimate',
        ];
        $km = max(0.1, round($route['km'], 1));
        $fees = self::fees($km);
        $result = array_filter($fees) === []
            ? ['ok' => false, 'km' => $km, 'error' => sprintf('That spot is %.1f km from %s, further than we deliver. Choose a closer shop or pick up.', $km, $shop['name'])]
            : ['ok' => true, 'km' => $km, 'minutes' => $route['minutes'], 'method' => $route['method'], 'fees' => $fees, 'line' => $route['line']];

        $cache[$key] = $result;
        $_SESSION['delivery_quotes'] = array_slice($cache, -20, null, true);
        return $result;
    }

    /** Road route between two [lat, lng] points, or null if the route server did not answer (or was asked too often). */
    private static function route(array $from, array $to): ?array
    {
        $window = $_SESSION['delivery_lookups'] ?? ['since' => time(), 'count' => 0];
        if (time() - $window['since'] > 600) {
            $window = ['since' => time(), 'count' => 0];
        }
        $window['count']++;
        $_SESSION['delivery_lookups'] = $window;
        if ($window['count'] > self::MAX_LOOKUPS || env('ROUTING_OFF') === '1') {
            return null;
        }

        // OSRM wants longitude first.
        $url = sprintf('https://router.project-osrm.org/route/v1/driving/%F,%F;%F,%F?overview=simplified&geometries=geojson',
            $from[1], $from[0], $to[1], $to[0]);
        $json = self::getJson($url);
        $r = $json['routes'][0] ?? null;
        if (!$r || !isset($r['distance'])) {
            return null;
        }
        // At most ~200 points for the map line, as [lat, lng].
        $coords = $r['geometry']['coordinates'] ?? [];
        $step = max(1, (int) ceil(count($coords) / 200));
        $line = [];
        foreach ($coords as $i => $c) {
            if ($i % $step === 0 || $i === count($coords) - 1) {
                $line[] = [round($c[1], 5), round($c[0], 5)];
            }
        }
        return ['km' => $r['distance'] / 1000, 'minutes' => isset($r['duration']) ? (int) round($r['duration'] / 60) : null, 'line' => $line, 'method' => 'road'];
    }

    /** Straight-line (great-circle) distance in km. */
    public static function straightKm(array $a, array $b): float
    {
        $dLat = deg2rad($b[0] - $a[0]);
        $dLng = deg2rad($b[1] - $a[1]);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dLng / 2) ** 2;
        return 2 * 6371 * asin(min(1, sqrt($h)));
    }

    /**
     * Find a typed address on the map (Ghana only). Returns [lat, lng, label] or null.
     * Used when JavaScript is off: the customer types the address and the server places the pin.
     */
    public static function geocode(string $address): ?array
    {
        if (env('ROUTING_OFF') === '1') {
            return null;
        }
        $json = self::getJson('https://nominatim.openstreetmap.org/search?' . http_build_query([
            'format' => 'jsonv2', 'countrycodes' => 'gh', 'limit' => 1, 'q' => $address,
        ]));
        $place = $json[0] ?? null;
        if (!$place || !isset($place['lat'], $place['lon'])) {
            return null;
        }
        return [(float) $place['lat'], (float) $place['lon'], (string) ($place['display_name'] ?? '')];
    }

    /** Free Google Maps link with driving directions to the customer's pin (or a search for the address). */
    public static function directionsUrl(?string $lat, ?string $lng, ?string $address = ''): string
    {
        if ($lat !== null && $lng !== null && $lat !== '' && $lng !== '') {
            return 'https://www.google.com/maps/dir/?api=1&travelmode=driving&destination=' . rawurlencode((float) $lat . ',' . (float) $lng);
        }
        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(trim((string) $address) . ', Ghana');
    }

    /** HTTPS GET returning decoded JSON, or null. Never throws: a slow map service must not break checkout. */
    private static function getJson(string $url): ?array
    {
        if (!function_exists('curl_init')) {
            $body = @file_get_contents($url, false, stream_context_create(['http' => [
                'timeout' => 6, 'header' => 'User-Agent: ' . self::AGENT, 'ignore_errors' => true,
            ]]));
        } else {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_USERAGENT => self::AGENT]);
            $body = curl_exec($ch);
        }
        $json = is_string($body) ? json_decode($body, true) : null;
        return is_array($json) ? $json : null;
    }
}
