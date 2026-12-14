<?php
declare(strict_types=1);

use PHPDel\Config;
use PHPDel\FileFinder;
use PHPUnit\Framework\TestCase;

final class FileFinderTest extends TestCase
{
    use TemporaryWorkspace;

    protected function setUp(): void
    {
        $this->createWorkspace();
    }

    protected function tearDown(): void
    {
        $this->removeWorkspace();
    }

    public function testFindsConfiguredExtensionsRecursivelyInSortedOrder(): void
    {
        $this->put('src/b.php', '');
        $this->put('src/a.php', '');
        $this->put('src/sub/c.php', '');
        $this->put('src/style.css', '');
        $this->put('src/readme.md', '');

        self::assertSame(
            ['src/a.php', 'src/b.php', 'src/style.css', 'src/sub/c.php'],
            $this->find(['src'], ['php', 'css'])
        );
    }

    public function testDirectoryNamesAreNotTreatedAsGlobPatterns(): void
    {
        $this->put('src/v[1]/a.php', '');
        $this->put('src/*/b.php', '');
        $this->put('src/x?y/c.php', '');

        self::assertSame(['src/*/b.php', 'src/v[1]/a.php', 'src/x?y/c.php'], $this->find(['src'], ['php']));
        self::assertSame(['src/v[1]/a.php'], $this->find(['src/v[1]'], ['php']));
    }

    public function testSkipsDotEntries(): void
    {
        $this->put('src/.hidden/a.php', '');
        $this->put('src/.b.php', '');
        $this->put('src/c.php', '');

        self::assertSame(['src/c.php'], $this->find(['src'], ['php']));
    }

    public function testExtensionMatchingIsCaseSensitive(): void
    {
        $this->put('src/a.PHP', '');
        $this->put('src/b.php', '');

        self::assertSame(['src/b.php'], $this->find(['src'], ['php']));
    }

    public function testSymbolicLinkCyclesTerminateWithoutDuplicates(): void
    {
        $this->put('src/a.php', '');
        mkdir($this->workspace . '/src/loop');
        if (!@symlink($this->workspace . '/src', $this->workspace . '/src/loop/up')) {
            self::markTestSkipped('Symbolic links are not supported on this filesystem.');
        }

        self::assertSame(['src/a.php'], $this->find(['src'], ['php']));
    }

    public function testNestedAndDuplicateRootsAreScannedOnce(): void
    {
        $this->put('src/a.php', '');
        $this->put('src/sub/b.php', '');

        self::assertSame(['src/a.php', 'src/sub/b.php'], $this->find(['src/sub', 'src', 'src'], ['php']));
    }

    public function testMissingDirectoryYieldsNothing(): void
    {
        self::assertSame([], $this->find(['missing'], ['php']));
    }

    public function testReportsEveryVisitedPath(): void
    {
        $this->put('src/a.php', '');
        $this->put('src/sub/b.txt', '');
        $visited = [];

        $finder = new FileFinder(new Config(['dirs' => ['src'], 'extensions' => ['php']]));
        iterator_to_array($finder->findFiles(function (string $path) use (&$visited): void {
            $visited[] = substr($path, strlen($this->workspace) + 1);
        }), false);

        self::assertSame(['src/a.php', 'src/sub', 'src/sub/b.txt'], $visited);
    }

    public function testReportsUnreadableDirectoriesThroughTheCallback(): void
    {
        $this->put('src/locked/a.php', '');
        $this->put('src/b.php', '');
        $this->makeUnreadable($this->workspace . '/src/locked');
        $reported = [];

        $finder = new FileFinder(new Config(['dirs' => ['src'], 'extensions' => ['php']]));
        $files = iterator_to_array($finder->findFiles(null, function (string $path, string $reason) use (&$reported): void {
            $reported[] = [substr($path, strlen($this->workspace) + 1), $reason];
        }), false);

        self::assertSame([$this->workspace . '/src/b.php'], $files);
        self::assertSame([['src/locked', 'unable to read directory (Permission denied)']], $reported);
    }

    public function testReportsMissingRootThroughTheCallback(): void
    {
        $reported = [];

        $finder = new FileFinder(new Config(['dirs' => ['missing'], 'extensions' => ['php']]));
        iterator_to_array($finder->findFiles(null, function (string $path, string $reason) use (&$reported): void {
            $reported[] = [substr($path, strlen($this->workspace) + 1), $reason];
        }), false);

        self::assertSame([['missing', 'directory does not exist']], $reported);
    }

    /**
     * @param list<string> $dirs
     * @param list<string> $extensions
     * @return list<string>
     */
    private function find(array $dirs, array $extensions): array
    {
        $finder = new FileFinder(new Config(['dirs' => $dirs, 'extensions' => $extensions]));

        return array_map(
            fn (string $path): string => substr($path, strlen($this->workspace) + 1),
            $finder->find()->getArrayCopy()
        );
    }
}
