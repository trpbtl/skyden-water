<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Settings
 * Owner-editable values (store name, WhatsApp number, delivery prices,
 * how long she needs to confirm an order, "busy until" time ...).
 */

declare(strict_types=1);

final class Settings
{
    private static ?array $cache = null;

    private const DEFAULTS = [
        'store_name'             => 'Skyden',
        'whatsapp_number'        => '',
        'supplier_whatsapp'      => '',     // where the low-stock restock message goes (optional)
        'confirm_buffer_minutes' => '60',
        'busy_until'             => '',
        'busy_message'           => '',
        'tricycle_base_fee'      => '10.00',   // own riders: base + per km from the shop
        'tricycle_per_km'        => '3.00',
        'tricycle_max_km'        => '15',
        'ride_base_fee'          => '15.00',   // Bolt / Yango / Uber estimate: base + per km
        'ride_per_km'            => '4.50',
        'ride_booking_fee'       => '5.00',    // added for booking the ride for the customer
        'ride_max_km'            => '60',
        'expiry_warning_days'    => '60',
        'opening_hours'          => '',
        'instagram_url'          => '',
    ];

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = Database::all('SELECT k, v FROM settings');
            self::$cache = self::DEFAULTS;
            foreach ($rows as $row) {
                self::$cache[$row['k']] = $row['v'];
            }
        }
        return self::$cache;
    }

    public static function get(string $key): string
    {
        return self::all()[$key] ?? '';
    }

    public static function set(string $key, string $value): void
    {
        Database::run('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $value]);
        self::$cache = null;
    }

    /** True while the owner has said she is busy (e.g. at her formal job). */
    public static function isBusy(): bool
    {
        $until = self::get('busy_until');
        return $until !== '' && strtotime($until) > time();
    }

    /**
     * When the owner promises to confirm a new order:
     * now (or the end of her busy period) + her buffer time.
     */
    public static function confirmByTime(): DateTimeImmutable
    {
        $start = new DateTimeImmutable('now');
        if (self::isBusy()) {
            $start = new DateTimeImmutable(self::get('busy_until'));
        }
        $minutes = max(5, (int) self::get('confirm_buffer_minutes'));
        return $start->modify("+{$minutes} minutes");
    }
}
