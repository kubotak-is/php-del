<?php
declare(strict_types=1);

namespace PHPDel\Validation;

use PHPDel\Exception\InvalidEncodingException;
use PHPDel\Exception\UndefinedExtensionException;

class MarkerScanner
{
    /**
     * @return list<Marker>
     */
    public function scan(string $filePath, string $text): array
    {
        // Resolve the extension first so unsupported files are always reported,
        // then skip the comment extraction (notably token_get_all) for the
        // common case of a file without any marker.
        $extractor = $this->extractor($filePath);

        if (stripos($text, 'php-del') === false) {
            return [];
        }

        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidEncodingException('file contains php-del markers but is not valid UTF-8');
        }

        $comments = $extractor($text);
        $lineStarts = $this->lineStarts($text);
        $markers = [];

        foreach ($comments as [$comment, $commentOffset]) {
            $matches = [];
            $result = preg_match_all('/php-del/iu', $comment, $matches, PREG_OFFSET_CAPTURE);

            if ($result === false || $result === 0) {
                continue;
            }

            foreach ($matches[0] as $match) {
                $offset = $commentOffset + $match[1];
                [$line, $column] = $this->position($text, $lineStarts, $offset);
                $tail = mb_substr($comment, $this->byteOffsetToCharacterOffset($comment, $match[1]));
                $markers[] = $this->parse($tail, $line, $column, $offset);
            }
        }

        usort($markers, static fn (Marker $a, Marker $b): int => $a->offset <=> $b->offset);

        return $markers;
    }

    /**
     * @return callable(string): list<array{string, int}>
     */
    private function extractor(string $filePath): callable
    {
        if (str_ends_with($filePath, '.blade.php')) {
            return fn (string $text): array => $this->regexComments('/{{--.*?--}}/su', $text);
        }

        return match (pathinfo($filePath, PATHINFO_EXTENSION)) {
            'php' => $this->phpComments(...),
            'css' => fn (string $text): array => $this->regexComments('/\/\*.*?\*\//su', $text),
            'sass', 'scss', 'stylus' => fn (string $text): array => $this->regexComments(
                '/\/\*.*?\*\/|\/\/[^\r\n]*/su',
                $text
            ),
            default => throw new UndefinedExtensionException(
                pathinfo($filePath, PATHINFO_EXTENSION) . ' is undefined extension.'
            ),
        };
    }

    /**
     * @return list<array{string, int}>
     */
    private function phpComments(string $text): array
    {
        $comments = [];
        $offset = 0;

        foreach (token_get_all($text) as $token) {
            $tokenText = is_array($token) ? $token[1] : $token;

            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $comments[] = [$tokenText, $offset];
            }

            $offset += strlen($tokenText);
        }

        return $comments;
    }

    /**
     * @return list<array{string, int}>
     */
    private function regexComments(string $pattern, string $text): array
    {
        $matches = [];
        $result = preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);

        if ($result === false) {
            throw new \RuntimeException('Unable to scan comments: ' . preg_last_error_msg());
        }

        return $result === 0 ? [] : $matches[0];
    }

    private function parse(string $tail, int $line, int $column, int $offset): Marker
    {
        $body = mb_substr($tail, mb_strlen('php-del'));
        $body = (string) preg_replace('/(?:\*\/|--}})\s*$/u', '', $body);
        $body = (string) preg_replace('/(^|\R)[ \t]*\*[ \t]?/u', '$1', $body);
        $tokens = preg_split('/[ \t　\r\n]+/u', trim($body));
        $tokens = $tokens === false ? [] : array_values(array_filter($tokens, static fn (string $v): bool => $v !== ''));
        $command = isset($tokens[0]) ? mb_strtolower($tokens[0]) : '';

        if ($command === 'ignore') {
            $side = isset($tokens[1]) ? mb_strtolower($tokens[1]) : '';

            if ($side === 'start') {
                return new Marker(Marker::IGNORE_START, null, $line, $column, $offset);
            }

            if ($side === 'end') {
                return new Marker(Marker::IGNORE_END, null, $line, $column, $offset);
            }

            return $this->invalid($line, $column, $offset, 'PDEL011', 'unknown php-del marker');
        }

        if (!in_array($command, [Marker::START, Marker::END, Marker::LINE, Marker::FILE], true)) {
            return $this->invalid($line, $column, $offset, 'PDEL011', 'unknown php-del marker');
        }

        $flag = $tokens[1] ?? '';

        if ($flag === '') {
            return $this->invalid($line, $column, $offset, 'PDEL005', 'marker requires a flag');
        }

        if (preg_match('/\A[a-z0-9_\-=]+\z/iu', $flag) !== 1) {
            return $this->invalid($line, $column, $offset, 'PDEL006', "invalid flag \"{$flag}\"");
        }

        return new Marker($command, $flag, $line, $column, $offset);
    }

    private function invalid(
        int $line,
        int $column,
        int $offset,
        string $errorId,
        string $errorMessage
    ): Marker {
        return new Marker(
            Marker::INVALID,
            null,
            $line,
            $column,
            $offset,
            $errorId,
            $errorMessage
        );
    }

    /**
     * Byte offsets at which each line starts (line 1 starts at 0).
     *
     * @return non-empty-list<int>
     */
    private function lineStarts(string $text): array
    {
        $starts = [0];
        $offset = 0;

        while (($newline = strpos($text, "\n", $offset)) !== false) {
            $offset = $newline + 1;
            $starts[] = $offset;
        }

        return $starts;
    }

    /**
     * @param non-empty-list<int> $lineStarts
     * @return array{int, int}
     */
    private function position(string $text, array $lineStarts, int $offset): array
    {
        // Binary search for the last line start that is <= $offset.
        $low = 0;
        $high = count($lineStarts) - 1;

        while ($low < $high) {
            $mid = intdiv($low + $high + 1, 2);

            if ($lineStarts[$mid] <= $offset) {
                $low = $mid;
            } else {
                $high = $mid - 1;
            }
        }

        $lineText = substr($text, $lineStarts[$low], $offset - $lineStarts[$low]);

        return [$low + 1, mb_strlen($lineText) + 1];
    }

    private function byteOffsetToCharacterOffset(string $text, int $byteOffset): int
    {
        return mb_strlen(substr($text, 0, $byteOffset));
    }
}
