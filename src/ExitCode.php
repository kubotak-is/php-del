<?php
declare(strict_types=1);

namespace PHPDel;

/**
 * Process exit codes returned by Application::main().
 *
 * Normal runs and --validate share the numeric values but give some of them a
 * mode-specific meaning, which is why these are constants rather than an enum
 * (a backed enum cannot have two cases with the same value).
 */
final class ExitCode
{
    /** The run, listing, or validation completed successfully. */
    public const SUCCESS = 0;

    /** Normal run: --flag was given without a value or names an unknown flag. No file was modified. */
    public const UNKNOWN_FLAG = 1;

    /** --validate: one or more marker errors were found. */
    public const MARKER_ERRORS = 1;

    /** Configuration error, or invalid option combination. No file was modified. */
    public const CONFIG_ERROR = 2;

    /** --validate: validation could not complete (unreadable or unsupported files). */
    public const VALIDATION_INCOMPLETE = 2;

    /**
     * Normal run: processing finished, but one or more target files could not
     * be rewritten or deleted. Other files may have been changed.
     */
    public const FILE_FAILURES = 3;

    private function __construct()
    {
    }
}
