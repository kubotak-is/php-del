<?php
declare(strict_types=1);

namespace PHPDel;

/**
 * Builds a failure description from the last (suppressed) PHP error.
 *
 * Call error_clear_last() before the failing operation so that an unrelated
 * earlier error is not reported as the reason.
 */
final class FilesystemError
{
    /**
     * For example "unable to read file (Permission denied)".
     */
    public static function describe(string $action): string
    {
        $message = error_get_last()['message'] ?? '';
        $position = strrpos($message, ': ');
        $reason = $position === false ? '' : trim(substr($message, $position + 2));

        return $reason === '' ? $action : "{$action} ({$reason})";
    }
}
