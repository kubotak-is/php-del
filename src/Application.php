<?php
declare(strict_types=1);

namespace PHPDel;

use League\CLImate\CLImate;
use League\CLImate\TerminalObject\Dynamic\Radio;
use PHPDel\Comment\CommentPatternProvider;
use PHPDel\Factory\ConfigFactory;
use PHPDel\Flag\FlagList;
use PHPDel\Validation\ValidationRunner;

class Application
{
    /**
     * The run completed, but one or more target files could not be rewritten
     * or deleted. Unlike exit codes 1 and 2, other files may have changed.
     */
    public const EXIT_FILE_FAILURES = 3;

    /**
     * @param list<string>|null $argv Command-line arguments including the
     *                                script name; defaults to $_SERVER['argv'].
     */
    public function __construct(private readonly CLImate $cli, private readonly ?array $argv = null)
    {
        $this->initCli();
    }

    private function initCli(): void
    {
        $this->cli->arguments->add([
            'flag' => [
                'longPrefix'  => 'flag',
                'description' => 'Specify the flag to delete without the interactive prompt',
            ],
            'list-flags' => [
                'longPrefix'  => 'list-flags',
                'description' => 'List detected flags and exit without deleting',
                'noValue'     => true,
            ],
            'dry-run' => [
                'longPrefix'  => 'dry-run',
                'description' => 'Make it work without executing delete',
                'noValue'     => true,
            ],
            'validate' => [
                'longPrefix'  => 'validate',
                'description' => 'Validate all php-del markers without modifying files',
                'noValue'     => true,
            ],
            'help' => [
                'longPrefix'  => 'help',
                'description' => 'Prints a usage statement',
                'noValue'     => true,
            ],
        ]);
        $this->cli->arguments->parse($this->argv);
    }

    private function help(): bool
    {
        return (bool) $this->cli->arguments->get('help');
    }

    private function isDryRun(): bool
    {
        return (bool) $this->cli->arguments->get('dry-run');
    }

    private function isListFlags(): bool
    {
        return (bool) $this->cli->arguments->get('list-flags');
    }

    private function isValidate(): bool
    {
        return (bool) $this->cli->arguments->get('validate');
    }

    private function selectedFlag(): ?string
    {
        $flag = $this->cli->arguments->get('flag');

        if (!is_string($flag) || $flag === '') {
            return null;
        }

        return $flag;
    }

    private function hasSelectedFlagArgument(): bool
    {
        return $this->cli->arguments->defined('flag', $this->argv);
    }

    public function main(): int
    {
        if ($this->help()) {
            $this->cli->usage();
            return 0;
        }

        if ($this->isValidate()) {
            return $this->validate();
        }

        try {
            $config = ConfigFactory::make();
        } catch (\Throwable $throwable) {
            $this->cli->error('[ERROR] ' . $throwable->getMessage());
            return 2;
        }

        $spinner = null;

        if ($this->shouldShowDynamicOutput()) {
            $spinner = $this->cli->spinner('Finding flags');
        }

        $finder = new Finder($config);
        $finder->findFlag(function (string $_path) use ($spinner): void {
            $spinner?->advance();
        });

        if ($spinner !== null) {
            $this->cli->out('');
        }

        foreach ($finder->getSkippedFiles() as $file => $reason) {
            $this->cli->error("[WARNING] Skipped {$file}: {$reason}");
        }

        $flagList = $finder->getFlagList();

        if ($this->isListFlags()) {
            if ($flagList->empty()) {
                $this->cli->backgroundYellow()->out("Nothing flag.");
                return 0;
            }

            foreach ($flagList as $flag) {
                $this->cli->out((string) $flag);
            }
            return 0;
        }

        if (!$this->hasSelectedFlagArgument() && $flagList->empty()) {
            $this->cli->backgroundYellow()->out("Nothing flag.");
            return 0;
        }

        $deleteFlag = $this->resolveFlag($flagList);

        if ($deleteFlag === null) {
            return 1;
        }

        $failures = 0;

        foreach ($finder->getTargetFileList($deleteFlag) as $file) {
            try {
                $text = $this->readFile($file);
                $deleter = new Deleter($text);

                if ($deleter->delete($file, $deleteFlag, $this->isDryRun())) {
                    $this->cli->backgroundGreen($file . "(delete)");
                    continue;
                }

                $rewriter = new Rewriter($text);
                $commentPattern = (new CommentPatternProvider($file))->get($deleteFlag);
                $text = $rewriter->exec($commentPattern);

                if ($rewriter->count() === 0) {
                    continue;
                }

                if (!$this->isDryRun()) {
                    $this->writeFile($file, $text);
                }
                $this->cli->backgroundGreen($file . "({$rewriter->count()})");
            } catch (\RuntimeException $exception) {
                // Expected per-file problems: malformed markers, unsupported
                // extensions, encoding and filesystem errors.
                ++$failures;
                $this->cli->backgroundRed($file);
                $this->cli->error("[ERROR] " . $exception->getMessage());
            } catch (\Throwable $throwable) {
                // Anything else is a bug; name the class so it is not mistaken
                // for a problem with the input file.
                ++$failures;
                $this->cli->backgroundRed($file);
                $this->cli->error(
                    "[ERROR] Unexpected " . $throwable::class . ": " . $throwable->getMessage()
                );
            }
        }

        if ($failures > 0) {
            $noun = $failures === 1 ? 'file' : 'files';
            $this->cli->error("[ERROR] php-del finished with errors in {$failures} {$noun}");
            $this->cli->out("End php-del");

            return self::EXIT_FILE_FAILURES;
        }

        $this->cli->out("End php-del");

        return 0;
    }

