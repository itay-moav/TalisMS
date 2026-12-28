# Tests

## Suites

- `Unit` (`tests/Unit`): isolated tests for a single class or function.
- `Integration` (`tests/Integration`): tests that exercise more than one class together.

`tests/Unit/Memory` checks that finished messages leave nothing in memory (`LeakTest`) and that hostile input ends as a normal response with bounded memory (`HostileInputTest`). `tests/Integration/OutOfMemoryTest.php` runs real processes into `memory_limit`.

## Commands

- `composer test` — run all tests.
- `vendor/bin/phpunit --filter testName` — run a single test.
- `vendor/bin/phpunit tests/Unit` — run only the Unit suite.
- `vendor/bin/phpunit tests/Integration` — run only the Integration suite.
- `composer stan` — run phpstan (level max plus the strict, deprecation and phpunit rules) over `src`, `tests`, `demo` and `bin`.
- `composer coverage` — run the tests with coverage and fail if line coverage of `src` drops below 100%.

## Setup

The tests need the `pcov` extension. It is in `require-dev`, so `composer install` stops when it is missing. Install it with `pecl install pcov`. CI installs it by itself.

## Order

Tests run in random order, so a test that needs another one to run first will fail sooner or later. PHPUnit prints the seed; `vendor/bin/phpunit --random-seed=N` runs the same order again.

## Coverage ignores

None. `src/` has no `@codeCoverageIgnore`; hard spots (`header()`, `exit`, signals, file moves, reading the request body) go through small overridable methods that the tests replace.
