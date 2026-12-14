<?php
declare(strict_types=1);

use PHPDel\Factory\ConfigFactory;
use PHPUnit\Framework\TestCase;

final class ConfigFactoryTest extends TestCase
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

    public function testLoadsConfigurationFromCurrentWorkingDirectory(): void
    {
        mkdir($this->workspace . '/app');
        mkdir($this->workspace . '/resources');
        $this->putConfig(['dirs' => ['app', 'resources'], 'extensions' => ['php', 'css']]);

        $config = ConfigFactory::make();

        self::assertSame(['app', 'resources'], $config->getDirs());
        self::assertSame(['php', 'css'], $config->getExtensions());
    }

    public function testMissingConfigurationIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to read configuration');

        ConfigFactory::make();
    }

    public function testInvalidJsonIsRejected(): void
    {
        $this->put('php-del.json', '{"dirs": [');

        $this->expectException(JsonException::class);

        ConfigFactory::make();
    }

    public function testNonObjectRootIsRejected(): void
    {
        $this->put('php-del.json', '"src"');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('root must be an object');

        ConfigFactory::make();
    }

    public function testMissingConfiguredDirectoryIsRejected(): void
    {
        $this->put('src/a.php', "<?php\n");
        $this->putConfig(['dirs' => ['src', 'scr']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Configured directory does not exist: scr');

        ConfigFactory::make();
    }

    public function testConfiguredFileInsteadOfDirectoryIsRejected(): void
    {
        $this->put('src.php', "<?php\n");
        $this->putConfig(['dirs' => ['src.php']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Configured directory is not a directory: src.php');

        ConfigFactory::make();
    }

    public function testAbsoluteDirectoryIsRejected(): void
    {
        $this->putConfig(['dirs' => [$this->workspace]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Configured directory must be relative to the working directory');

        ConfigFactory::make();
    }

    public function testDirectoryHiddenByPermissionsIsReportedAsNotAccessible(): void
    {
        $this->put('private/src/a.php', "<?php\n");
        $this->putConfig(['dirs' => ['private/src']]);
        $this->makeUnreadable($this->workspace . '/private');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Configured directory is not accessible: private/src (Permission denied)');

        ConfigFactory::make();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function acceptedDirectoryProvider(): iterable
    {
        yield 'trailing slash' => ['src/'];
        yield 'nested' => ['src/sub'];
        yield 'symbolic link' => ['link'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('acceptedDirectoryProvider')]
    public function testExistingDirectoryFormsAreAccepted(string $dir): void
    {
        $this->put('src/sub/a.php', "<?php\n");
        if ($dir === 'link' && !@symlink($this->workspace . '/src', $this->workspace . '/link')) {
            self::markTestSkipped('Symbolic links are not supported on this filesystem.');
        }
        $this->putConfig(['dirs' => [$dir]]);

        self::assertSame([$dir], ConfigFactory::make()->getDirs());
    }

    public function testBrokenSymbolicLinkDirectoryIsRejected(): void
    {
        if (!@symlink($this->workspace . '/gone', $this->workspace . '/link')) {
            self::markTestSkipped('Symbolic links are not supported on this filesystem.');
        }
        $this->putConfig(['dirs' => ['link']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Configured directory does not exist: link');

        ConfigFactory::make();
    }

    public function testConfigurationThatIsADirectoryIsRejected(): void
    {
        mkdir($this->workspace . '/php-del.json');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('php-del.json is a directory');

        ConfigFactory::make();
    }

    public function testMissingDirsIsRejected(): void
    {
        $this->putConfig(['extensions' => ['php']]);

        $this->expectException(InvalidArgumentException::class);

        ConfigFactory::make();
    }
}