    private function shouldShowDynamicOutput(): bool
    {
        return function_exists('stream_isatty')
            && defined('STDOUT')
            && stream_isatty(\STDOUT);
    }

    private function validate(): int
    {
        if ($this->hasSelectedFlagArgument() || $this->isListFlags() || $this->isDryRun()) {
            $this->cli->error(
                '[ERROR] The --validate option cannot be combined with --flag, --list-flags, or --dry-run.'
            );
            return 2;
        }

        $spinner = null;

        if ($this->shouldShowDynamicOutput()) {
            $spinner = $this->cli->spinner('Validating markers');
        }

        try {
            $result = (new ValidationRunner(ConfigFactory::make()))->run(
                function (string $_path) use ($spinner): void {
                    $spinner?->advance();
                }
            );
        } catch (\Throwable $throwable) {
            if ($spinner !== null) {
                $this->cli->out('');
            }

            $this->cli->error('[ERROR] ' . $throwable->getMessage());
            return 2;
        }

        if ($spinner !== null) {
            $this->cli->out('');
        }

        foreach ($result->diagnostics as $diagnostic) {
            $this->cli->error((string) $diagnostic);
        }

        if ($result->diagnostics === []) {
            $this->cli->out(
                "php-del validation passed: {$result->fileCount} files, {$result->markerCount} markers"
            );
            return 0;
        }

        $errorCount = count($result->diagnostics);
        $errorFileCount = $result->errorFileCount();
        $this->cli->out(
            "php-del validation failed: {$errorCount} errors in {$errorFileCount} files"
        );

        return $result->exitCode();
    }

    private function resolveFlag(FlagList $flagList): ?string
    {
        $selected = $this->selectedFlag();

        if ($this->hasSelectedFlagArgument()) {
            if ($selected === null) {
                $this->cli->error("[ERROR] The --flag option requires a value.");
                return null;
            }

            if (!$flagList->has($selected)) {
                $this->cli->error("[ERROR] The specified flag does not exist: {$selected}");
                return null;
            }

            return $selected;
        }

        $input = $this->cli->radio('Please choice me one of the following flag:', (array) $flagList);

        if (!$input instanceof Radio) {
            throw new \RuntimeException('Unable to create flag selection prompt.');
        }

        return $input->prompt();
    }

    /**
     * Replace the file atomically when that keeps the file's identity: write a
     * sibling temporary file, then rename it over the original, so an
     * interrupted run leaves either the old or the new content.
     *
     * A rename creates a new inode, so it is only used when the temporary file
     * lands in the same directory, has the same owner and group, and the
     * original has no other hard links. Otherwise the file is overwritten in
     * place, exactly as before atomic writes were introduced.
     */
    private function writeFile(string $file, string $text): void
    {
        // Write through symbolic links, as file_put_contents() would.
        $real = realpath($file);
        $file = $real === false ? $file : $real;
        $directory = dirname($file);

        // tempnam() silently falls back to the system temporary directory
        // (with a notice) when $directory is not writable; that case is
        // detected below and handled by the in-place write.
        $temporary = @tempnam($directory, '.php-del-');

        if ($temporary === false) {
            $this->overwriteInPlace($file, $text);
            return;
        }

        try {
            if (!$this->canReplaceWith($file, $temporary, $directory)) {
                $this->overwriteInPlace($file, $text);
                return;
            }

            if (file_put_contents($temporary, $text) !== strlen($text)) {
                throw new \RuntimeException("Unable to write temporary file for: {$file}");
            }

            $permissions = fileperms($file);

            if ($permissions === false || !chmod($temporary, $permissions & 0o7777)) {
                throw new \RuntimeException("Unable to preserve permissions of: {$file}");
            }

            if (!rename($temporary, $file)) {
                throw new \RuntimeException("Unable to replace file: {$file}");
            }
        } finally {
            if (file_exists($temporary) && !unlink($temporary)) {
                $this->cli->error("[WARNING] Unable to remove temporary file: {$temporary}");
            }
        }
    }

    private function canReplaceWith(string $file, string $temporary, string $directory): bool
    {
        $original = stat($file);
        $candidate = stat($temporary);

        return $original !== false
            && $candidate !== false
            && realpath(dirname($temporary)) === realpath($directory)
            && $original['nlink'] === 1
            && $original['uid'] === $candidate['uid']
            && $original['gid'] === $candidate['gid'];
    }

    private function overwriteInPlace(string $file, string $text): void
    {
        if (file_put_contents($file, $text) !== strlen($text)) {
            throw new \RuntimeException("Unable to write file: {$file}");
        }
    }

    private function readFile(string $file): string
    {
        $text = file_get_contents($file);

        if ($text === false) {
            throw new \RuntimeException("Unable to read file: {$file}");
        }

        return $text;
    }
}
