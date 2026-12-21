<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use UnexpectedValueException;

class DigitalFileRetention
{
    public function prune(bool $dryRun = false): array
    {
        $disk = Storage::disk('local');
        $referenced = array_fill_keys(
            DB::table('products')->whereNotNull('file_path')->pluck('file_path')->all(),
            true
        );

        DB::table('store_orders')->whereNotIn('payment_status', ['cancelled', 'refunded'])->orderBy('id')->chunkById(500, function ($orders) use (&$referenced) {
            foreach ($orders as $order) {
                try {
                    $items = json_decode((string) $order->items, true, flags: JSON_THROW_ON_ERROR);
                } catch (\JsonException $e) {
                    throw new UnexpectedValueException('Cannot prune digital files: a paid order has invalid item data.', 0, $e);
                }
                if (! is_array($items)) {
                    throw new UnexpectedValueException('Cannot prune digital files: a paid order has invalid item data.');
                }

                foreach ($items as $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $path = $item['file_path'] ?? null;
                    if (is_string($path) && str_starts_with($path, 'digital/'.$order->store_id.'/') && ! str_contains($path, '..')) {
                        $referenced[$path] = true;
                    }
                }
            }
        }, 'id');

        $files = $disk->allFiles('digital');
        $result = ['scanned' => count($files), 'deleted' => 0, 'retained' => 0];
        foreach ($files as $path) {
            if (isset($referenced[$path])) {
                $result['retained']++;

                continue;
            }
            if (! $dryRun) {
                if (! $disk->delete($path)) {
                    throw new \RuntimeException('Failed to remove unreferenced digital file: '.$path);
                }
            }
            $result['deleted']++;
        }

        return $result;
    }
}
