<?php
declare(strict_types=1);

use League\CLImate\CLImate;
use League\CLImate\Util\Writer\Buffer;
use PHPDel\Application;
use PHPDel\ExitCode;
use PHPUnit\Framework\TestCase;

/**
 * In-process tests for Application. Arguments are injected and all output is
 * captured in a buffer, so the non-interactive paths can be asserted without
 * spawning a process (and are visible to code coverage).
 */
final class ApplicationTest extends TestCase
{
    use TemporaryWorkspace;

    private Buffer $buffer;

    protected function setUp(): void
    {
        $this->createWorkspace();
    }

    protected function tearDown(): void
    {
        $this->removeWorkspace();
    }

    public function testMissingConfigurationExitsWithTwo(): void
    {
        [$exit, $output] = $this->runApp(['--list-flags']);

        self::assertSame(2, $exit);
        self::assertStringContainsString('[ERROR] Unable to read configuration', $output);
    }

    public function testInvalidConfigurationExitsWithTwo(): void
    {
        $this->put('php-del.json', '{"dirs": "src"}');

        [$exit, $output] = $this->runApp(['--flag=a']);

        self::assertSame(2, $exit);
        self::assertStringContainsString('"dirs" configuration must be an array', $output);
    }

    public function testPerFileFailureIsReportedAndOtherFilesAreStillProcessed(): void
    {
        $this->putConfig(['dirs' => ['src']]);
        $broken = $this->put('src/A.php', "<?php\n// php-del start a\necho 1;\n");
        $good = $this->put('src/B.php', "<?php\nfoo(); // php-del line a\nbar();\n");

        [$exit, $output] = $this->runApp(['--flag=a']);

        self::assertSame(ExitCode::FILE_FAILURES, $exit);
        self::assertSame(3, $exit);
        self::assertStringContainsString('[ERROR] There is a start comment, but no end.', $output);
        self::assertStringContainsString('[ERROR] php-del finished with errors in 1 file', $output);
        self::assertStringContainsString('End php-del', $output);
        self::assertSame("<?php\n// php-del start a\necho 1;\n", file_get_contents($broken));
        self::assertSame("<?php\nbar();\n", file_get_contents($good));
    }

    public function testFailureSummaryCountsEveryFailedFile(): void
    {
        $this->putConfig(['dirs' => ['src'], 'extensions' => ['php', 'txt']]);
        $this->put('src/A.php', "<?php\n// php-del start a\n");
        $this->put('src/B.php', "<?php\n// php-del end a\n// php-del line a\n");
        $unsupported = $this->put('src/C.txt', "x // php-del line a\n");

        [$exit, $output] = $this->runApp(['--flag=a']);

        self::assertSame(3, $exit);
        self::assertStringContainsString('[ERROR] php-del finished with errors in 3 files', $output);
        self::assertSame("x // php-del line a\n", file_get_contents($unsupported));
    }

    public function testDryRunReportsPredictedFailuresWithThree(): void
    {
        $this->putConfig(['dirs' => ['src']]);
        $broken = $this->put('src/A.php', "<?php\n// php-del start a\n");
        $good = $this->put('src/B.php', "<?php\nfoo(); // php-del line a\nbar();\n");

        [$exit, $output] = $this->runApp(['--flag=a', '--dry-run']);

        self::assertSame(3, $exit);
        self::assertStringContainsString('B.php(1)', $output);
        self::assertSame("<?php\n// php-del start a\n", file_get_contents($broken));
        self::assertSame("<?php\nfoo(); // php-del line a\nbar();\n", file_get_contents($good));
    }

    public function testSuccessfulRunExitsWithZeroAndNoSummary(): void
    {
        $this->putConfig(['dirs' => ['src']]);
        $this->put('src/B.php', "<?php\nfoo(); // php-del line a\nbar();\n");

        [$exit, $output] = $this->runApp(['--flag=a']);

        self::assertSame(0, $exit);
        self::assertStringNotContainsString('finished with errors', $output);
        self::assertStringContainsString('End php-del', $output);
    }

    public function testRewritePreservesPermissionsAndLeavesNoTemporaryFiles(): void
    {
        $this->putConfig(['dirs' => ['src']]);
        $file = $this->put('src/A.php', "<?php\nfoo(); // php-del line a\nbar();\n");
        chmod($file, 0o640);

        [$exit, $output] = $this->runApp(['--flag=a']);

        self::assertSame(0, $exit);
        self::assertStringContainsString('A.php(1)', $output);
        self::assertSame("<?php\nbar();\n", file_get_contents($file));
        clearstatcache();
        self::assertSame(0o640, fileperms($file) & 0o777);
        self::assertSame(['A.php'], array_values(array_diff((array) scandir(dirname($file)), ['.', '..'])));
    }

    public function testRewriteWritesThroughSymbolicLinks(): void
    {
        $this->putConfig(['dirs' => ['src']]);
        $target = $this->put('shared/A.php', "<?php\nfoo(); // php-del line a\nbar();\n");
        mkdir($this->workspace . '/src');
        $link = $this->workspace . '/src/A.php';
        if (!@symlink($target, $link)) {
            self::markTestSkipped('Symbolic links are not supported on this filesystem.');
        }

        [$exit] = $this->runApp(['--flag=a']);

        self::assertSame(0, $exit);
        self::assertTrue(is_link($link));
        self::assertSame("<?php\nbar();\n", file_get_contents($target));
    }

