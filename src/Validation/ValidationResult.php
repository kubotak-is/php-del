<?php
declare(strict_types=1);

namespace PHPDel\Validation;

use PHPDel\ExitCode;

readonly class ValidationResult
{
    /**
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        public array $diagnostics,
        public int $fileCount,
        public int $markerCount,
    ) {
    }

    public function exitCode(): int
    {
        foreach ($this->diagnostics as $diagnostic) {
            if ($diagnostic->runtimeError) {
                return ExitCode::VALIDATION_INCOMPLETE;
            }
        }

        return $this->diagnostics === [] ? ExitCode::SUCCESS : ExitCode::MARKER_ERRORS;
    }

    public function errorFileCount(): int
    {
        $files = [];

        foreach ($this->diagnostics as $diagnostic) {
            $files[$diagnostic->path] = true;
        }

        return count($files);
    }
}
