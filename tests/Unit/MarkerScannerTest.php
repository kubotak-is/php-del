<?php
declare(strict_types=1);

use PHPDel\Validation\Marker;
use PHPDel\Validation\MarkerScanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MarkerScannerTest extends TestCase
{
    private MarkerScanner $scanner;

    protected function setUp(): void
    {
        $this->scanner = new MarkerScanner();
    }

    public function testScansPhpCommentsAndIgnoresStrings(): void
    {
        $text = <<<'PHP'
<?php
$example = 'php-del start string-value';
/** php-del start legacy */
$legacy = true;
/** php-del ignore start */
$keep = true;
/** php-del ignore end */
/** php-del end legacy */
// php-del line one-line
PHP;

        $markers = $this->scanner->scan('example.php', $text);

        self::assertSame(
            [
                Marker::START,
                Marker::IGNORE_START,
                Marker::IGNORE_END,
                Marker::END,
                Marker::LINE,
            ],
            array_map(static fn (Marker $marker): string => $marker->type, $markers)
        );
        self::assertSame('legacy', $markers[0]->flag);
        self::assertSame(3, $markers[0]->line);
        self::assertSame(5, $markers[0]->column);
    }

    #[DataProvider('formatProvider')]
    public function testScansSupportedCommentFormats(string $file, string $text): void
    {
        $markers = $this->scanner->scan($file, $text);

        self::assertCount(2, $markers);
        self::assertSame(Marker::START, $markers[0]->type);
        self::assertSame(Marker::END, $markers[1]->type);
    }

    public static function formatProvider(): iterable
    {
        yield 'Blade' => [
            'example.blade.php',
            "{{-- php-del start blade --}}\n{{-- php-del end blade --}}\n",
        ];
        yield 'CSS' => [
            'example.css',
            "/* php-del start css */\n/* php-del end css */\n",
        ];
        yield 'SCSS' => [
            'example.scss',
            "// php-del start scss\n// php-del end scss\n",
        ];
        yield 'Sass' => [
            'example.sass',
            "/* php-del start sass */\n/* php-del end sass */\n",
        ];
        yield 'Stylus' => [
            'example.stylus',
            "// php-del start stylus\n// php-del end stylus\n",
        ];
    }

    public function testReportsMalformedMarkers(): void
    {
        $text = <<<'PHP'
<?php
// php-del start
// php-del line feature/value
// php-del something feature
PHP;

        $markers = $this->scanner->scan('example.php', $text);

        self::assertSame(['PDEL005', 'PDEL006', 'PDEL011'], array_map(
            static fn (Marker $marker): ?string => $marker->errorId,
            $markers
        ));
    }

    public function testReportsIgnoreWithUnknownSide(): void
    {
        $markers = $this->scanner->scan('example.php', "<?php\n// php-del ignore middle\n");

        self::assertCount(1, $markers);
        self::assertSame(Marker::INVALID, $markers[0]->type);
        self::assertSame('PDEL011', $markers[0]->errorId);
    }

    public function testScansMultipleMarkersInOneComment(): void
    {
        $markers = $this->scanner->scan(
            'example.php',
            "<?php\n/* php-del start a */ \$x = 1; /* php-del end a */\n/*\n * php-del line b\n * php-del line c\n */\n"
        );

        self::assertSame(
            [[Marker::START, 'a', 2], [Marker::END, 'a', 2], [Marker::LINE, 'b', 4], [Marker::LINE, 'c', 5]],
            array_map(static fn (Marker $m): array => [$m->type, $m->flag, $m->line], $markers)
        );
    }

    public function testScansMultiLineDocBlockAndBladeComments(): void
    {
        $php = $this->scanner->scan('example.php', "<?php\n/**\n * php-del start legacy\n */\n/**\n * php-del end legacy\n */\n");
        $blade = $this->scanner->scan('view.blade.php', "{{--\n    php-del start legacy\n--}}\n{{-- php-del end legacy --}}\n");

        self::assertSame([Marker::START, Marker::END], array_map(static fn (Marker $m): string => $m->type, $php));
        self::assertSame(3, $php[0]->line);
        self::assertSame([Marker::START, Marker::END], array_map(static fn (Marker $m): string => $m->type, $blade));
        self::assertSame(2, $blade[0]->line);
    }

    public function testDocBlockTextAfterMarkerIsNotMergedIntoTheFlag(): void
    {
        $markers = $this->scanner->scan(
            'example.php',
            "<?php\n/**\n * php-del start legacy\n * 説明文\n */\n\$x = 1;\n/**\n * php-del end legacy\n * explanation\n */\n"
        );

        self::assertSame(
            [[Marker::START, 'legacy'], [Marker::END, 'legacy']],
            array_map(static fn (Marker $m): array => [$m->type, $m->flag], $markers)
        );
    }

    public function testFileWithoutMarkersReturnsNoMarkers(): void
    {
        self::assertSame([], $this->scanner->scan('example.php', "<?php\n// nothing to see\n"));
        self::assertSame([], $this->scanner->scan('example.css', "/* nothing */\n"));
    }

    public function testUnsupportedExtensionIsRejectedEvenWithoutMarkers(): void
    {
        $this->expectException(\PHPDel\Exception\UndefinedExtensionException::class);

        $this->scanner->scan('example.txt', 'plain text');
    }

    public function testInvalidUtf8WithMarkersIsRejected(): void
    {
        $this->expectException(\PHPDel\Exception\InvalidEncodingException::class);

        $this->scanner->scan('example.php', "<?php\n// \x82\xa0 php-del line a\n");
    }

    public function testPositionsOnManyLines(): void
    {
        $text = "<?php\n" . str_repeat("\$x = 1;\n", 500) . "    // php-del line last\n";

        $markers = $this->scanner->scan('example.php', $text);

        self::assertSame(502, $markers[0]->line);
        self::assertSame(8, $markers[0]->column);
    }

    public function testCalculatesUtf8ColumnAndCrLfLine(): void
    {
        $text = "<?php\r\n// 日本語 php-del file legacy\r\n";

        $markers = $this->scanner->scan('example.php', $text);

        self::assertCount(1, $markers);
        self::assertSame(2, $markers[0]->line);
        self::assertSame(8, $markers[0]->column);
    }
}