    public function testRewriteKeepsHardLinksByWritingInPlace(): void
    {
        $this->putConfig(['dirs' => ['src']]);
        $file = $this->put('src/A.php', "<?php\nfoo(); // php-del line a\nbar();\n");
        $other = $this->workspace . '/A-link.php';
        if (!@link($file, $other)) {
            self::markTestSkipped('Hard links are not supported on this filesystem.');
        }
        $inode = fileinode($file);

        [$exit] = $this->runApp(['--flag=a']);

        self::assertSame(0, $exit);
        clearstatcache();
        self::assertSame($inode, fileinode($file));
        self::assertSame("<?php\nbar();\n", file_get_contents($other));
        self::assertSame(['A.php'], array_values(array_diff((array) scandir(dirname($file)), ['.', '..'])));
    }

    public function testRewriteSucceedsInReadOnlyDirectory(): void
    {
        $this->putConfig(['dirs' => ['src']]);
        $file = $this->put('src/A.php', "<?php\nfoo(); // php-del line a\nbar();\n");
        $tempBefore = glob(sys_get_temp_dir() . '/.php-del-*') ?: [];
        chmod(dirname($file), 0o555);

        try {
            [$exit, $output] = $this->runApp(['--flag=a']);
        } finally {
            chmod(dirname($file), 0o755);
        }

        self::assertSame(0, $exit);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertSame("<?php\nbar();\n", file_get_contents($file));
        self::assertSame(['A.php'], array_values(array_diff((array) scandir(dirname($file)), ['.', '..'])));
        self::assertSame($tempBefore, glob(sys_get_temp_dir() . '/.php-del-*') ?: []);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function modeProvider(): iterable
    {
        yield '--list-flags' => [['--list-flags']];
        yield '--flag' => [['--flag=a']];
        yield '--validate' => [['--validate']];
        yield '--dry-run' => [['--flag=a', '--dry-run']];
    }

    /**
     * @param list<string> $args
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('modeProvider')]
    public function testMissingConfiguredDirectoryExitsWithTwo(array $args): void
    {
        $this->putConfig(['dirs' => ['src', 'scr']]);
        $file = $this->put('src/A.php', "<?php\nfoo(); // php-del line a\nbar();\n");

        [$exit, $output] = $this->runApp($args);

        self::assertSame(2, $exit);
        self::assertStringContainsString('[ERROR] Configured directory does not exist: scr', $output);
        // The configuration is rejected before any file is touched.
        self::assertSame("<?php\nfoo(); // php-del line a\nbar();\n", file_get_contents($file));
    }

    public function testUnreadableFileIsSkippedWithWarningAndOthersAreProcessed(): void
    {
        $this->putConfig(['dirs' => ['src']]);
        $locked = $this->put('src/A.php', "<?php\nfoo(); // php-del line a\nbar();\n");
        $good = $this->put('src/B.php', "<?php\nfoo(); // php-del line a\nbar();\n");
        $this->makeUnreadable($locked);

        [$exit, $output] = $this->runApp(['--flag=a']);

        self::assertSame(0, $exit);
        self::assertStringContainsString("[WARNING] Skipped {$locked}: unable to read file (Permission denied)", $output);
        self::assertSame("<?php\nbar();\n", file_get_contents($good));
    }

    public function testUnreadableDirectoryIsSkippedWithWarning(): void
    {
        $this->putConfig(['dirs' => ['src']]);
        $this->put('src/locked/A.php', "<?php\nfoo(); // php-del line a\n");
        $good = $this->put('src/B.php', "<?php\nfoo(); // php-del line a\nbar();\n");
        $this->makeUnreadable($this->workspace . '/src/locked');

        [$exit, $output] = $this->runApp(['--flag=a']);

        self::assertSame(0, $exit);
        self::assertStringContainsString(
            "[WARNING] Skipped {$this->workspace}/src/locked: unable to read directory (Permission denied)",
            $output
        );
        self::assertSame("<?php\nbar();\n", file_get_contents($good));
    }

    public function testWarnsAboutFilesThatCannotBeScanned(): void
    {
        $this->putConfig(['dirs' => ['src']]);
        $this->put('src/sjis.php', "<?php\n// \x82\xa0\n// php-del line legacy\n");

        [$exit, $output] = $this->runApp(['--list-flags']);

        self::assertSame(0, $exit);
        self::assertStringContainsString('[WARNING] Skipped', $output);
        self::assertStringContainsString('sjis.php', $output);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function conflictingValidateOptionsProvider(): iterable
    {
        yield '--flag' => [['--validate', '--flag=a']];
        yield '--list-flags' => [['--validate', '--list-flags']];
        yield '--dry-run' => [['--validate', '--dry-run']];
    }

    /**
     * @param list<string> $args
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('conflictingValidateOptionsProvider')]
    public function testValidateRejectsConflictingOptions(array $args): void
    {
        $this->putConfig(['dirs' => ['src']]);

        [$exit, $output] = $this->runApp($args);

        self::assertSame(2, $exit);
        self::assertStringContainsString('cannot be combined', $output);
    }

    public function testValidateReportsConfigurationErrorsWithTwo(): void
    {
        [$exit, $output] = $this->runApp(['--validate']);

        self::assertSame(2, $exit);
        self::assertStringContainsString('[ERROR]', $output);
    }

    /**
     * @param list<string> $args
     * @return array{int, string}
     */
    private function runApp(array $args): array
    {
        $cli = new CLImate();
        $this->buffer = new Buffer();
        $cli->output->add('out', $this->buffer);
        $cli->output->add('error', $this->buffer);
        $cli->output->add('buffer', $this->buffer);
        $cli->output->defaultTo('out');

        $exit = (new Application($cli, array_merge(['php-del'], $args)))->main();

        return [$exit, $this->buffer->get()];
    }
}
