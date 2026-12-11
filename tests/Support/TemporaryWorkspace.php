<?php
declare(strict_types=1);

/**
 * Creates an isolated working directory and makes it the current working
 * directory for the duration of a test, so code that resolves paths through
 * getcwd() never touches the repository's own fixtures.
 */
trait TemporaryWorkspace
{
    private string $workspace = '';
    private string $originalCwd = '';

    private function createWorkspace(): string
    {
        $base = sys_get_temp_dir() . '/php-del-test-' . uniqid('', true);

        if (!mkdir($base, 0777, true) && !is_dir($base)) {
            self::fail("Unable to create workspace: {$base}");
        }

        $real = realpath($base);
        self::assertIsString($real);

        $cwd = getcwd();
        self::assertIsString($cwd);

        $this->originalCwd = $cwd;
        $this->workspace = $real;
        chdir($this->workspace);

        return $this->workspace;
    }

    /** @var list<string> */
    private array $unreadablePaths = [];

    /**
     * Remove all permissions from a file or directory. Skips the test when the
     * current user can still read it (for example when running as root).
     */
    private function makeUnreadable(string $path): void
    {
        chmod($path, 0);
        $this->unreadablePaths[] = $path;
        clearstatcache();

        if (is_readable($path)) {
            self::markTestSkipped('File permissions are not enforced for the current user (for example root).');
        }
    }

    /**
     * Make a directory listable but not searchable (mode 0444), so its
     * entries can be named but not inspected. Skips the test when the
     * current user can still inspect them (for example when running as root).
     */
    private function makeUnsearchable(string $dir): void
    {
        $entries = array_values(array_diff((array) scandir($dir), ['.', '..']));
        chmod($dir, 0o444);
        $this->unreadablePaths[] = $dir;
        clearstatcache();

        if ($entries === [] || file_exists($dir . '/' . $entries[0])) {
            self::markTestSkipped('File permissions are not enforced for the current user (for example root).');
        }
    }

    private function removeWorkspace(): void
    {
        // Restore in reverse order so that a locked parent is reopened before
        // the paths below it.
        foreach (array_reverse($this->unreadablePaths) as $path) {
            @chmod($path, 0o755);
        }
        $this->unreadablePaths = [];

        if ($this->originalCwd !== '') {
            chdir($this->originalCwd);
        }

        if ($this->workspace !== '') {
            self::removeDirectory($this->workspace);
        }
    }

    private function put(string $relative, string $contents): string
    {
        $path = $this->workspace . '/' . $relative;
        $dir = dirname($path);

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function putConfig(array $config): void
    {
        $this->put('php-del.json', (string) json_encode($config, JSON_PRETTY_PRINT));
    }

    private static function removeDirectory(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            /** @var SplFileInfo $item */
            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
                continue;
            }

            unlink($item->getPathname());
        }

        rmdir($dir);
    }
}
