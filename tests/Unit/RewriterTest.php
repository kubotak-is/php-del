<?php
declare(strict_types=1);

use PHPDel\Comment\CommentPatternProvider;
use PHPDel\Exception\SandWitchCommentException;
use PHPDel\Rewriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RewriterTest extends TestCase
{
    private const ACTUAL = __DIR__ . '/../actual/';
    private const EXPECT = __DIR__ . '/../expect/';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function fixtureProvider(): iterable
    {
        yield 'PHP' => ['flag_a/FlagA.php', 'flag_a'];
        yield 'Blade' => ['flag_a/flag-a.blade.php', 'flag_a'];
        yield 'CSS' => ['flag_a/flag-a.css', 'flag_a'];
        yield 'SCSS' => ['flag_a/flag-a.scss', 'flag_a'];
        yield 'PHP flag_b' => ['flag_b/FlagB.php', 'flag_b'];
    }

    #[DataProvider('fixtureProvider')]
    public function testRewriteMatchesExpectedFixture(string $fixture, string $flag): void
    {
        self::assertSame($this->expected($fixture), $this->rewrite($fixture, $this->actual($fixture), $flag));
    }

    #[DataProvider('fixtureProvider')]
    public function testRewriteWithCrLfMatchesExpectedFixtureWithCrLf(string $fixture, string $flag): void
    {
        $crlf = static fn (string $text): string => str_replace("\n", "\r\n", $text);

        self::assertSame(
            $crlf($this->expected($fixture)),
            $this->rewrite($fixture, $crlf($this->actual($fixture)), $flag)
        );
    }

    #[DataProvider('fixtureProvider')]
    public function testRewriteIsIdempotent(string $fixture, string $flag): void
    {
        $once = $this->rewrite($fixture, $this->actual($fixture), $flag);
        $rewriter = new Rewriter($once);

        self::assertSame($once, $rewriter->exec((new CommentPatternProvider($fixture))->get($flag)));
        self::assertSame(0, $rewriter->count());
    }

    #[DataProvider('fixtureProvider')]
    public function testFileWithoutSelectedFlagIsLeftByteForByte(string $fixture): void
    {
        $text = $this->actual($fixture);
        $rewriter = new Rewriter($text);

        self::assertSame($text, $rewriter->exec((new CommentPatternProvider($fixture))->get('no_such_flag')));
        self::assertSame(0, $rewriter->count());
    }

    public function testRewriteKeepsIgnoredCode(): void
    {
        $result = $this->rewrite('FlagA.php', $this->actual('flag_a/FlagA.php'), 'flag_a');

        self::assertStringContainsString('$d = 2;', $result);
        self::assertStringContainsString('$c = 3;', $result);
        self::assertStringNotContainsString('php-del', $result);
    }

    /**
     * @return iterable<string, array{string, string, string, string, int}>
     */
    public static function edgeCaseProvider(): iterable
    {
        yield 'CRLF block' => [
            'x.php', 'a',
            "<?php\r\n// php-del start a\r\necho 1;\r\n// php-del end a\r\necho 2;\r\n",
            "<?php\r\necho 2;\r\n",
            1,
        ];
        yield 'CRLF line' => [
            'x.php', 'a',
            "<?php\r\nfoo(); // php-del line a\r\nbar();\r\n",
            "<?php\r\nbar();\r\n",
            1,
        ];
        yield 'CRLF ignore' => [
            'x.php', 'a',
            "<?php\r\n// php-del start a\r\n\$x = 1;\r\n// php-del ignore start\r\n\$y = 2;\r\n// php-del ignore end\r\n// php-del end a\r\necho 2;\r\n",
            "<?php\r\n\$y = 2;\r\necho 2;\r\n",
            1,
        ];
        yield 'multibyte text before a block' => [
            'x.php', 'a',
            "<?php\n// 日本語日本語\n\$s = 'あいうえお';\n// php-del start a\necho 1;\n// php-del end a\necho 2;\n",
            "<?php\n// 日本語日本語\n\$s = 'あいうえお';\necho 2;\n",
            1,
        ];
        yield 'multibyte ignored code' => [
            'x.php', 'a',
            "<?php\n// 日本語\n// php-del start a\n\$x = '削除';\n// php-del ignore start\n\$y = '残す';\n// php-del ignore end\n// php-del end a\necho 2;\n",
            "<?php\n// 日本語\n\$y = '残す';\necho 2;\n",
            1,
        ];
        yield 'identical blocks are counted separately' => [
            'x.php', 'a',
            "<?php\n// php-del start a\necho 1;\n// php-del end a\nx();\n// php-del start a\necho 1;\n// php-del end a\n",
            "<?php\nx();\n",
            2,
        ];
        yield 'identical lines are counted separately' => [
            'x.php', 'a',
            "<?php\nfoo(); // php-del line a\nbar();\nfoo(); // php-del line a\n",
            "<?php\nbar();\n",
            2,
        ];
        yield 'two blocks on one line' => [
            'x.php', 'a',
            "<?php\nf(/* php-del start a */1/* php-del end a */, 2/* php-del start a */, 3/* php-del end a */);\n",
            "<?php\nf(, 2);\n",
            2,
        ];
        yield 'line marker on the first line leaves the line break' => [
            'x.php', 'a',
            "foo(); // php-del line a\nbar();\n",
            "\nbar();\n",
            1,
        ];
        yield 'CRLF line marker on the first line keeps the CRLF break' => [
            'x.php', 'a',
            "foo(); // php-del line a\r\nbar();\r\n",
            "\r\nbar();\r\n",
            1,
        ];
        yield 'CRLF CSS line marker on the first line keeps the CRLF break' => [
            'x.css', 'a',
            "/* php-del line a */\r\n.a {}\r\n",
            "\r\n.a {}\r\n",
            1,
        ];
        yield 'CRLF SCSS line marker on the first line keeps the CRLF break' => [
            'x.scss', 'a',
            "\$c: red; // php-del line a\r\n.a {}\r\n",
            "\r\n.a {}\r\n",
            1,
        ];
        yield 'consecutive line markers' => [
            'x.php', 'a',
            "<?php\na(); // php-del line a\nb(); // php-del line a\nc();\n",
            "<?php\nc();\n",
            2,
        ];
        yield 'CRLF consecutive line markers' => [
            'x.php', 'a',
            "<?php\r\na(); // php-del line a\r\nb(); // php-del line a\r\nc();\r\n",
            "<?php\r\nc();\r\n",
            2,
        ];
        yield 'adjacent blocks' => [
            'x.php', 'a',
            "<?php\n// php-del start a\necho 1;\n// php-del end a\n// php-del start a\necho 2;\n// php-del end a\necho 3;\n",
            "<?php\necho 3;\n",
            2,
        ];
        yield 'CRLF block at end of file without trailing newline' => [
            'x.php', 'a',
            "<?php\r\necho 0;\r\n// php-del start a\r\necho 1;\r\n// php-del end a",
            "<?php\r\necho 0;",
            1,
        ];
        yield 'block at end of file without trailing newline' => [
            'x.php', 'a',
            "<?php\necho 0;\n// php-del start a\necho 1;\n// php-del end a",
            "<?php\necho 0;",
            1,
        ];
        yield 'other flags are kept' => [
            'x.php', 'a',
            "<?php\n// php-del start a\necho 1;\n// php-del end a\n// php-del start b\necho 2;\n// php-del end b\nfoo(); // php-del line b\n",
            "<?php\n// php-del start b\necho 2;\n// php-del end b\nfoo(); // php-del line b\n",
            1,
        ];
        yield 'outer flag removes nested flag block' => [
            'x.php', 'a',
            "<?php\n// php-del start a\n// php-del start b\necho 1;\n// php-del end b\n// php-del end a\necho 2;\n",
            "<?php\necho 2;\n",
            1,
        ];
        yield 'inner flag keeps outer markers' => [
            'x.php', 'b',
            "<?php\n// php-del start a\n// php-del start b\necho 1;\n// php-del end b\n// php-del end a\necho 2;\n",
            "<?php\n// php-del start a\n// php-del end a\necho 2;\n",
            1,
        ];
        yield 'flag with = is matched completely' => [
            'x.php', 'x=1',
            "<?php\n// php-del start x=1\necho 1;\n// php-del end x=1\n// php-del start x=12\necho 2;\n// php-del end x=12\n",
            "<?php\n// php-del start x=12\necho 2;\n// php-del end x=12\n",
            1,
        ];
        yield 'line flag prefix does not match' => [
            'x.php', 'a',
            "<?php\nfoo(); // php-del line ab\n",
            "<?php\nfoo(); // php-del line ab\n",
            0,
        ];
        yield 'ignore markers outside a block are left alone' => [
            'x.php', 'a',
            "<?php\n// php-del ignore start\necho 1;\n// php-del ignore end\n",
            "<?php\n// php-del ignore start\necho 1;\n// php-del ignore end\n",
            0,
        ];
        yield 'start after code keeps the code' => [
            'x.php', 'a',
            "<?php\nfoo(); // php-del start a\necho 1;\n// php-del end a\nbar();\n",
            "<?php\nfoo(); \nbar();\n",
            1,
        ];
        yield 'Blade line' => [
            'v.blade.php', 'a',
            "<p>1</p>\n<p>2</p> {{-- php-del line a --}}\n<p>3</p>\n",
            "<p>1</p>\n<p>3</p>\n",
            1,
        ];
        yield 'CSS line' => [
            'x.css', 'a',
            ".a {}\n.b { color: red; } /* php-del line a */\n.c {}\n",
            ".a {}\n.c {}\n",
            1,
        ];
        yield 'Sass block' => [
            'x.sass', 'a',
            ".z\n  color: green\n// php-del start a\n.a\n  color: red\n// php-del end a\n.b\n  color: blue\n",
            ".z\n  color: green\n.b\n  color: blue\n",
            1,
        ];
        yield 'Stylus block' => [
            'x.stylus', 'a',
            ".z\n  color green\n/* php-del start a */\n.a\n  color red\n/* php-del end a */\n",
            ".z\n  color green\n",
            1,
        ];
        yield 'Sass line' => [
            'x.sass', 'a',
            ".z\n  color: green\n.a // php-del line a\n  color: red\n",
            ".z\n  color: green\n  color: red\n",
            1,
        ];
        yield 'Sass ignore' => [
            'x.sass', 'a',
            ".z\n  color: green\n// php-del start a\n.a\n  color: red\n// php-del ignore start\n.keep\n  color: blue\n// php-del ignore end\n// php-del end a\n",
            ".z\n  color: green\n.keep\n  color: blue\n",
            1,
        ];
        yield 'Stylus line' => [
            'x.stylus', 'a',
            ".z\n  color green\n  color red /* php-del line a */\n",
            ".z\n  color green\n",
            1,
        ];
        yield 'Stylus ignore' => [
            'x.stylus', 'a',
            ".z\n  color green\n/* php-del start a */\n.a\n  color red\n/* php-del ignore start */\n.keep\n  color blue\n/* php-del ignore end */\n/* php-del end a */\n",
            ".z\n  color green\n.keep\n  color blue\n",
            1,
        ];
    }

    #[DataProvider('edgeCaseProvider')]
    public function testEdgeCases(string $file, string $flag, string $text, string $expected, int $count): void
    {
        $rewriter = new Rewriter($text);

        self::assertSame($expected, $rewriter->exec((new CommentPatternProvider($file))->get($flag)));
        self::assertSame($count, $rewriter->count());
    }

    public function testCountIsResetOnEveryExec(): void
    {
        $rewriter = new Rewriter("<?php\nfoo(); // php-del line a\n");
        $pattern = (new CommentPatternProvider('x.php'))->get('a');

        $rewriter->exec($pattern);
        $rewriter->exec($pattern);

        self::assertSame(1, $rewriter->count());
    }

    public function testFlagMustMatchCompletely(): void
    {
        $text = <<<'PHP'
<?php
/** php-del start release_candidate */
$candidate = true;
/** php-del end release_candidate */
PHP;
        $rewriter = new Rewriter($text);
        $pattern = (new CommentPatternProvider('file.php'))->get('release');

        self::assertSame($text, $rewriter->exec($pattern));
        self::assertSame(0, $rewriter->count());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function errorFixtureProvider(): iterable
    {
        yield 'PHP' => ['error_flag/ErrorFlag.php'];
        yield 'Blade' => ['error_flag/error-flag.blade.php'];
        yield 'CSS' => ['error_flag/error-flag.css'];
        yield 'SCSS' => ['error_flag/error-flag.scss'];
    }

    #[DataProvider('errorFixtureProvider')]
    public function testRewriteException(string $fixture): void
    {
        $this->expectException(SandWitchCommentException::class);

        $this->rewrite($fixture, $this->actual($fixture), 'error-flag');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedPairProvider(): iterable
    {
        yield 'start without end' => [
            "<?php\n// php-del start a\necho 1;\n",
            'There is a start comment, but no end.',
        ];
        yield 'end without start' => [
            "<?php\necho 1;\n// php-del end a\n",
            'There is an end comment, but no start.',
        ];
        yield 'end before start' => [
            "<?php\n// php-del end a\nx();\n// php-del start a\ny();\n",
            'There is an end comment before its start comment.',
        ];
        yield 'ignore start without end' => [
            "<?php\n// php-del start a\n// php-del ignore start\necho 1;\n// php-del end a\n",
            'There is a start comment, but no end.',
        ];
    }

    #[DataProvider('malformedPairProvider')]
    public function testMalformedPairsReportTheProblem(string $text, string $message): void
    {
        $this->expectException(SandWitchCommentException::class);
        $this->expectExceptionMessage($message);

        (new Rewriter($text))->exec((new CommentPatternProvider('x.php'))->get('a'));
    }

    public function testInvalidUtf8IsReportedInsteadOfIgnored(): void
    {
        $this->expectException(RuntimeException::class);

        (new Rewriter("<?php\n// \x82\xa0\n// php-del line a\n"))
            ->exec((new CommentPatternProvider('x.php'))->get('a'));
    }

    public function testRewriteOfLargeInputCompletesQuickly(): void
    {
        $text = "<?php\n";
        for ($i = 0; $i < 1000; $i++) {
            $text .= str_repeat("// 日本語のコメント {$i}\n\$x{$i} = {$i};\n", 20);
            $text .= "// php-del start a\necho {$i};\n// php-del ignore start\nkeep{$i}();\n// php-del ignore end\n// php-del end a\n";
            $text .= "call{$i}(); // php-del line a\n";
        }

        $started = hrtime(true);
        $rewriter = new Rewriter($text);
        $result = $rewriter->exec((new CommentPatternProvider('x.php'))->get('a'));
        $elapsed = (hrtime(true) - $started) / 1e9;

        self::assertSame(2000, $rewriter->count());
        self::assertStringNotContainsString('php-del', $result);
        self::assertStringContainsString('keep999();', $result);
        // ~1MB input. The previous quadratic implementation needed tens of
        // seconds here; the bound is deliberately loose to avoid flakiness.
        self::assertLessThan(5.0, $elapsed);
    }

    private function rewrite(string $file, string $text, string $flag): string
    {
        return (new Rewriter($text))->exec((new CommentPatternProvider($file))->get($flag));
    }

    private function actual(string $fixture): string
    {
        return $this->read(self::ACTUAL . $fixture);
    }

    private function expected(string $fixture): string
    {
        return $this->read(self::EXPECT . $fixture);
    }

    private function read(string $path): string
    {
        $text = file_get_contents($path);
        self::assertIsString($text, "Unable to read fixture: {$path}");

        return $text;
    }
}
