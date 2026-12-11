<?php
declare(strict_types=1);

namespace PHPDel\Comment;

class IgnoreComment extends SandWitchComment
{
    protected function matchStartPattern(): string
    {
        return $this->commentPattern->startMatchPatternAtIgnore();
    }

    protected function matchEndPattern(): string
    {
        return $this->commentPattern->endMatchPatternAtIgnore();
    }

    /**
     * The code enclosed by the ignore markers, without the markers.
     *
     * It begins right after the start comment and ends at the last line break
     * before the end comment (or at the end comment itself when both are on the
     * same line). A "\r" preceding that line break is excluded as well.
     */
    public function ignoreCode(): string
    {
        $from = $this->startPhrasePosition + strlen($this->startPhrase);
        $to = $this->endPhrasePosition;
        $newline = $this->lastNewlineBefore($this->endPhrasePosition);

        if ($newline !== false && $newline >= $from) {
            $to = $newline;

            if ($to > $from && $this->target[$to - 1] === "\r") {
                --$to;
            }
        }

        return substr($this->target, $from, $to - $from);
    }
}
