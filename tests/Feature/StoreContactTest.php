<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Services\StoreContact;
use Tests\TestCase;

class StoreContactTest extends TestCase
{
    private function storeWithWa(): array
    {
        $id = $this->makeStore(['phone_number_id' => '1234567890', 'whatsapp_token' => encrypt('wa-token')]);
        return [$id, DB::table('stores')->find($id)];
    }

    public function test_meta_display_number_is_used_and_cached(): void
    {
        [$id, $store] = $this->storeWithWa();
        Http::fake([
            'graph.facebook.com/*' => Http::response(['display_phone_number' => '+234 801 234 5678']),
        ]);

        $this->assertSame('2348012345678', StoreContact::whatsapp($store));
        $this->assertSame('2348012345678', StoreContact::whatsapp($store));
        Http::assertSentCount(1); // second call served from cache
    }

    public function test_falls_back_to_owner_phone_without_whatsapp_creds(): void
    {
        $storeId = $this->makeStore(['phone_number_id' => null, 'whatsapp_token' => null]);
        $userId = $this->makeMerchant($storeId, ['phone' => '0801 234 5678']);
        $store = DB::table('stores')->find($storeId);

        // NGN store + local-format owner phone -> country code expansion.
        $this->assertSame('2348012345678', StoreContact::whatsapp($store));
    }

    public function test_empty_meta_result_falls_back_to_owner(): void
    {
        [$id, $store] = $this->storeWithWa();
        $this->makeMerchant($id, ['phone' => '2348099999999']);
        Http::fake(['graph.facebook.com/*' => Http::response(['display_phone_number' => null])]);

        $this->assertSame('2348099999999', StoreContact::whatsapp($store));
    }
}
