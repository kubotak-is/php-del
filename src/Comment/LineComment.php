<?php
declare(strict_types=1);

namespace PHPDel\Comment;

use PHPDel\Comment\Pattern\CommentPattern;

class LineComment extends Comment
{
    public function __construct(string $target, CommentPattern $commentPattern, int $offset = 0)
    {
        parent::__construct($target, $commentPattern, $offset);

        $match = $this->match($this->commentPattern->matchPatternAtLine());

        if ($match === null) {
            return;
        }

        [$phrase, $position] = $match;
        $newline = $this->lastNewlineBefore($position);

        $this->found = true;
        $this->startPosition = $newline === false ? 0 : $newline;

        // Consume a "\r\n" line break as a unit unless the matched phrase
        // already swallowed the "\r" that ends its own line.
        if ($newline !== false && $newline > 0 && $this->target[$newline - 1] === "\r"
            && !str_ends_with($phrase, "\r")) {
            --$this->startPosition;
        }
        $this->endPosition = $position + strlen($phrase);

        // On the first line there is no preceding break to consume, so keep the
        // whole "\r\n" that ends the line instead of leaving a bare "\n".
        if ($newline === false && str_ends_with($phrase, "\r")
            && ($this->target[$this->endPosition] ?? '') === "\n") {
            --$this->endPosition;
        }
    }
}
