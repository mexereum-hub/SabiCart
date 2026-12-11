<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductUploadScanTest extends TestCase
{
    private array $t;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->t = $this->makeTenant();
        config(['services.malware.command' => null, 'services.malware.clamav_path' => 'definitely-not-clamscan-xyz']);
    }

    private function upload(string $name, string $mime = 'application/octet-stream')
    {
        return $this->actingAs(User::find($this->t['user']))->post('/merchant/products', [
            'name' => 'Digital Good',
            'type' => 'digital',
            'price' => 1000,
            'file' => UploadedFile::fake()->create($name, 50, $mime),
        ]);
    }

    public function test_blocked_file_type_is_rejected_and_deleted(): void
    {
        $this->upload('evil.exe')->assertSessionHasErrors('file');
        $this->assertSame(0, DB::table('products')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_clean_upload_allowed_when_no_engine_best_effort(): void
    {
        $this->upload('guide.pdf', 'application/pdf')->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('products')->count());
        $this->assertNotNull(DB::table('products')->value('file_path'));
    }

    public function test_strict_mode_rejects_uploads_without_scanner(): void
    {
        config(['services.malware.mode' => 'strict']);
        $this->upload('guide.pdf', 'application/pdf')->assertSessionHasErrors('file');
        $this->assertSame(0, DB::table('products')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_strict_mode_allows_clean_scan_result(): void
    {
        config([
            'services.malware.mode' => 'strict',
            'services.malware.command' => escapeshellarg(PHP_BINARY).' -r '.escapeshellarg('exit(0);'),
        ]);
        $this->upload('guide.pdf', 'application/pdf')->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('products')->count());
    }
}
