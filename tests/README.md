# Tests

## Suites

- `Unit` (`tests/Unit`): isolated tests for a single class or function.
- `Integration` (`tests/Integration`): tests that exercise more than one class together.

## Commands

- `composer test` — run all tests.
- `vendor/bin/phpunit --filter testName` — run a single test.
- `vendor/bin/phpunit tests/Unit` — run only the Unit suite.
- `vendor/bin/phpunit tests/Integration` — run only the Integration suite.
- `composer stan` — run phpstan (level max plus the strict, deprecation and phpunit rules) over `src`, `tests`, `demo` and `bin`.
- `composer coverage` — run the tests with coverage and fail if line coverage of `src` drops below 100%.

## Order

Tests run in random order, so a test that needs another one to run first will fail sooner or later. PHPUnit prints the seed; `vendor/bin/phpunit --random-seed=N` runs the same order again.

## Coverage ignores

None. `src/` has no `@codeCoverageIgnore`; hard spots (`header()`, `exit`, signals, file moves, reading the request body) go through small overridable methods that the tests replace.
