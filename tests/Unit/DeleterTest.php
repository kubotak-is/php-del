<?php
declare(strict_types=1);

use PHPDel\Deleter;
use PHPUnit\Framework\TestCase;

final class DeleterTest extends TestCase
{
    public function testDeleter(): void
    {
        $text = file_get_contents(__DIR__ . '/../actual/delete_flag/DeleteFlag.php');
        self::assertIsString($text);

        $deleter = new Deleter($text);

        self::assertTrue($deleter->isDelete('delete_flag'));
        self::assertFalse($deleter->isDelete('not_delete_flag'));
    }

    public function testDeleterForBlade(): void
    {
        $text = file_get_contents(__DIR__ . '/../actual/delete_flag/delete_flag.blade.php');
        self::assertIsString($text);

        $deleter = new Deleter($text);

        self::assertTrue($deleter->isDelete('delete_flag'));
        self::assertFalse($deleter->isDelete('not_delete_flag'));
    }

    public function testDeleterForCss(): void
    {
        $text = file_get_contents(__DIR__ . '/../actual/delete_flag/delete_flag.css');
        self::assertIsString($text);

        $deleter = new Deleter($text);

        self::assertTrue($deleter->isDelete('delete_flag'));
        self::assertFalse($deleter->isDelete('not_delete_flag'));
    }

    public function testDeleterForAltCss(): void
    {
        $text = file_get_contents(__DIR__ . '/../actual/delete_flag/delete_flag.scss');
        self::assertIsString($text);

        $deleter = new Deleter($text);

        self::assertTrue($deleter->isDelete('delete_flag'));
        self::assertFalse($deleter->isDelete('not_delete_flag'));
    }

    public function testDeleteFlagMustMatchCompletely(): void
    {
        $deleter = new Deleter('/** php-del file release_candidate */');

        self::assertTrue($deleter->isDelete('release_candidate'));
        self::assertFalse($deleter->isDelete('release'));
    }

    public function testDeleteRemovesMatchingFile(): void
    {
        $file = $this->createTemporaryFile();
        $deleter = new Deleter('/** php-del file release */');

        self::assertTrue($deleter->delete($file, 'release'));
        self::assertFileDoesNotExist($file);
    }

    public function testDryRunDoesNotRemoveMatchingFile(): void
    {
        $file = $this->createTemporaryFile();
        $deleter = new Deleter('/** php-del file release */');

        try {
            self::assertTrue($deleter->delete($file, 'release', true));
            self::assertFileExists($file);
        } finally {
            unlink($file);
        }
    }

    public function testDeleteReturnsFalseAndKeepsFileWithoutMatchingMarker(): void
    {
        $file = $this->createTemporaryFile();

        try {
            self::assertFalse((new Deleter('/** php-del file other */'))->delete($file, 'release'));
            self::assertFileExists($file);
        } finally {
            unlink($file);
        }
    }

    public function testMisspelledMarkerIsNotADeleteMarker(): void
    {
        self::assertFalse((new Deleter('/** php-dell file release */'))->isDelete('release'));
    }

    public function testFlagWithRegexCharactersIsMatchedLiterally(): void
    {
        $deleter = new Deleter('/** php-del file a=1 */');

        self::assertTrue($deleter->isDelete('a=1'));
        self::assertFalse($deleter->isDelete('a'));
        self::assertFalse((new Deleter('/** php-del file aX1 */'))->isDelete('a.1'));
    }

    public function testFullWidthSpaceSeparatorIsAccepted(): void
    {
        self::assertTrue((new Deleter("// php-del\u{3000}file\u{3000}release\n"))->isDelete('release'));
    }

    public function testInvalidUtf8IsReportedInsteadOfIgnored(): void
    {
        $this->expectException(RuntimeException::class);

        (new Deleter("// \x82\xa0 php-del file release\n"))->isDelete('release');
    }

    private function createTemporaryFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'php-del-');
        self::assertIsString($file);

        return $file;
    }
}
