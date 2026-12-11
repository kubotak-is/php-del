<?php
declare(strict_types=1);

namespace PHPDel;

readonly class Deleter
{
    public function __construct(private string $text) {}

    public function isDelete(string $deleteFlag): bool
    {
        $flag = preg_quote($deleteFlag, '/');
        $result = preg_match(
            "/php-del( |　|\t)+file( |　|\t)+{$flag}(?=\s|\*\/|--}}|$)/iu",
            $this->text
        );

        if ($result === false) {
            throw new \RuntimeException('Unable to match php-del markers: ' . preg_last_error_msg());
        }

        return $result === 1;
    }

    public function delete(string $file, string $deleteFlag, bool $dryRun = false): bool
    {
        if (!$this->isDelete($deleteFlag)) {
            return false;
        }

        if ($dryRun || unlink($file)) {
            return true;
        }

        throw new \RuntimeException("Unable to delete file: {$file}");
    }
}
