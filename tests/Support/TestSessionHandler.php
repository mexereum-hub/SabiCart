<?php

namespace Tests\Support;

use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

// PHP 8.6 emits an E_WARNING at class-declaration time for any
// SessionHandlerInterface implementation missing create_sid()/validateId(),
// and Laravel's error handler turns that into a 500. Laravel 12's built-in
// handlers predate the requirement, so tests register this compliant
// in-memory handler as the "test" session driver instead.
class TestSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    private array $data = [];

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        return $this->data[$id] ?? '';
    }

    public function write(string $id, string $data): bool
    {
        $this->data[$id] = $data;
        return true;
    }

    public function destroy(string $id): bool
    {
        unset($this->data[$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return 0;
    }

    public function create_sid(): string
    {
        return 'test-'.bin2hex(random_bytes(16));
    }

    public function validateId(string $id): bool
    {
        return true;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }
}
