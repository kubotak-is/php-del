<?php
declare(strict_types=1);

use PHPDel\ExitCode;
use PHPUnit\Framework\TestCase;

/**
 * Exit codes are a documented public contract (README, docs/usage.md);
 * changing a value is a breaking change.
 */
final class ExitCodeTest extends TestCase
{
    public function testValuesMatchTheDocumentedContract(): void
    {
        self::assertSame(
            [
                'SUCCESS' => 0,
                'UNKNOWN_FLAG' => 1,
                'MARKER_ERRORS' => 1,
                'CONFIG_ERROR' => 2,
                'VALIDATION_INCOMPLETE' => 2,
                'FILE_FAILURES' => 3,
            ],
            (new ReflectionClass(ExitCode::class))->getConstants()
        );
    }
}
