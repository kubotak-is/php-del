<?php
declare(strict_types=1);

namespace PHPDel\Comment;

use PHPDel\Comment\Pattern\CommentPattern;
use PHPDel\Exception\SandWitchCommentException;

abstract class SandWitchComment extends Comment
{
    protected string $startPhrase = '';
    protected string $endPhrase = '';
    /** Byte offset where the start comment itself begins. */
    protected int $startPhrasePosition = 0;
    /** Byte offset where the end comment itself begins. */
    protected int $endPhrasePosition = 0;

    public function __construct(string $target, CommentPattern $commentPattern, int $offset = 0)
    {
        parent::__construct($target, $commentPattern, $offset);

        $start = $this->match($this->matchStartPattern());
        $end = $this->match($this->matchEndPattern());

        if ($start === null) {
            if ($end !== null) {
                throw new SandWitchCommentException("There is an end comment, but no start.");
            }

            return;
        }

        if ($end === null) {
            throw new SandWitchCommentException("There is a start comment, but no end.");
        }

        [$this->startPhrase, $this->startPhrasePosition] = $start;
        [$this->endPhrase, $this->endPhrasePosition] = $end;

        if ($this->endPhrasePosition < $this->startPhrasePosition) {
            throw new SandWitchCommentException("There is an end comment before its start comment.");
        }

        $this->found = true;
        $this->startPosition = $this->calculateStartPosition();
        $this->endPosition = $this->endPhrasePosition + strlen($this->endPhrase);
    }

    /**
     * When only whitespace precedes the start comment on its line, the
     * deletion begins at the preceding line break so that the whole line
     * disappears. A "\r\n" line break is consumed as a unit.
     */
    private function calculateStartPosition(): int
    {
        $newline = $this->lastNewlineBefore($this->startPhrasePosition);
        $lineStart = $newline === false ? 0 : $newline;
        $leading = substr($this->target, $lineStart, $this->startPhrasePosition - $lineStart);

        if (trim($leading, " \t\n\r") !== '') {
            return $this->startPhrasePosition;
        }

        if ($newline !== false && $newline > 0 && $this->target[$newline - 1] === "\r") {
            return $newline - 1;
        }

        return $lineStart;
    }

    abstract protected function matchStartPattern(): string;
    abstract protected function matchEndPattern(): string;
}
