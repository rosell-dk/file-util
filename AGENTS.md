# AGENTS.md

Guidance for AI agents working in the **file-util** repository.

> **Improving this file:** if you learn something non-obvious about this repo, add it here as a short bullet — and prefer replacing or trimming a stale bullet over appending a new one. Keep additions to one or two lines; if a detail already lives in `README.md` or `composer.json`, point there instead of repeating it. A lean file that agents actually read beats a complete one they skip.

## Project at a glance

`rosell-dk/file-util` is a small Composer library of static helpers for files and paths: a well-behaved `file_exists` and path sanity checks that throw instead of warning.

- Package: `rosell-dk/file-util`
- Namespace: `FileUtil\` (PSR-4, maps to `src/`)
- Tests namespace: `FileUtil\Tests\` (PSR-4, maps to `tests/`)
- License: MIT
- PHP constraint: `>=5.6` (see `composer.json`)
- Only runtime dependency: `rosell-dk/exec-with-fallback` (`^1.0.0`)

The package is still installed on PHP 5.6-era systems. Keep `src/` syntax compatible with PHP 5.6 (no scalar parameter/return types, `??`, arrow functions, typed properties, multi-catch, etc.) unless the maintainer explicitly relaxes that requirement. Current CI primarily exercises modern PHP.

## Where this fits: current and planned consumers

- **Current direction of the dependency:** file-util *uses* `rosell-dk/exec-with-fallback` — `FileExistsUsingExec` delegates to `ExecWithFallback::anyAvailable()` and `ExecWithFallback::exec()`. (Verified in both `composer.json` files: exec-with-fallback does not currently depend on or use file-util.) Local checkout: `C:\code\php-libraries\exec-with-fallback`.
- **Planned adoption:** `rosell-dk/webp-convert` and `rosell-dk/webp-express` are intended future consumers, to replace their own duplicated path sanity-check utilities. They have **not** adopted this library yet — check their `composer.json` before assuming otherwise.
- Their current duplicates:
  - webp-convert (local: `C:\code\php-libraries\webp-convert`): `src/Helpers/PathChecker.php`, plus `InputValidator`. It rejects *any* `^\w+://` stream wrapper, has absolute-path checks, requires destinations to end in `.webp`, and throws `InvalidInputException` subtypes. The image-convert fork carries a copy of `PathChecker` too.
  - webp-express (`lib/classes/SanityCheck.php` in that repo): broader, WordPress-oriented checks (`absPath`, document-root containment, allowed roots, directory traversal) throwing `SanityException`.
- Implication: `PathValidator` here is **not** a drop-in replacement for those utilities — it is narrower (see invariants below). When adoption happens, close gaps here first, with tests, and keep domain rules downstream (`.webp` destination, document root / allowed roots, mime types). Until then, fixing a bug here does not fix the downstream copies.

## Repository layout and API

```text
src/
  FileExists.php           fileExists(), fileExistsTryHarder(), warningHandler()
  FileExistsUsingExec.php  fileExists() via `ls` through exec-with-fallback
  PathValidator.php        checkPath(), checkFilePathIsRegularFile()
tests/                     One PHPUnit test class per src class
```

All classes are stateless static utilities (the only state is `FileExists::$lastWarning`). There is no custom exception hierarchy — everything throws plain `\Exception`.

### `FileExists`

- `fileExists($path)` returns `true` if the file is found. It returns `false` only when `file_exists()` said false *and* no warning was emitted; if `file_exists()` warned, it throws `\Exception` with the warning's message/code instead of returning an untrustworthy `false`. The temporary error handler is restored immediately, and `warningHandler()` must stay public static because it is used as the `set_error_handler` callback.
- `fileExistsTryHarder($path)` tries `fileExists()` first; on any `\Exception` it falls back to `FileExistsUsingExec::fileExists()`. If that also fails, it throws a generic `Cannot determine if file exists or not`, swallowing the underlying cause — preserve this contract.

### `FileExistsUsingExec`

- Throws if `ExecWithFallback::anyAvailable()` is false. Otherwise it runs `'ls ' . $path` (unquoted) and assumes `ls` is available: exit code 0 with output means "exists", anything else means "does not exist".
- Known limitations, verified locally: the unquoted path breaks on spaces/shell-special characters, and there is no `ls` in Windows `cmd.exe`, so this class (and its test) fails on Windows. Do not change the quoting/command behaviour casually — treat it as an issue-driven fix with tests.

### `PathValidator`

