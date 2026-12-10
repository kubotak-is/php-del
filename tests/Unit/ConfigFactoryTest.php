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
        $this->putConfig(['dirs' => ['app', 'resources'], 'extensions' => ['php', 'css']]);

        $config = ConfigFactory::make();

        self::assertSame(['app', 'resources'], $config->getDirs());
        self::assertSame(['php', 'css'], $config->getExtensions());
    }

    public function testMissingConfigurationIsRejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to read configuration');

        @ConfigFactory::make();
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

    public function testMissingDirsIsRejected(): void
    {
        $this->putConfig(['extensions' => ['php']]);

        $this->expectException(InvalidArgumentException::class);

        ConfigFactory::make();
    }
}
