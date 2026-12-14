<?php
declare(strict_types=1);

use PHPDel\Config;
use PHPDel\Validation\Diagnostic;
use PHPDel\Validation\ValidationResult;
use PHPDel\Validation\ValidationRunner;
use PHPUnit\Framework\TestCase;

final class ValidationRunnerTest extends TestCase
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

    public function testCountsFilesAndMarkersAndUsesRelativePaths(): void
    {
        $this->put('src/a.php', "<?php\n// php-del start a\n// php-del end a\n");
        $this->put('src/plain.php', "<?php\necho 1;\n");
        $this->put('src/broken.php', "<?php\n// php-del start b\n");

        $result = $this->validate(['php']);

        self::assertSame(3, $result->fileCount);
        self::assertSame(3, $result->markerCount);
        self::assertSame(['src/broken.php:2:4 [PDEL001] start "b" has no matching end'], $this->lines($result));
        self::assertSame(1, $result->exitCode());
    }

    public function testInvalidUtf8FileWithMarkersIsARuntimeError(): void
    {
        $this->put('src/sjis.php', "<?php\n// \x82\xa0\n// php-del line legacy\n");
        $this->put('src/sjis-without-markers.php', "<?php\n// \x82\xa0\n");

        $result = $this->validate(['php']);

        self::assertCount(1, $result->diagnostics);
        self::assertSame('PDEL014', $result->diagnostics[0]->id);
        self::assertSame('src/sjis.php', $result->diagnostics[0]->path);
        self::assertSame(2, $result->exitCode());
    }

    public function testUnreadableDirectoryIsARuntimeError(): void
    {
        $this->put('src/locked/a.php', "<?php\n// php-del line a\n");
        $this->put('src/b.php', "<?php\n");
        $this->makeUnreadable($this->workspace . '/src/locked');

        $result = $this->validate(['php']);

        self::assertSame(['src/locked:1:1 [PDEL013] unable to read directory (Permission denied)'], $this->lines($result));
        self::assertSame(2, $result->exitCode());
    }

    public function testUnsearchableDirectoryIsARuntimeError(): void
    {
        $this->put('src/locked/a.php', "<?php\n// php-del start a\n");
        $this->put('src/b.php', "<?php\n");
        $this->makeUnsearchable($this->workspace . '/src/locked');

        $result = $this->validate(['php']);

        self::assertSame(
            ['src/locked:1:1 [PDEL013] unable to access directory entries (Permission denied)'],
            $this->lines($result)
        );
        self::assertSame(2, $result->exitCode());
    }

    public function testUnreadableFileIsARuntimeError(): void
    {
        $locked = $this->put('src/a.php', "<?php\n// php-del line a\n");
        $this->makeUnreadable($locked);

        $result = $this->validate(['php']);

        self::assertSame(['src/a.php:1:1 [PDEL013] unable to read file (Permission denied)'], $this->lines($result));
        self::assertSame(2, $result->exitCode());
    }

    public function testUnsupportedExtensionIsARuntimeError(): void
    {
        $this->put('src/a.txt', 'no markers here');

        $result = $this->validate(['txt']);

        self::assertSame(['src/a.txt:1:1 [PDEL012] extension "txt" is not supported'], $this->lines($result));
        self::assertSame(2, $result->exitCode());
    }

    public function testReportsEveryVisitedPath(): void
    {
        $this->put('src/a.php', '');
        $visited = 0;

        (new ValidationRunner(new Config(['dirs' => ['src']])))->run(function () use (&$visited): void {
            ++$visited;
        });

        self::assertSame(1, $visited);
    }

    public function testResultExitCodePrefersRuntimeErrors(): void
    {
        $marker = new Diagnostic('a.php', 1, 1, 'PDEL001', 'marker error');
        $runtime = new Diagnostic('b.php', 1, 1, 'PDEL012', 'runtime error', true);

        self::assertSame(0, (new ValidationResult([], 0, 0))->exitCode());
        self::assertSame(1, (new ValidationResult([$marker], 1, 1))->exitCode());
        self::assertSame(2, (new ValidationResult([$marker, $runtime], 2, 1))->exitCode());
    }

    public function testResultCountsDistinctErrorFiles(): void
    {
        $result = new ValidationResult([
            new Diagnostic('a.php', 1, 1, 'PDEL001', 'x'),
            new Diagnostic('a.php', 2, 1, 'PDEL002', 'y'),
            new Diagnostic('b.php', 1, 1, 'PDEL001', 'z'),
        ], 2, 3);

        self::assertSame(2, $result->errorFileCount());
    }

    /**
     * @param list<string> $extensions
     */
    private function validate(array $extensions): ValidationResult
    {
        return (new ValidationRunner(new Config(['dirs' => ['src'], 'extensions' => $extensions])))->run();
    }

    /**
     * @return list<string>
     */
    private function lines(ValidationResult $result): array
    {
        return array_map(static fn (Diagnostic $diagnostic): string => (string) $diagnostic, $result->diagnostics);
    }
}
