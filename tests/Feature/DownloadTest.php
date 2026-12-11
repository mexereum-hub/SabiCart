<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DownloadTest extends TestCase
{
    private int $storeId;
    private int $productId;
    private int $orderId;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->storeId = $this->makeStore();
        $path = 'digital/'.$this->storeId.'/ebook.txt';
        Storage::disk('local')->put($path, 'SECRET-EBOOK-CONTENT');
        $this->productId = $this->makeProduct($this->storeId, [
            'type' => 'digital', 'stock' => null, 'file_path' => $path,
        ]);
        $this->orderId = $this->makeOrder($this->storeId, [
            'payment_status' => 'paid', 'method' => 'digital',
        ]);
        $this->token = $this->grant($this->storeId, $this->orderId, $this->productId, time() + 86400);
    }

    private function grant(int $store, int $order, int $product, int $expires): string
    {
        return rtrim(strtr(Crypt::encryptString(json_encode([
            'store' => $store, 'order' => $order, 'product' => $product, 'expires' => $expires,
        ])), '+/', '-_'), '=');
    }

    public function test_link_shows_confirmation_form_not_the_file(): void
    {
        $this->get('/download/'.$this->token)
            ->assertOk()
            ->assertSee('Confirm it is you')
            ->assertDontSee('SECRET-EBOOK-CONTENT');
    }

    public function test_wrong_contact_is_rejected(): void
    {
        $this->post('/download/'.$this->token, ['contact' => 'attacker@evil.com'])
            ->assertSessionHasErrors('contact');
    }

    public function test_email_unlocks_download(): void
    {
        $this->post('/download/'.$this->token, ['contact' => 'buyer@example.com'])
            ->assertOk()
            ->assertDownload('ebook.txt');
    }

    public function test_formatted_phone_unlocks_download(): void
    {
        $this->post('/download/'.$this->token, ['contact' => '+234 801-234-5678'])
            ->assertOk()
            ->assertDownload('ebook.txt');
    }

    public function test_expired_token_is_rejected(): void
    {
        $old = $this->grant($this->storeId, $this->orderId, $this->productId, time() - 10);
        $this->get('/download/'.$old)->assertNotFound();
        $this->post('/download/'.$old, ['contact' => 'buyer@example.com'])->assertNotFound();
    }

    public function test_unpaid_order_token_is_rejected(): void
    {
        $unpaid = $this->makeOrder($this->storeId, ['payment_status' => 'pending']);
        $token = $this->grant($this->storeId, $unpaid, $this->productId, time() + 3600);
        $this->get('/download/'.$token)->assertNotFound();
    }

    public function test_tampered_token_is_rejected(): void
    {
        $this->get('/download/'.rtrim(strtr('!!!not-base64!!!', '+/', '-_'), '='))->assertNotFound();
    }
}
