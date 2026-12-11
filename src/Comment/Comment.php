<?php
declare(strict_types=1);

namespace PHPDel\Comment;

use PHPDel\Comment\Pattern\CommentPattern;

/**
 * A located marker comment inside a text.
 *
 * All positions are byte offsets into the target text. Line boundaries are
 * detected with "\n", which is a single byte in UTF-8, so byte arithmetic is
 * safe for multibyte content and independent of the platform's PHP_EOL.
 */
abstract class Comment
{
    protected bool $found = false;
    protected int $startPosition = 0;
    protected int $endPosition = 0;

    public function __construct(
        protected readonly string $target,
        protected readonly CommentPattern $commentPattern,
        protected readonly int $offset = 0,
    ) {
    }

    public function notfound(): bool
    {
        return ! $this->found;
    }

    public function startPosition(): int
    {
        return $this->startPosition;
    }

    public function endPosition(): int
    {
        return $this->endPosition;
    }

    public function targetCode(): string
    {
        return substr($this->target, $this->startPosition, $this->endPosition - $this->startPosition);
    }

    /**
     * Find the first match of a pattern at or after the configured offset.
     *
     * @return array{string, int}|null The matched phrase and its byte offset.
     */
    protected function match(string $pattern): ?array
    {
        $matches = [];
        $result = preg_match($pattern, $this->target, $matches, PREG_OFFSET_CAPTURE, $this->offset);

        if ($result === false) {
            throw new \RuntimeException('Unable to match php-del markers: ' . preg_last_error_msg());
        }

        if ($result === 0) {
            return null;
        }

        return [$matches[0][0], $matches[0][1]];
    }

    /**
     * Byte offset of the last "\n" before $position, or false if none.
     */
    protected function lastNewlineBefore(int $position): int|false
    {
        if ($position === 0) {
            return false;
        }

        return strrpos($this->target, "\n", $position - strlen($this->target) - 1);
    }
}
