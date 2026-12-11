<?php
declare(strict_types=1);

namespace PHPDel\Comment\Pattern;

/**
 * Sass, SCSS, and Stylus accept both "//" line comments and "/* *\/" block
 * comments, which is exactly the comment syntax of raw PHP.
 */
class AltCssPattern extends RawPhpPattern
{
}
