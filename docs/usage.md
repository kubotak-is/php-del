# CLI Workflow and Troubleshooting

## Recommended Workflow

PHP-DEL overwrites and deletes files in place. Use this workflow:

1. Start from a clean Git working tree.
2. Confirm `php-del.json` points only to intended directories.
3. Run `vendor/bin/php-del --dry-run`.
4. Select the target flag.
5. Review the reported file paths and occurrence counts.
6. Run `vendor/bin/php-del` and select the same flag.
7. Inspect `git diff` and run the project's tests.
8. Commit the generated source changes.

In a non-interactive environment, replace the flag selection in steps 4 and 6
with `--flag=<name>` (see [Non-interactive Selection](#non-interactive-selection)).

## Interactive Selection

```sh
vendor/bin/php-del
```

Example:

```text
Finding flag...
Please choice me one of the following flag:
  flag-a (4)
  legacy-api (2)
```

The number is the count of discovered `start`, `line`, and `file` markers,
not the number of files or final rewrite operations.

When no flag argument is given, the command requires an interactive terminal.
Pass `--flag=<name>` to select a flag without the prompt (see
[Non-interactive Selection](#non-interactive-selection)).

## Non-interactive Selection

Pass the target flag directly to skip the prompt. This is the recommended mode
for CI pipelines and AI agents, where no interactive terminal is available:

```sh
vendor/bin/php-del --flag=legacy-api
```

If the given flag does not exist in the discovered list, the command prints an
error and exits with status `1` without modifying any file.

## Listing Flags

List every discovered flag and its occurrence count, then exit without
deleting anything:

```sh
vendor/bin/php-del --list-flags
```

```text
flag-a (4)
legacy-api (2)
```

Use this to discover which flags are available before choosing one to delete.

## Dry Run

```sh
vendor/bin/php-del --dry-run
```

Dry run performs discovery and rewrite calculation but does not:

- Write rewritten content
- Delete files carrying a matching `file` marker

The output still labels matching files as rewrite or deletion targets.

## Validation

```sh
vendor/bin/php-del --validate
```

Validation scans all configured files and flags without prompting, rewriting,
or deleting. Diagnostics use this stable format:

```text
src/Legacy.php:18:5 [PDEL001] start "legacy" has no matching end
```

The command reports all readable-file errors before exiting. It detects
invalid marker commands and flags, unmatched or crossing deletion blocks, and
invalid `ignore` pairs or placement.

A file that contains `php-del` but is not valid UTF-8 is reported as
`PDEL014` and makes validation exit with status `2`, because its markers
cannot be checked. Files without any `php-del` text are not affected.
A file or directory that cannot be read (including a directory whose entries
cannot be inspected, or a broken symbolic link) is reported as `PDEL013` and
also makes validation exit with status `2`.

Do not combine `--validate` with `--flag`, `--list-flags`, or `--dry-run`.

## Help

```sh
vendor/bin/php-del --help
```

## Output

Successful target files are displayed with one of these suffixes:

```text
/path/to/file.php(2)
/path/to/file.php(delete)
```

`(2)` means two block or line rewrite operations were found in that file.
`(delete)` means the file contains a matching whole-file marker.

Errors are reported per file and processing continues with the remaining
target files. If any file failed, the run ends with exit status `3`.

Rewritten files are replaced atomically when possible: the new content is
written to a temporary file in the same directory and renamed over the
original, so an interrupted run leaves either the old or the new content.
Permission bits are kept, and symbolic links are written through to their
targets. Because a rename creates a new file, PHP-DEL instead overwrites the
file in place when the directory is not writable, when the file has other hard
links, or when the new file would not keep the original owner and group.
Line endings are preserved, including `\r\n`.

Files and directories that cannot be scanned are reported before processing,
and the remaining files are still processed. This covers files that look like
they contain markers but are not valid UTF-8, files or directories that
cannot be read, directories whose entries cannot be inspected (readable but
not searchable), and broken symbolic links to files with a configured
extension:

```text
[WARNING] Skipped /path/to/file.php: Malformed UTF-8 characters, possibly incorrectly encoded
[WARNING] Skipped /path/to/Locked.php: unable to read file (Permission denied)
[WARNING] Skipped /path/to/private: unable to read directory (Permission denied)
[WARNING] Skipped /path/to/listed-only: unable to access directory entries (Permission denied)
[WARNING] Skipped /path/to/Moved.php: broken symbolic link
```

Convert such files to UTF-8 or fix their permissions before running PHP-DEL.
Skipped paths are warnings: they do not change the exit code of a normal run,
so check the output when automating `--list-flags` or `--flag`. `--validate`
reports the same paths as errors (exit status `2`).

## Exit Codes

| Code | Meaning |
| --- | --- |
| `0` | Deletion completed, flags were listed, or no matching flag was found. |
| `1` | A flag passed with `--flag` is missing or does not exist. |
| `2` | `php-del.json` is missing, unreadable, or invalid, or a configured directory does not exist. |
| `3` | Processing finished, but one or more target files could not be rewritten or deleted. Other files may have been changed. |

Validation uses:

| Code | Meaning |
| --- | --- |
| `0` | All php-del markers are valid. |
| `1` | One or more marker errors were found. |
| `2` | Validation could not complete. |

Per-file errors are reported and the remaining files are still processed.
The run then prints `[ERROR] php-del finished with errors in N files` and
exits with status `3`, including with `--dry-run`, which predicts the same
failures without writing. Exit codes `1` and `2` guarantee that no file was
modified; after `3`, other files may have changed, so inspect `git diff`.
Skipped-path warnings do not count as failures.
Configuration errors are printed as `[ERROR] ...` and exit with status `2` in
every mode.

## Troubleshooting

### Composer dependencies are missing

```text
You need to set up the project dependencies using Composer
```

Run:

```sh
composer install
```

### Configuration cannot be read

Confirm that `php-del.json` exists in the current working directory:

```sh
pwd
ls -l php-del.json
```

### No flags are found

Check:

- `dirs` points to the correct source directories.
- The file extension appears in `extensions`.
- The marker uses `start`, `line`, or `file`.
- The flag is not empty.
- The flag uses only supported characters.

`end` and `ignore` markers do not create entries in the selection list by
themselves.

### A file reports an unmatched marker

Typical errors:

```text
There is a start comment, but no end.
There is an end comment, but no start.
There is an end comment before its start comment.
```

Find all markers for the selected flag and restore a valid start/end pair.
The affected file is not written when this error occurs.

### An extension is unsupported

Only PHP, Blade, CSS, Sass, SCSS, and Stylus have rewrite patterns. Remove
unsupported values from `extensions` or add a pattern implementation and
tests to PHP-DEL.

### Unexpected formatting remains

PHP-DEL removes matched text ranges and preserves surrounding whitespace.
Blank lines may remain after deletion. Run the target project's normal
formatter after reviewing the semantic diff.

### Recovering an accidental deletion

PHP-DEL creates no backups. Restore changes with the version-control workflow
appropriate for the project. For Git, inspect `git status` and restore only
the intended files; avoid discarding unrelated local changes.
