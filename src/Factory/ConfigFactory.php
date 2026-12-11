<?php
declare(strict_types=1);

namespace PHPDel\Factory;

use PHPDel\Config;
use PHPDel\FilesystemError;

class ConfigFactory
{
    public static function make(): Config
    {
        $cwd = getcwd();

        if ($cwd === false) {
            throw new \RuntimeException('Unable to determine the current working directory.');
        }

        $path = $cwd . "/php-del.json";

        if (is_dir($path)) {
            throw new \RuntimeException("Unable to read configuration: {$path} is a directory");
        }

        error_clear_last();
        // Reported by the exception below, so the PHP warning is redundant.
        $json = @file_get_contents($path);

        if ($json === false) {
            throw new \RuntimeException(
                FilesystemError::describe("Unable to read configuration: {$path}")
            );
        }

        $json = mb_convert_encoding($json, 'UTF8', 'ASCII,JIS,UTF-8,EUC-JP,SJIS-WIN');

        if ($json === false) {
            throw new \RuntimeException("Unable to convert configuration encoding: {$path}");
        }

        $arr = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($arr)) {
            throw new \InvalidArgumentException('The configuration root must be an object.');
        }

        $config = new Config($arr);

        foreach ($config->getDirs() as $dir) {
            self::assertDirectory($cwd, $dir);
        }

        return $config;
    }

    /**
     * Configured directories are resolved relative to the working directory,
     * so a typo must fail loudly instead of turning into an empty scan.
     */
    private static function assertDirectory(string $cwd, string $dir): void
    {
        if (str_starts_with($dir, '/')) {
            throw new \InvalidArgumentException(
                "Configured directory must be relative to the working directory: {$dir}"
            );
        }

        $path = $cwd . '/' . $dir;

        if (is_dir($path)) {
            return;
        }

        if (file_exists($path)) {
            throw new \InvalidArgumentException("Configured directory is not a directory: {$dir}");
        }

        // file_exists() is also false when an ancestor cannot be searched, so
        // tell "missing" apart from "hidden by permissions".
        $ancestor = dirname($path);

        while (!is_dir($ancestor) && $ancestor !== dirname($ancestor)) {
            $ancestor = dirname($ancestor);
        }

        if (!is_executable($ancestor)) {
            throw new \InvalidArgumentException(
                "Configured directory is not accessible: {$dir} (Permission denied)"
            );
        }

        throw new \InvalidArgumentException("Configured directory does not exist: {$dir}");
    }
}
