<?php

namespace App\Session;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use SessionHandlerInterface;
use Symfony\Component\Finder\Finder;

// Standalone copy of Laravel 12's FileSessionHandler that also implements
// create_sid() and validateId(), which PHP 8.6 requires on SessionHandlerInterface
// (they become mandatory in PHP 9.0). Extending the framework class does not help:
// loading Illuminate\Session\FileSessionHandler itself triggers the deprecation.
// Logic mirrors the framework handler exactly.
class PhpCompatibleFileSessionHandler implements SessionHandlerInterface
{
    protected $files;

    protected $path;

    protected $minutes;

    public function __construct(Filesystem $files, $path, $minutes)
    {
        $this->path = $path;
        $this->files = $files;
        $this->minutes = $minutes;
    }

    public function open($savePath, $sessionName): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read($sessionId): string|false
    {
        if ($this->files->isFile($path = $this->path.'/'.$sessionId) && $this->files->lastModified($path) >= Carbon::now()->subMinutes($this->minutes)->getTimestamp()) {
            return $this->files->sharedGet($path);
        }

        return '';
    }

    public function write($sessionId, $data): bool
    {
        $this->files->put($this->path.'/'.$sessionId, $data, true);

        return true;
    }

    public function destroy($sessionId): bool
    {
        $this->files->delete($this->path.'/'.$sessionId);

        return true;
    }

    public function gc($lifetime): int
    {
        $files = Finder::create()->in($this->path)->files()->ignoreDotFiles(true)->date('<= now - '.$lifetime.' seconds');
        $deleted = 0;
        foreach ($files as $file) {
            $this->files->delete($file->getRealPath());
            $deleted++;
        }

        return $deleted;
    }

    // PHP 8.6+/9.0 SessionHandlerInterface additions.
    public function create_sid(): string
    {
        return Str::random(40);
    }

    public function validateId(string $id): bool
    {
        return is_string($id) && ctype_alnum($id) && strlen($id) === 40;
    }
}
