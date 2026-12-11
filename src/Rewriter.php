<?php
declare(strict_types=1);

namespace PHPDel;

use PHPDel\Comment\{Pattern\CommentPattern, DeleteComment, IgnoreComment, LineComment};

class Rewriter
{
    private int $count = 0;

    public function __construct(private readonly string $text)
    {
    }

    /**
     * Number of block and line deletions performed by the last exec() call.
     */
    public function count(): int
    {
        return $this->count;
    }

    public function exec(CommentPattern $commentPattern): string
    {
        $this->count = 0;
        $text = $this->text;

        // Multi-line (block) delete. Every deletion is applied at its exact
        // position, and the next search resumes where the deletion started:
        // the text before it has already been searched and is unchanged.
        $offset = 0;
        while (true) {
            $deleteComment = new DeleteComment($text, $commentPattern, $offset);
            if ($deleteComment->notfound()) {
                break;
            }
            $start = $deleteComment->startPosition();
            $replacement = $this->ignore($deleteComment->targetCode(), $commentPattern);
            $text = substr_replace($text, $replacement, $start, $deleteComment->endPosition() - $start);
            $offset = $start;
            ++$this->count;
        }

        // Single line delete.
        $offset = 0;
        while (true) {
            $lineComment = new LineComment($text, $commentPattern, $offset);
            if ($lineComment->notfound()) {
                break;
            }
            $start = $lineComment->startPosition();
            $text = substr_replace($text, '', $start, $lineComment->endPosition() - $start);
            $offset = $start;
            ++$this->count;
        }

        return $text;
    }

    /**
     * Collect the code enclosed by ignore markers inside a deleted block.
     */
    private function ignore(string $text, CommentPattern $commentPattern): string
    {
        $ignore = '';
        $offset = 0;
        while (true) {
            $ignoreComment = new IgnoreComment($text, $commentPattern, $offset);
            if ($ignoreComment->notfound()) {
                break;
            }
            $ignore .= $ignoreComment->ignoreCode();

            $start = $ignoreComment->startPosition();
            $text = substr_replace($text, '', $start, $ignoreComment->endPosition() - $start);
            $offset = $start;
        }
        return $ignore;
    }
}
