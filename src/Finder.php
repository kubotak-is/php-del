<?php
declare(strict_types=1);

namespace PHPDel;

use PHPDel\File\TargetFileList;
use PHPDel\Flag\{Flag,FlagList,FlagManager};

class Finder
{
    private const FLAG_PATTERN = "/php-del( |　|\t)+(start|line|file)( |　|\t)+(?<flag>[a-z0-9_\-=]+)/iu";

    private TargetFileList $targetFileList;
    private FlagList $flagList;
    /** @var array<string, list<string>> */
    private array $targetFilesByFlag = [];
    /** @var array<string, string> file path => reason */
    private array $skippedFiles = [];

    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @param (callable(string): void)|null $onPath
     */
    public function findFlag(?callable $onPath = null): void
    {
        $flagManager = new FlagManager();
        $targetFiles = [];
        $this->targetFilesByFlag = [];
        $this->skippedFiles = [];

        $onUnreadable = function (string $path, string $reason): void {
            $this->skippedFiles[$path] = $reason;
        };

        foreach ((new FileFinder($this->config))->findFiles($onPath, $onUnreadable) as $file) {
            error_clear_last();
            // The failure is recorded as a skipped file, so the PHP warning is redundant.
            $text = @file_get_contents($file);

            if ($text === false) {
                $this->skippedFiles[$file] = FilesystemError::describe('unable to read file');
                continue;
            }

            $matches = [];
            $result = preg_match_all(self::FLAG_PATTERN, $text, $matches);

            if ($result === false) {
                // Typically a file that is not valid UTF-8. Report it when it
                // looks like it carries markers instead of silently treating it
                // as a file without markers.
                if (stripos($text, 'php-del') !== false) {
                    $this->skippedFiles[$file] = preg_last_error_msg();
                }
                continue;
            }

            if ($result === 0) {
                continue;
            }

            $targetFiles[] = $file;
            $fileFlags = [];

            foreach ($matches['flag'] as $flag) {
                $flagManager->add(new Flag($flag));
                $fileFlags[$flag] = true;
            }

            foreach (array_keys($fileFlags) as $flag) {
                $this->targetFilesByFlag[$flag][] = $file;
            }
        }
        $this->flagList = $flagManager->getFlagList();
        $this->targetFileList = new TargetFileList($targetFiles);
    }

    public function getTargetFileList(?string $flag = null): TargetFileList
    {
        if ($flag !== null) {
            return new TargetFileList($this->targetFilesByFlag[$flag] ?? []);
        }

        return $this->targetFileList;
    }

    public function getFlagList(): FlagList
    {
        return $this->flagList;
    }

    /**
     * Files and directories that could not be scanned for markers, with the reason.
     *
     * @return array<string, string>
     */
    public function getSkippedFiles(): array
    {
        return $this->skippedFiles;
    }
}