- `checkPath($path)` throws `\Exception` when the path: is not a string; contains a NUL byte; contains control characters `#x0`–`#x1f`; starts with `phar://`; starts with `php://` or `glob://` (all case-sensitive); or is empty.
- It does **not** require an absolute path, existence, a non-directory, or a particular extension, and it does not reject other stream wrappers (e.g. `http://`) or `../`. Guards beyond the list above belong downstream until deliberately added here.
- `checkFilePathIsRegularFile($path)` runs `checkPath()`, then requires `FileExists::fileExists()` to be true and the path not to be a directory. Despite the name it uses `is_dir()`, not `is_file()`.

## Common commands

Install dependencies first (`vendor/` is not committed):

```bash
composer install
```

```bash
composer test-no-cov   # faster, no coverage
composer test          # PHPUnit with coverage; writes to build/
vendor/bin/phpunit --no-coverage tests/PathValidatorTest.php   # single test file
composer phpcs-all     # PSR-2 check of src/ (prints nothing on success)
composer phpstan       # PHPStan level 4 via vendor/bin/phpstan (prints [OK] on success)
```

Note: `composer ci` ends with `@phpstan-global`, i.e. a *global* phpstan at `~/.config/composer/vendor/bin/phpstan`, which does not exist on a stock Windows machine. Run `composer phpstan` locally instead, and judge phpcs/phpstan by their own summary output.

Before finishing a change, at minimum run the focused test file plus `composer phpcs-all`. Run broader checks (`composer ci`, modulo the phpstan-global caveat) for larger or riskier changes. There is no Docker test setup in this repo — do not invent one.

## Working in this Windows checkout

- Committed blobs are LF (`i/lf`) but files in this working tree are CRLF (`core.autocrlf=false`; currently true for every tracked file). Untouched files still count as clean, but as soon as a file is edited, git flags every line as changed. Before staging, check `git ls-files --eol <file>` and normalise edited LF-blob files back to LF (for example with a small PHP script doing `str_replace("\r\n", "\n", ...)`). Finish with `git diff --numstat` to confirm only real changes remain. (The phpcs ruleset deliberately excludes the line-ending rule, so style checks will not catch this.)
- Inline `php -r "..."` one-liners get mangled by PowerShell quoting on this machine. Write probe scripts to a file and run that instead.
- `composer test-no-cov` on this machine has one pre-existing failure: `FileExistsUsingExecTest` (no `ls` under Windows `cmd.exe`; see above). Confirm a failure is pre-existing before attributing it to your change — on Linux CI it passes.

## Working on issues

Work is issue-driven for changes that matter to users and belong in a release message; minor internal changes do not need an issue. If there is no GitHub issue for such a change, create one first — it gives people a place to comment and makes the change easy to link from release notes.

Use this workflow for bug reports and compatibility issues. Only do one step at a time:

1. **Analyse first.** Read the issue and any linked issues. Locate the failing code using the description or stack trace, check when it was introduced (`git log` / `git blame`), and verify the problem with the relevant PHP version. Determine the blast radius, including whether the same bug exists in the downstream copies (webp-convert's `PathChecker`, webp-express's `SanityCheck`).
2. **Comment the findings on the issue.** Post a concise analysis covering the root cause, relevant files and lines, verification performed, user-facing impact, and proposed fix direction.
3. **Add or update a regression test first if appropriate.** Run it and confirm it fails for the right reason (red) before fixing. If the bug cannot be reproduced on the test runtime, for example a PHP 5.6 parse error while tests run on PHP 8, guard it at source level (e.g. a test asserting `src/` contains no PHP 7+ syntax) and lint with PHP 5.6 in step 5.
4. **Fix the code.** Make the smallest change that addresses the root cause, preserve existing behaviour and exception messages, keep `src/` PHP 5.6-compatible, and follow the surrounding style.
5. **Verify.** Run the focused test file and `composer phpcs-all`. For compatibility fixes also lint `src/` with PHP 5.6 (see useful commands below); for broader changes run `composer ci` (with the phpstan-global caveat above).
6. **Release notes.** This repo has no `changelog.md` — unlike webp-convert, do not invent one casually. Instead, make sure the closing comment in step 9 summarises the user-facing change in plain language so it can be lifted into release notes.
7. **Stage, do not commit.** Stage only the relevant files and propose a compact commit message. Do not create the commit unless explicitly asked. Exception: minor documentation and maintenance changes — to `AGENTS.md`, `README.md` and similar — may be committed right away without approval. (While you are in there: if you learned something that belongs in this file, improve it in the same spirit — briefly, and by trimming where possible.)
8. **Check the downstream copies.** If webp-convert's `PathChecker`, image-convert's `PathChecker`, or webp-express's `SanityCheck` has the same bug, say so on the issue. Fixing it here does not fix them (adoption is planned, not done); port a fix there only as a separate change if the maintainer asks, referencing this issue rather than creating a duplicate.
9. **Comment the result on the issue when it is closed.** When the fix is committed with a `Closes #N` reference and the commit has been pushed (GitHub then closes the issue), post a comment describing what was made: the fix in plain language, the regression tests, the verification performed, a workaround to use until the fix is released, and whether downstream copies were checked or ported. This complements the analysis comment from step 2 and gives the reporter a closure summary that is easy to link from release notes.

