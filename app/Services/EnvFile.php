<?php

namespace App\Services;

use RuntimeException;

class EnvFile
{
    private string $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?: app()->environmentFilePath();
    }

    public function set(array $values): void
    {
        $contents = is_file($this->path) ? (string) file_get_contents($this->path) : '';
        foreach ($values as $key => $value) {
            $key = (string) $key;
            if (! preg_match('/^[A-Z0-9_]+$/', $key)) {
                continue;
            }
            $line = $key.'='.$this->format($value);
            if (preg_match('/^'.preg_quote($key, '/').'=.*$/m', $contents)) {
                $contents = preg_replace('/^'.preg_quote($key, '/').'=.*$/m', $line, $contents, 1);
            } else {
                $contents = rtrim($contents, "\r\n")."\n".$line."\n";
            }
        }
        if (@file_put_contents($this->path, $contents) === false) {
            throw new RuntimeException('Unable to write the environment file. Check file permissions.');
        }
    }

    private function format(?string $value): string
    {
        $value = (string) $value;
        if ($value === '') {
            return '';
        }
        if (preg_match('/[\s#"\'\\\\]/', $value)) {
            return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
        }

        return $value;
    }
}
