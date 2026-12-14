<?php
declare(strict_types=1);

namespace PHPDel;

use Generator;
use PHPDel\File\AllFileList;

readonly class FileFinder
{
    public function __construct(private Config $config)
    {
    }

    public function find(): AllFileList
    {
        return new AllFileList(iterator_to_array($this->findFiles(), false));
    }

    /**
     * Enumerate configured files in a stable, sorted order.
     *
     * Entries whose names start with "." are skipped. Directory names are
     * used literally (no glob expansion), and each real directory is visited
     * at most once, so symbolic-link cycles terminate. A directory that
     * cannot be listed is reported through $onUnreadable instead of being
     * skipped silently.
     *
     * @param (callable(string): void)|null $onPath
     * @param (callable(string, string): void)|null $onUnreadable receives the path and the reason
     * @return Generator<int, string>
     */
    public function findFiles(?callable $onPath = null, ?callable $onUnreadable = null): Generator
    {
        $extensions = array_fill_keys($this->config->getExtensions(), true);
        /** @var array<string, true> $visited */
        $visited = [];

        foreach ($this->rootDirs() as $dir) {
            yield from $this->walk($dir, $extensions, $onPath, $onUnreadable, $visited);
        }
    }

    /**
     * @return list<string>
     */
    private function rootDirs(): array
    {
        $candidates = [];
        $roots = [];

        foreach ($this->config->getDirs() as $dir) {
            $path = getcwd() . '/' . $dir;
            $key = realpath($path);
            $key = $key === false ? rtrim($path, DIRECTORY_SEPARATOR) : $key;
            $candidates[$key] = $path;
        }

        uksort(
            $candidates,
            static function (string $a, string $b): int {
                $length = strlen($a) <=> strlen($b);

                return $length !== 0 ? $length : strcmp($a, $b);
            }
        );

        foreach ($candidates as $key => $path) {
            if ($this->isNestedRoot($key, $roots)) {
                continue;
            }

            $roots[$key] = $path;
        }

        return array_values($roots);
    }

    /**
     * @param array<string, string> $roots
     */
    private function isNestedRoot(string $key, array $roots): bool
    {
        foreach (array_keys($roots) as $root) {
            if ($key === $root || str_starts_with($key . DIRECTORY_SEPARATOR, $root . DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, true> $extensions
     * @param (callable(string): void)|null $onPath
     * @param (callable(string, string): void)|null $onUnreadable
     * @param array<string, true> $visited
     * @return Generator<int, string>
     */
    private function walk(
        string $dir,
        array $extensions,
        ?callable $onPath,
        ?callable $onUnreadable,
        array &$visited
    ): Generator
    {
        $report = static function (string $path, string $reason) use ($onUnreadable): void {
            if ($onUnreadable !== null) {
                $onUnreadable($path, $reason);
            }
        };
        $real = realpath($dir);

        if ($real !== false && isset($visited[$real])) {
            return;
        }

        if ($real === false || !is_dir($real)) {
            $report($dir, 'directory does not exist');
            return;
        }

        $visited[$real] = true;
        error_clear_last();
        // The failure is reported below, so the PHP warning is redundant.
        $names = @scandir($dir);

        if ($names === false) {
            $report($dir, FilesystemError::describe('unable to read directory'));
            return;
        }

        // Entries that were listed but cannot be inspected, typically because
        // the directory is readable but not searchable (no execute bit).
        $inaccessible = false;

        foreach ($names as $name) {
            if ($name === '' || $name[0] === '.') {
                continue;
            }

            $item = $dir . '/' . $name;

            if ($onPath !== null) {
                $onPath($item);
            }

            if (is_dir($item)) {
                yield from $this->walk($item, $extensions, $onPath, $onUnreadable, $visited);
                continue;
            }

            $wanted = isset($extensions[pathinfo($item, PATHINFO_EXTENSION)]);

            if (is_file($item)) {
                if ($wanted) {
                    yield $item;
                }
                continue;
            }

            if (is_link($item)) {
                // A dangling link to a file that would have been scanned.
                if ($wanted && !file_exists($item)) {
                    $report($item, 'broken symbolic link');
                }
                continue;
            }

            if (!file_exists($item)) {
                $inaccessible = true;
            }
            // Anything else (FIFO, socket, device) is not a source file.
        }

        if ($inaccessible) {
            $report($dir, 'unable to access directory entries (Permission denied)');
        }
    }
}