When writing in forums or on GitHub (issue comments, PR descriptions, discussions, release notes, etc.), end the message with a brief disclosure that it was written with AI and name the model used. Normally place this as the last line of the message. Example:

`_Written with AI assistance (model: <your model name>, provider: opencode)._`

Commit messages are deliberately compact: a short imperative subject, a brief body only when it adds context, and an issue reference such as `Closes #123`. Also end commit messages by stating that they were written with AI assistance, naming the model used.

Useful commands:

```bash
# Create an issue when none exists, and comment findings on it (requires auth)
gh issue create --repo rosell-dk/file-util --title "..." --body-file <file>
gh issue comment <number> --repo rosell-dk/file-util --body-file <file>

# Lint all production code with PHP 5.6 (run from a shell that expands ${PWD})
docker run --rm -v "${PWD}:/app" -w /app php:5.6-cli sh -c 'find src -name "*.php" -print0 | xargs -0 -n1 php -l'
```

## Coding conventions

- Follow PSR-2 as enforced by `phpcs-ruleset.xml` (PSR-2 minus the line-ending rule); `composer phpcs-all` is authoritative.
- Use PSR-4 and keep namespaces/directories aligned: `FileUtil\` ↔ `src/`, `FileUtil\Tests\` ↔ `tests/`.
- Short array syntax, 4-space indentation, one class per file, static-only utility classes.
- Do not add `declare(strict_types=1)` or PHP 7+ syntax to `src/` while PHP 5.6 support remains advertised (`"php": ">=5.6"`). Note the existing `catch (\Throwable ...)` in `FileExists::fileExistsTryHarder()` parses harmlessly on 5.6 — it simply never matches there.
- Keep exception types (`\Exception`) and messages consistent with existing patterns; downstream code catches `\Exception`.
- Prefer small, surgical changes over broad refactors: this is a tiny, mature library, and behaviour changes will ripple into webp-convert/webp-express once the planned adoption happens.
- Do not commit `vendor/`, `composer.lock`, `build/`, coverage output, or `.phpunit.result.cache` (see `.gitignore`).
- There is no version string in the code to bump; releases are tags on this repository (Packagist reads `composer.json`).

## Testing notes

- Tests extend `PHPUnit\Framework\TestCase` directly, one test class per `src/` class, and use `__DIR__`-relative fixtures from the test files themselves.
- The phpunit CLI accepts only one test path argument; extra paths are silently ignored (`vendor/bin/phpunit tests/A.php tests/B.php` runs only A). Run one file at a time, or point phpunit at the `tests` directory.
- Exec-based tests are guarded only by `function_exists('exec')`. On Windows `exec` exists but `ls` does not, so `FileExistsUsingExecTest::testFileExists` fails there (pre-existing; `FileExistsTest` still passes because the primary PHP path succeeds). On Linux (CI) it passes.
- `mikey179/vfsstream` is a dev dependency, but its only use is a commented-out test in `FileExistsTest` (plus an unused import in `PathValidatorTest`) — do not rely on vfsStream patterns being established here.
- `PathValidatorTest::testFileIsDir` exercises `__DIR__ . '/images'`, a directory that does not exist, so it passes via the "file does not exist" exception rather than the "is a dir" one. Use a real directory when writing similar tests.
- `phpunit.xml.dist` bootstraps via `vendor/autoload.php`; `composer test` additionally writes coverage to `build/` (ignored by git).

## Documentation and release

- `README.md` is the user documentation (a short API list) — update it when adding or changing public API.
- CI lives in `.github/workflows/`: `php.yml` runs on push/PR to `master` (Ubuntu, PHP 8.2: `composer test`, phpstan, phpcs-all, coverage deploy via wrangler to Cloudflare), and `release.yml` is a manually triggered pre-release "Big test" matrix across older OS/PHP versions — its matrix is ageing, so treat a green local run plus `php.yml` as the main signal.
- There is no `changelog.md` and no version constant in the code; releases are Git tags.
