<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class Festive
{
    public static function active(?object $store = null): bool
    {
        if (! config('seasonal.enabled', true) || ($store && ! ($store->festive_enabled ?? true))) {
            return false;
        }

        $day = now(config('seasonal.timezone', 'Africa/Lagos'))->format('m-d');
        $start = (string) config('seasonal.starts', '12-01');
        $end = (string) config('seasonal.ends', '01-06');

        return $start <= $end
            ? $day >= $start && $day <= $end
            : $day >= $start || $day <= $end;
    }

    public static function workspace(): bool
    {
        if (! self::active()) {
            return false;
        }

        $user = auth()->user();
        if (! $user || $user->role !== 'merchant' || ! $user->store_id) {
            return true;
        }

        $store = DB::table('stores')->where('id', $user->store_id)->first();

        return self::active($store);
    }
}
