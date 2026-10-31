<?php

namespace App\Libraries;

final class Partitions
{
    public function __construct(private readonly string $directory = FCPATH . 'pdf')
    {
    }

    public static function validFilename(string $filename): bool
    {
        return preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*\.pdf$/iD', $filename) === 1
            && ! str_contains($filename, '..');
    }

    public function available(string $filename): bool
    {
        if (! self::validFilename($filename)) {
            log_message('error', 'Invalid referenced partition filename; check song metadata.');

            return false;
        }

        $root = realpath($this->directory);
        if ($root === false) {
            return false;
        }

        $file = realpath($root . DIRECTORY_SEPARATOR . $filename);

        return $file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR)
            && is_file($file) && is_readable($file);
    }
}
