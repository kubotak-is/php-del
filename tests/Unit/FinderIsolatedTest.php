<?php
declare(strict_types=1);

use PHPDel\Config;
use PHPDel\Finder;
use PHPUnit\Framework\TestCase;

/**
 * Finder tests on generated workspaces, independent of the shared fixtures.
 */
final class FinderIsolatedTest extends TestCase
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

    public function testCountsFlagsAndTargetsPerFlag(): void
    {
        $this->put('src/a.php', "<?php\n// php-del start one\n// php-del end one\n// php-del line two\n");
        $this->put('src/b.php', "<?php\n// php-del line one\n// php-del line one\n");
        $this->put('src/plain.php', "<?php\necho 1;\n");

        $finder = $this->findFlags();

        self::assertCount(2, $finder->getTargetFileList());
        self::assertCount(2, $finder->getTargetFileList('one'));
        self::assertCount(1, $finder->getTargetFileList('two'));
        self::assertSame('one (3)', (string) $finder->getFlagList()->offsetGet('one'));
        self::assertSame('two (1)', (string) $finder->getFlagList()->offsetGet('two'));
        self::assertSame([], $finder->getSkippedFiles());
    }

    public function testEndAndIgnoreMarkersDoNotCreateFlags(): void
    {
        $this->put('src/a.php', "<?php\n// php-del end only\n// php-del ignore start\n");

        $finder = $this->findFlags();

        self::assertTrue($finder->getFlagList()->empty());
        self::assertCount(0, $finder->getTargetFileList());
    }

    public function testMisspelledMarkerIsNotDiscovered(): void
    {
        $this->put('src/a.php', "<?php\n// php-dell line typo\n");

        self::assertFalse($this->findFlags()->getFlagList()->has('typo'));
    }

    public function testInvalidUtf8FileWithMarkersIsReportedAsSkipped(): void
    {
        $file = $this->put('src/sjis.php', "<?php\n// \x82\xa0\n// php-del line legacy\n");
        $this->put('src/sjis-without-markers.php', "<?php\n// \x82\xa0\n");

        $finder = $this->findFlags();

        self::assertSame([$file], array_map('strval', array_keys($finder->getSkippedFiles())));
        self::assertTrue($finder->getFlagList()->empty());
    }

    public function testUnreadableFileIsReportedAsSkippedAndOthersAreScanned(): void
    {
        $locked = $this->put('src/a.php', "<?php\n// php-del line hidden\n");
        $this->put('src/b.php', "<?php\n// php-del line visible\n");
        $this->makeUnreadable($locked);

        $finder = $this->findFlags();

        self::assertSame([$locked => 'unable to read file (Permission denied)'], $finder->getSkippedFiles());
        self::assertTrue($finder->getFlagList()->has('visible'));
    }

    public function testUnreadableDirectoryIsReportedAsSkipped(): void
    {
        $this->put('src/locked/a.php', "<?php\n// php-del line hidden\n");
        $this->put('src/b.php', "<?php\n// php-del line visible\n");
        $this->makeUnreadable($this->workspace . '/src/locked');

        $finder = $this->findFlags();

        self::assertSame(
            [$this->workspace . '/src/locked' => 'unable to read directory (Permission denied)'],
            $finder->getSkippedFiles()
        );
        self::assertTrue($finder->getFlagList()->has('visible'));
    }

    public function testUnsearchableDirectoryIsReportedAsSkipped(): void
    {
        $this->put('src/locked/a.php', "<?php\n// php-del line hidden\n");
        $this->put('src/b.php', "<?php\n// php-del line visible\n");
        $this->makeUnsearchable($this->workspace . '/src/locked');

        $finder = $this->findFlags();

        self::assertSame(
            [$this->workspace . '/src/locked' => 'unable to access directory entries (Permission denied)'],
            $finder->getSkippedFiles()
        );
        self::assertTrue($finder->getFlagList()->has('visible'));
        self::assertFalse($finder->getFlagList()->has('hidden'));
    }

    public function testBrokenSymbolicLinkToTargetFileIsReportedAsSkipped(): void
    {
        $this->put('src/b.php', "<?php\n// php-del line visible\n");
        $link = $this->workspace . '/src/a.php';
        if (!@symlink($this->workspace . '/moved.php', $link)) {
            self::markTestSkipped('Symbolic links are not supported on this filesystem.');
        }
        @symlink($this->workspace . '/moved.txt', $this->workspace . '/src/other.txt');

        $finder = $this->findFlags();

        self::assertSame([$link => 'broken symbolic link'], $finder->getSkippedFiles());
        self::assertTrue($finder->getFlagList()->has('visible'));
    }

    private function findFlags(): Finder
    {
        $finder = new Finder(new Config(['dirs' => ['src']]));
        $finder->findFlag();

        return $finder;
    }
}
