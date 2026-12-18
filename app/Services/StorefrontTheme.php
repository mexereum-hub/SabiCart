<?php

namespace App\Services;

// Storefront brand colour helpers: curated presets, safe hex normalisation
// and derived CSS variables (dark/soft tint and a contrast-safe text colour).
class StorefrontTheme
{
    public const DEFAULT = '#0f5a43';

    public const PRESETS = [
        ['name' => 'Forest', 'hex' => '#0f5a43'],
        ['name' => 'Emerald', 'hex' => '#0b6b4f'],
        ['name' => 'Ocean', 'hex' => '#155e75'],
        ['name' => 'Navy', 'hex' => '#1e3a5f'],
        ['name' => 'Royal', 'hex' => '#4c1d95'],
        ['name' => 'Berry', 'hex' => '#9d174d'],
        ['name' => 'Terracotta', 'hex' => '#a33a1f'],
        ['name' => 'Cocoa', 'hex' => '#6b3f1d'],
        ['name' => 'Charcoal', 'hex' => '#1f2937'],
        ['name' => 'Gold', 'hex' => '#f2b705'],
    ];

    public static function presets(): array
    {
        return self::PRESETS;
    }

    // Accepts #rgb or #rrggbb (with or without the leading #) and returns a
    // canonical lowercase #rrggbb string, or null when invalid.
    public static function normalize(?string $value): ?string
    {
        $hex = ltrim(mb_strtolower(trim((string) $value)), '#');
        if (preg_match('/^[0-9a-f]{3}$/', $hex)) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (! preg_match('/^[0-9a-f]{6}$/', $hex)) {
            return null;
        }

        return '#'.$hex;
    }

    public static function color(object $store): string
    {
        return self::normalize($store->storefront_color ?? null) ?? self::DEFAULT;
    }

    // Derived palette used by the public storefront layout.
    public static function palette(object|string $store): array
    {
        $hex = is_object($store) ? self::color($store) : (self::normalize($store) ?? self::DEFAULT);
        if ($hex === self::DEFAULT) {
            $dark = '#0a4533';
            $soft = '#e7f2ec';
        } else {
            [$r, $g, $b] = self::rgb($hex);
            $dark = self::hex(self::mix([$r, $g, $b], [0, 0, 0], 0.26));
            $soft = self::hex(self::mix([$r, $g, $b], [255, 255, 255], 0.90));
        }
        [$r, $g, $b] = self::rgb($hex);
        $onBrand = self::contrast([$r, $g, $b], [255, 255, 255]) >= self::contrast([$r, $g, $b], [16, 24, 21]) ? '#ffffff' : '#101815';
        // Readable accent text on white/soft surfaces (light brands get a
        // darker ink while buttons/backgrounds keep the chosen colour).
        $inkRgb = [$r, $g, $b];
        if (self::contrast($inkRgb, [255, 255, 255]) < 4.5) {
            foreach ([0.25, 0.4, 0.55, 0.7] as $ratio) {
                $inkRgb = self::mix([$r, $g, $b], [0, 0, 0], $ratio);
                if (self::contrast($inkRgb, [255, 255, 255]) >= 4.5) {
                    break;
                }
            }
        }
        $ink = $hex === self::DEFAULT ? self::DEFAULT : self::hex($inkRgb);

        return [
            'brand' => $hex,
            'brand_dark' => $dark,
            'brand_soft' => $soft,
            'brand_ink' => $ink,
            'on_brand' => $onBrand,
        ];
    }

    public static function css(object|string $store): string
    {
        $p = self::palette($store);

        return ':root{--sf-brand:'.$p['brand'].';--sf-brand-dark:'.$p['brand_dark'].';--sf-brand-soft:'.$p['brand_soft'].';--sf-brand-ink:'.$p['brand_ink'].';--sf-on-brand:'.$p['on_brand'].';}';
    }

    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    private static function hex(array $rgb): string
    {
        return '#'.sprintf('%02x%02x%02x', ...array_map(fn ($c) => max(0, min(255, (int) round($c))), $rgb));
    }

    private static function mix(array $from, array $to, float $ratio): array
    {
        return [
            $from[0] + ($to[0] - $from[0]) * $ratio,
            $from[1] + ($to[1] - $from[1]) * $ratio,
            $from[2] + ($to[2] - $from[2]) * $ratio,
        ];
    }

    private static function contrast(array $a, array $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        $hi = max($la, $lb);
        $lo = min($la, $lb);

        return ($hi + 0.05) / ($lo + 0.05);
    }

    private static function luminance(array $rgb): float
    {
        $channels = array_map(function ($c) {
            $v = $c / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
