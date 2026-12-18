<?php

namespace App\Services;

// Delivery coverage rules. A merchant sets their home state and the extra
// states they ship to; delivery is only available inside that coverage.
// Merchants without a saved state keep the legacy "deliver anywhere" setting.
class Shipping
{
    public const STATES = [
        'Abia', 'Adamawa', 'Akwa Ibom', 'Anambra', 'Bauchi', 'Bayelsa', 'Benue',
        'Borno', 'Cross River', 'Delta', 'Ebonyi', 'Edo', 'Ekiti', 'Enugu',
        'Federal Capital Territory', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano',
        'Katsina', 'Kebbi', 'Kogi', 'Kwara', 'Lagos', 'Nasarawa', 'Niger',
        'Ogun', 'Ondo', 'Osun', 'Oyo', 'Plateau', 'Rivers', 'Sokoto', 'Taraba',
        'Yobe', 'Zamfara',
    ];

    private const ALIASES = [
        'abuja' => 'Federal Capital Territory',
        'fct' => 'Federal Capital Territory',
        'fct abuja' => 'Federal Capital Territory',
        'federal capital territory abuja' => 'Federal Capital Territory',
        'akwaibom' => 'Akwa Ibom',
        'crossriver' => 'Cross River',
        'nassarawa' => 'Nasarawa',
    ];

    // Map free text like "Lagos State", "fct" or "Abuja" to a canonical state.
    public static function normalize(?string $value): ?string
    {
        $key = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $value)));
        if ($key === '') {
            return null;
        }
        if (isset(self::ALIASES[$key])) {
            return self::ALIASES[$key];
        }
        if (str_ends_with($key, ' state')) {
            $key = trim(substr($key, 0, -6));
            if (isset(self::ALIASES[$key])) {
                return self::ALIASES[$key];
            }
        }
        foreach (self::STATES as $state) {
            if (mb_strtolower($state) === $key) {
                return $state;
            }
        }

        return null;
    }

    public static function merchantState(object $store): ?string
    {
        return self::normalize($store->state ?? null);
    }

    // Delivery restrictions apply only once the merchant has saved a state.
    public static function configured(object $store): bool
    {
        return self::merchantState($store) !== null;
    }

    // Extra states the merchant ships to, excluding the home state (which is
    // always included).
    public static function shipStates(object $store): array
    {
        $home = self::merchantState($store);
        $raw = $store->ship_states ?? [];
        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?: [];
        }
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $value) {
            $state = self::normalize((string) $value);
            if ($state !== null && $state !== $home) {
                $out[] = $state;
            }
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }

    // Every state this merchant delivers to: home state first, then extras.
    // Empty when the merchant has not set a state (unrestricted).
    public static function allowed(object $store): array
    {
        $home = self::merchantState($store);
        if ($home === null) {
            return [];
        }

        return array_merge([$home], self::shipStates($store));
    }

    // True when the merchant has not configured coverage, or the shopper's
    // state is the merchant's home state or one of the extra ship-to states.
    public static function serviceable(object $store, ?string $shopperState): bool
    {
        $home = self::merchantState($store);
        if ($home === null) {
            return true;
        }
        $state = self::normalize($shopperState);

        return $state !== null && in_array($state, self::allowed($store), true);
    }

    // Find the last state named in a free-text address, so street names like
    // "Lagos Street, Ibadan, Oyo" resolve to the real state at the end.
    public static function stateInText(string $text): ?string
    {
        $names = array_merge(self::STATES, ['FCT', 'Abuja']);
        usort($names, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $pattern = '/(?<![a-z])('.implode('|', array_map(fn ($n) => preg_quote($n, '/'), $names)).')(?![a-z])/iu';
        if (! preg_match_all($pattern, $text, $matches)) {
            return null;
        }

        return self::normalize((string) end($matches[1]));
    }

    // Short coverage summary for merchant screens and shopper prompts.
    public static function coverageLabel(object $store): string
    {
        $allowed = self::allowed($store);
        if (! $allowed) {
            return 'all states';
        }

        return implode(', ', $allowed);
    }

    public static function shopperPrompt(object $store): string
    {
        $allowed = self::allowed($store);
        $home = $allowed[0] ?? null;
        $others = array_slice($allowed, 1);
        if (! $others) {
            return 'Which state is your delivery address in? Reply with the state name — we deliver within '.$home.'.';
        }

        return 'Which state is your delivery address in? Reply with the state name — we deliver within '.$home.' (merchant state) and '.implode(', ', $others).'.';
    }
}
