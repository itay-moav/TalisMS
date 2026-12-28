# TalisMS release notes

## Unreleased

### Fixed

- **A URL that differs only in case no longer kills a long-running worker.** On a case-insensitive disk (macOS, Windows), a message for `/A/b/c` after one for `/a/b/c` loaded the same file twice. PHP stopped with `Cannot redeclare class`, which can not be caught.
- **A long URL full of slashes needs far less memory.** `DefaultRouter` used about 130 MB to read the params of a 1 MB URL.
- **`SpoolWorker` works when the spool path has `[`, `]`, `*`, `?` or `\` in it.** Before, it never saw any file and logged nothing.

## v5.1.0

No old name was removed or changed. This release makes the move from v3 safer.

### New and changed

- **Migration guide.** There is a new part, [Coming from v3](#coming-from-v3). The documented `grep` now also finds files that only use `Corwin`, `Context::resource()` or `$request_parts`, and skips `vendor/`. The `get_param()` rule is no longer in a `sed` block, because it drops the default of a call with two arguments.
- **JSON sent with the form content type is read again.** `curl -d '{"a":1}'` sends `application/x-www-form-urlencoded`. 5.0.0 dropped such a body without a word. The `HTTP` and `Rest` doors now decode it when it is a JSON object, and log one `info` line. Real form posts do not change.
- **A missing or bad param is logged with its trace.** When a `ParamNotFound` or `InvalidParam` ends the chain, the doors log the exception itself, in one `warning` with `full_stack` true. Before, the log had only the text `Param [x] not found`, so a wrong param name in your own code could not be found. The answer to the client does not change.
- **Bad bytes in a message no longer turn a 400 into a 500.** `Response::setMessage()` now scrubs invalid UTF-8. Before, `?id=%FF` on an endpoint with `GetFieldUInt` gave a 500 and a `fatal` log entry, so anyone could fill your log with fatals. Payloads are still never changed.
- **A chain that ends without a status is an error.** If the last link sends a `Response` and nothing set its status, the door logs one `error` with the class name of the link. The client gets a 500 with `"type": "error"`. In 5.0.0 it got a 500 with `"type": "response"` and nothing was logged. For the same reason `Cli::gogogo()` now returns 1 in this case, and `SpoolWorker` moves the file to `failed/` (it was `done/`). The `Daemon` door already logs an error response as `fatal`, so there the line with the class name is only `info`. A link that writes its own output is not changed.
- **Root URI hints.** A request outside the root URI logs one `info` line: `Request URI [..] is outside the root URI [..]`. Before, every route was a 404 and the log did not say why. A slash at the end of the root (`/api/`) is now ignored.
- **Composer.** `ext-mbstring` is now required, because the code that builds responses uses it. `ext-pcntl` is suggested, for `SpoolWorker`. PHP 8.5.14 or later is required (5.0.0 took any 8.5).
- **Dependencies.** The development tools are at their latest stable versions: phpunit 13.5.6, phpstan 2.4.1, phpstan-phpunit 2.1.11. phpstan also runs its strict and deprecation rules now. The library itself still needs no other package.
- **Smaller package.** Tests, the demo, CI files and developer docs are no longer installed in your app (`export-ignore`). Find the demo on [GitHub](https://github.com/itay-moav/TalisMS/tree/master/demo).
- **Door subclasses:** `aDoor::badInput()` has a new optional second parameter, `?\Throwable $e = null`. If you override `badInput()`, add it.

## v5.0.0

### Summary

v5 is a rewrite of the library for PHP 8.5 and up. Nothing older is supported.

- Every file has `declare(strict_types=1)`, native types and `#[\Override]`.
- Methods and properties are camelCase. Spelling mistakes in class names are fixed.
- phpstan runs at level `max` with no ignores. Tests cover 100% of the lines in `src/`.
- It is a clean break: old names are gone. There are no deprecation shims, aliases or wrappers. Use the tables and sed rules below to move your app.

### Coming from v3

You can move from v3 straight to v5. Most old names in v3 are the same as in v4, so do these steps first and then follow the rest of this guide.

Coming from 4.0.x? Do steps 1, 3, 4 and 5 too: it still has `\Talis\Corwin`, and no `iLogger`.

**1. Rename the main class, before you run the other sed rules.** `\Talis\Corwin` became `\Talis\TalisMain` in 4.1.0. The other rules look for `TalisMain::`, so they miss every `Corwin::` that is still there. Save this rule as `talis-v3.sed`:

```text
s/(^|[^A-Za-z0-9_])Talis\\Corwin([^A-Za-z0-9_]|$)/\1Talis\\TalisMain\2/g
```

```
grep -rl 'Talis\\Corwin' --include='*.php' --exclude-dir=vendor . | xargs sed -E -i.bak -f talis-v3.sed
```

Run it on PHP scripts without a `.php` extension too, such as a CLI entry script.

Do not rename a bare `Corwin`: your app can have its own class with that name. If a file has `use Talis\Corwin;`, the rule changes that line only. Change the `Corwin::` calls in that file by hand, before you run the other rules.

**2. Run the rules in "sed rules" below.** Take all the blocks marked `sed`. Blocks marked `text` are not safe on every file; read what is written next to them and run them on their own.

**3. Replace `Context::resource()`.** It was a getter and a setter in one. After step 2, run these two rules and read every changed line:

```text
s/context->resource\(([^,()]+)\)/context->get(\1)/g
s/context->resource\(([^,()]+),/context->set(\1,/g
```

- They do not match a name that comes from a function call. Change those by hand; `grep -rn -- '->resource(' .` finds them.
- `set()` returns nothing. `resource($name, $value)` returned the value.
- `resource($name, $value)` ignored a falsy value. `set()` stores it.

**4. Set a logger, or you get no logs.** v3 wrote to ZimLogger by itself. v5 does not know ZimLogger: without `TalisMain::setLogger()` it runs fine and logs nothing. Your app needs an `iLogger` adapter. This one is for ZimLogger v3.0.0, the only version we support with TalisMS 5:

```php
final class ZimLoggerAdapter implements \Talis\commons\iLogger
{
    #[\Override]
    public function debug(mixed $inp): void
    {
        \ZimLogger\MainZim::$GlobalLogger->debug($inp);
    }

    #[\Override]
    public function info(mixed $inp, bool $full_stack): void
    {
        \ZimLogger\MainZim::$GlobalLogger->info($inp, $full_stack);
    }

    #[\Override]
    public function warning(mixed $inp, bool $full_stack): void
    {
        \ZimLogger\MainZim::$GlobalLogger->warning($inp, $full_stack);
    }

    #[\Override]
    public function error(mixed $inp, bool $full_stack): void
    {
        \ZimLogger\MainZim::$GlobalLogger->error($inp, $full_stack);
    }

    #[\Override]
    public function fatal(mixed $inp, bool $full_stack): void
    {
        \ZimLogger\MainZim::$GlobalLogger->fatal($inp, $full_stack);
    }
}

\ZimLogger\MainZim::setGlobalLogger('my_app_', 'File', 4, '/var/log/my_app/');
\Talis\TalisMain::setLogger(new ZimLoggerAdapter());
```

- Set the global logger before the first request runs. Until then `$GlobalLogger` has no value, and reading it throws an `Error`.
- Read the static property on every call, as above. If the adapter keeps the logger object, a later `setGlobalLogger()` is ignored.
- Call `setLogger()` in the bootstrap that **all** your entry points share. A background script that runs a chain needs it too.
- Do not copy `config/bootstrap_example_with_logger.php` from 4.x. It sends every level to `debug()`.

**5. Upgrade ZimLogger to v3.0.0 in the same step.** TalisMS 3 installed ZimLogger 1 for you. TalisMS 5 does not install ZimLogger, so your app must require it itself. Move both together:

```
composer require director-moav/talis-ms:^5.1 director-moav/zimlogger:^3.0
```

Do not stay on ZimLogger 1 or 2. If your own code uses ZimLogger, follow its [upgrade guide](https://github.com/itay-moav/ZimLogger/blob/master/UPGRADE.md) too; for example, `MainZim::$CurrentLogger` is now `MainZim::$GlobalLogger`.

That guide says to upgrade TalisMS first and ZimLogger later. For this move, do both together, as above.

**6. Remove the v3 autoloader.** `Talis/commons/functions.php` and `\Talis\commons\autoload()` are gone. A bootstrap that still has these lines stops with a fatal error:

```php
require_once 'Talis/commons/functions.php';
spl_autoload_register('Talis\commons\autoload');
```

Load `vendor/autoload.php` instead. That function also loaded your own classes: it turned `_` and `\` in the class name into `/` and looked in the `include_path`. If your app needs that, add your classes to `autoload` in your `composer.json`, or register your own autoloader.

**7. Never use 4.1.1.** It has neither `Corwin.php` nor `TalisMain.php`, so it cannot run.

### Before you upgrade

- Your app must run on PHP 8.5.14 or later, with `mbstring`.
- Change your Composer pin to `"director-moav/talis-ms": "^5.1"` and run `composer update director-moav/talis-ms`.
- The library is now loaded with PSR-4 (`Talis\` → `src/Talis/`). If your app added Talis's `src/` to `include_path` to load it, you can drop that.
- Work on a branch. Run the sed rules, then your own phpstan and tests, then read the behaviour changes and check each one in your code.
- From v4.1: your `iLogger` adapter needs no change. `iLogger` keeps the exact same methods. Only the setter is renamed (`set_logger()` → `setLogger()`).
- From v3 or 4.0: you have no `iLogger` adapter yet, and you need one to keep your logs. See "Coming from v3".
- Setting a logger is now optional. Without one, `TalisMain::logger()` returns a `NullLogger`, and nothing is logged.
- `SHOW_EXCEPTIONS` is no longer read. Pass `showExceptions: true` to the `HTTP` or `Rest` door constructor instead.

### Rename tables

The `a` prefix on abstract classes, the `i` prefix on interfaces, the `CodeNNN` status classes, the `commons` namespace, `gogogo()` and the capitalized `$Request` and `$Response` all stay as they were.

#### Classes and constants

| v4 | v5 |
|---|---|
| `\Talis\Chain\DoneSuccessfull` | `\Talis\Chain\DoneSuccessful` |
| `\Talis\Chain\Errors\AccessForbbiden` | `\Talis\Chain\Errors\AccessForbidden` |
| `\Talis\Doors\CliEmbeded` | `\Talis\Doors\CliEmbedded` |
| `\Talis\Chain\Dependencies\ADependency` (wrong case) | `\Talis\Chain\Dependencies\aDependency` |
| `\Talis\Message\Response::RESPONSE_TYPE__RESPONSE` | `\Talis\Message\ResponseType::Response` |
| `\Talis\Message\Response::RESPONSE_TYPE__DEPENDENCY` | `\Talis\Message\ResponseType::Dependency` |
| `\Talis\Message\Response::RESPONSE_TYPE__ERROR` | `\Talis\Message\ResponseType::Error` |
| `\Talis\commons\NullLogger` in `iLogger.php` | same class, now in `NullLogger.php` (no change needed) |
| `\Talis\commons\iEmitter`, `iRenderable`, `iFilter`, `iLogger` | unchanged; implementers may add `#[\Override]` |
| `\Talis\Message\aStatus` subclasses (custom codes) | unchanged; `$code` and `$msg` stay protected and overridable |

#### Methods

| v4 | v5 | Notes |
|---|---|---|
| `Request::get_param_null()` | `Request::getParamNull()` | |
| `Request::get_param_default()` | `Request::getParamDefault()` | the default must be a string |
| `Request::get_param_exists()` | `Request::getParamExists()` | same as `getParamOrFail()` now |
| `Request::get_param_or_fail()` | `Request::getParamOrFail()` | |
| `Request::get_param()` | `Request::getParamNull()` or `Request::getParamDefault()` | removed; see "Removed APIs" |
| `aFilteredValidatedChainLink::get_next_bl()` | `getNextBl()` | |
| `aFilteredValidatedChainLink::load_chain_container()` | `loadChainContainer()` | |
| `aChainLink::bail_out()` | `bailOut()` | |
| `aChainLink::set_chain_container()` | `setChainContainer()` | |
| `aChainLink::append_chainlink()` | `appendChainLink()` | also takes a callable; returns `static` |
| `aChainLink::clone_response()` | `cloneResponse()` | |
| `aChainLink::nextLinkInchain()` | `aChainLink::nextLinkInChain()` | |
| `TalisMain::nextLinkInchain()` | `TalisMain::nextLinkInChain()` | |
| `aError::format_human_message()` | `formatHumanMessage()` | |
| `TalisMain::set_logger()` | `TalisMain::setLogger()` | |
| `Context::resource($name, $value)` | `Context::set()` / `get()` / `has()` | not a plain rename; see "Removed APIs" |
| `aRouter::generate_route()` | `generateRoute()` | custom routers only |
| `aRouter::generate_query()` | `generateQuery()` | custom routers only; returns `array<array-key, mixed>` |
| `aRouter::get_chainhead()` | `getChainHead()` | custom routers only |
| `HTTP::get_uri_from_server()` | `getUriFromServer()` | door subclasses only; add `#[\Override]` and `@return list<string>` |
| `HTTP::get_request_body()` | `getRequestBody()` | door subclasses only; the raw body is read by `readInput()` |
| `Response::getResponseType(): string` | `Response::getResponseType(): ResponseType` | returns the enum; use `->value` for the string |
| `Cli::gogogo(): void` | `Cli::gogogo(): int` | returns an exit code; see "Behaviour changes" |
| `Rest::gogogo(string): void`, `HTTP::gogogo(string): void` | `gogogo(string $rootUri): Response` | you can ignore the return value |
| `CliEmbeded::gogogo(): void` | `CliEmbedded::gogogo(): Response` | |
| `Daemon::gogogo(string)` (base64) | `Daemon::gogogo(string $rawJson): Response` | see "Behaviour changes" |

#### Properties

| v4 | v5 | Notes |
|---|---|---|
| `TalisMain::$APP_PATH` | `TalisMain::$appPath` | your own global `APP_PATH` constant is not touched |
| `TalisMain::$registered_init_func` | `TalisMain::$registeredInitFunc` | typed `?\Closure` |
| `TalisMain::$registered_router` | `TalisMain::$registeredRouter` | `class-string` of an `aRouter` subclass |
| `TalisMain::$Context` | `TalisMain::$context` | |
| `aError::$http_code` | `aError::$httpCode` | default is now 500 (was 0) |
| `aChainLink::$chain_container` | `aChainLink::$chainContainer` | |
| `HTTP::$full_uri` | `HTTP::$fullUri` | door subclasses only |
| `HTTP::$root_uri` | `HTTP::$rootUri` | door subclasses only |
| `aRouter::$request_parts` | `aRouter::$requestParts` | custom routers only |
| `aRouter::$route` `['route', 'classname']` | `DefaultRouter::$route` `['file', 'className']` | moved to `DefaultRouter`, keys renamed; see "Custom routers" below the sed rules |

#### Parameter names

Only calls that use named arguments need a change.

| v4 | v5 |
|---|---|
| `new Request(string $full_uri, array $get_params, ?\stdClass $body)` | `new Request(string $fullUri, array $getParams = [], ?\stdClass $body = null)` |
| `Request::addToBodyParams($k, $v)` | `Request::addToBodyParams(string $key, mixed $value)` |
| `BadUri`, `ClassNotFound`, `FileNotFound`, `ParamNotFound` constructors | typed: `(string ..., ?\Throwable $previous = null)` |

### sed rules

All rules are `sed -E` (ERE). They work with both GNU sed and BSD (macOS) sed. Word boundaries are written as `(^|[^A-Za-z0-9_])X([^A-Za-z0-9_]|$)`, which every sed understands.

Save the blocks marked `sed` as one file, `talis-v5.sed`, and run it over your own PHP files, not over `vendor/`. The blocks marked `text` are not safe on every file, so keep them out of it. `-i.bak` works the same on GNU and BSD sed:

```
grep -rlE 'Corwin|->resource\(|request_parts|Successfull|Forbbiden|Embeded|ADependency|RESPONSE_TYPE__|get_param|get_next_bl|bail_out|format_human_message|http_code|chain_container|clone_response|nextLinkInchain|set_chain_container|append_chainlink|TalisMain::|generate_route|generate_query|get_chainhead|get_uri_from_server|get_request_body|full_uri|root_uri|Doors.Cli' --include='*.php' --exclude-dir=vendor . \
  | xargs sed -E -i.bak -f talis-v5.sed
```

Also run it on PHP scripts without a `.php` extension, such as a CLI entry script. Run the script twice: every rule is safe to repeat, and the second run catches two hits that are only one character apart. Then delete the `.bak` files.

Class names and constants:

```sed
s/DoneSuccessfull/DoneSuccessful/g
s/AccessForbbiden/AccessForbidden/g
s/CliEmbeded/CliEmbedded/g
s/Dependencies\\ADependency([^A-Za-z0-9_]|$)/Dependencies\\aDependency\1/g
s/(^|[^A-Za-z0-9_\\])ADependency([^A-Za-z0-9_]|$)/\1aDependency\2/g
s/Response::RESPONSE_TYPE__RESPONSE/ResponseType::Response/g
s/Response::RESPONSE_TYPE__DEPENDENCY/ResponseType::Dependency/g
s/Response::RESPONSE_TYPE__ERROR/ResponseType::Error/g
```

If you wrote `Response::RESPONSE_TYPE__ERROR` after a `use \Talis\Message\Response;`, add `use \Talis\Message\ResponseType;` too.

Request getters:

```sed
s/->get_param_null\(/->getParamNull(/g
s/->get_param_default\(/->getParamDefault(/g
s/->get_param_exists\(/->getParamExists(/g
s/->get_param_or_fail\(/->getParamOrFail(/g
```

Chain links:

```sed
s/(^|[^A-Za-z0-9_])get_next_bl([^A-Za-z0-9_]|$)/\1getNextBl\2/g
s/(^|[^A-Za-z0-9_])bail_out([^A-Za-z0-9_]|$)/\1bailOut\2/g
s/(^|[^A-Za-z0-9_])format_human_message([^A-Za-z0-9_]|$)/\1formatHumanMessage\2/g
s/->chain_container([^A-Za-z0-9_]|$)/->chainContainer\1/g
s/(^|[^A-Za-z0-9_])clone_response([^A-Za-z0-9_]|$)/\1cloneResponse\2/g
s/nextLinkInchain/nextLinkInChain/g
s/(^|[^A-Za-z0-9_])set_chain_container([^A-Za-z0-9_]|$)/\1setChainContainer\2/g
s/(^|[^A-Za-z0-9_])append_chainlink([^A-Za-z0-9_]|$)/\1appendChainLink\2/g
s/(^|[^A-Za-z0-9_])load_chain_container([^A-Za-z0-9_]|$)/\1loadChainContainer\2/g
```

`$http_code` in `aError` subclasses. This rule only touches `protected int $http_code` and `@var int $http_code`. It does not look at the class, so check with `grep -rnE --exclude-dir=vendor 'http_code|httpCode' .` after the run: if a class that is not an `aError` had such a property, undo the change there. If an `aError` subclass reads `$this->http_code`, rename that by hand:

```sed
s/(protected int[[:space:]]+|@var int(eger)?[[:space:]]+)\$http_code([^A-Za-z0-9_]|$)/\1$httpCode\3/g
```

TalisMain statics and setter. These are anchored on `TalisMain::`, so your own `APP_PATH` constant is not touched:

```sed
s/TalisMain::\$APP_PATH([^A-Za-z0-9_]|$)/TalisMain::$appPath\1/g
s/TalisMain::set_logger\(/TalisMain::setLogger(/g
s/TalisMain::\$registered_init_func([^A-Za-z0-9_]|$)/TalisMain::$registeredInitFunc\1/g
s/TalisMain::\$registered_router([^A-Za-z0-9_]|$)/TalisMain::$registeredRouter\1/g
s/TalisMain::\$Context([^A-Za-z0-9_]|$)/TalisMain::$context\1/g
```

Custom routers and door subclasses. The `->full_uri` and `->root_uri` rules only match the property form, so a config key such as `['root_uri']` is not touched. Still, run them only on your door subclasses if other classes in your app have a `full_uri` or `root_uri` property:

```sed
s/function generate_route\(/function generateRoute(/g
s/function generate_query\(/function generateQuery(/g
s/function get_chainhead\(/function getChainHead(/g
s/(^|[^A-Za-z0-9_])get_uri_from_server([^A-Za-z0-9_]|$)/\1getUriFromServer\2/g
s/(^|[^A-Za-z0-9_])get_request_body([^A-Za-z0-9_]|$)/\1getRequestBody\2/g
s/->full_uri([^A-Za-z0-9_]|$)/->fullUri\1/g
s/->root_uri([^A-Za-z0-9_]|$)/->rootUri\1/g
```

Custom routers. The property `$request_parts` is now `$requestParts`, and calls such as `parent::generate_route()` need the new names. Run these rules only on your router classes; local variables with the old name are fine as they are:

```text
s/\$this->request_parts([^A-Za-z0-9_]|$)/$this->requestParts\1/g
s/(->|::)generate_route\(/\1generateRoute(/g
s/(->|::)generate_query\(/\1generateQuery(/g
s/(->|::)get_chainhead\(/\1getChainHead(/g
```

`aRouter` no longer has a `$route` property. A router that extends `aRouter` and uses `$this->route` must declare it, for example `private array $route = [];`. Without that, PHP reports a deprecated dynamic property on every request. A router that extends `DefaultRouter` gets `$route` from it: do not declare it again as private, and use the new keys `file` (was `route`) and `className` (was `classname`).

The CLI entry script. `Cli::gogogo()` now returns the exit code, so pass it to `exit()`. Without this change the script still runs, but always exits 0:

```sed
s/^\(new \\Talis\\Doors\\Cli\)->gogogo\((.*)\);$/exit((new \\Talis\\Doors\\Cli)->gogogo(\1));/
```

`Request::get_param()`. This rule is only right for calls with one argument. On a call with a default it drops the default, with no error. So first run `grep -rn --exclude-dir=vendor -- '->get_param(' .`, change every call with a default to `getParamDefault($key, $default)` by hand, and only then run this rule:

```text
s/->get_param\(/->getParamNull(/g
```

### Removed APIs

| Removed | Use instead |
|---|---|
| `Request::get_param($key, $default)` | `getParamNull($key)`, or `getParamDefault($key, $default)` |
| `Response::setBody()` and the `$body` property | Nothing. It never changed the output, because `getBody()` builds the body from the status, type, message and payload. Use `setMessage()`, `setPayload()`, `setStatus()` and `markError()`. |
| `Response::RESPONSE_TYPE__*` constants | the `\Talis\Message\ResponseType` enum |
| `\Talis\commons\autoload()` and `Talis/commons/functions.php` (v3) | Composer's autoloader; see "Coming from v3" |
| `aStatus::dynamic_message()` and `$dyn_error_msg` | `Response::setMessage()` |
| `Context::resource($name, $value)` | `set($name, $value)` to store, `get($name, $default = null)` to read, `has($name)` to test |
| `Context::NaN` | `has()` |
| `\Talis\Chain\handleFunctionalChainlink()` | Nothing; it was dead code. Callables in a chain are wrapped in `FunctionalChainlinkWrapper`. |
| `aChainLink::$valid` | Nothing; it was never used. |
| `SHOW_EXCEPTIONS` constant | `new \Talis\Doors\HTTP(showExceptions: true)` or `new \Talis\Doors\Rest(showExceptions: true)` |
| `director-moav/zimlogger` dev dependency | Nothing. Bring your own `iLogger`. |

### Behaviour changes

Check each of these in your app.

- **Form bodies.** In v3 and v4 the `HTTP` and `Rest` doors read every body as JSON, whatever the content type was. Now a body sent as `multipart/form-data` or `application/x-www-form-urlencoded` is null and the data stays in `$_POST`. Since 5.1.0 there is one exception: a JSON object sent as `application/x-www-form-urlencoded`, which is what `curl -d '{"a":1}'` does, is still decoded (5.0.0 dropped it). Any other non-empty body that is not a JSON object now gives a 400 instead of a silent null body.
- **CLI bodies.** The `Cli` door gives a 400 for a body that is not a JSON object (for example `{n:1}`) or is not valid base64 when the base64 flag is set.
- **Cli exit code.** `Cli::gogogo()` returns `0` for a normal response and `1` for an error, a dependency failure, bad input or an exception. It never calls `exit()` itself. In v4 the script exited 0 unless an exception was thrown. If your entry script has `declare(strict_types=1)`, pass `isset($argv[3])` as the third argument, not the raw string.
- **Daemon door.** `Daemon::gogogo()` takes the raw JSON of one message: `{"url": "/a/b/c", "params": {...}}`. There is no base64. The Request body is the whole message minus `url`, so it is `{"params": {...}}`, the same shape the Rest and Cli doors send. In v4 the body was only the `params` value, so API classes that read the daemon body must now read `->params`, as they do for Rest and Cli. The default emitter is `Renderers\Log`, not `Renderers\HTTP`.
- **`GetFieldUInt`.** A missing field is now a 400 dependency failure (it was a warning and then a 500). Only a string of plain digits passes: `+5`, ` 5`, `1.0`, an array, and a value that a filter set as an `int` all fail with a 400.
- **`aError` 500 fallback.** `aError` builds the status class `Code{$httpCode}`. If that class does not exist, it logs an error and sends a 500. The default `$httpCode` is 500 (was 0).
- **`getStatus()` default.** `Response::getStatus()` returns a new `Code500` when no status was set (v4 threw an `Error`). It does not store it. Use `hasStatus()` to check. Since 5.1.0 the doors log an `error` when they send such a response.
- **`getParamExists()` throws.** `getParamExists()` and `getParamOrFail()` now do the same thing: a missing or null key throws `\Talis\Exception\ParamNotFound` (v4 gave a warning and then a `TypeError`). The doors turn an uncaught `ParamNotFound` into a 400.
- **Param problems are a `warning` now.** An uncaught `ParamNotFound` or `InvalidParam` used to be a `fatal` log entry and a 500. Now it is a `warning` and a 400, even when the wrong param name is in your own code. Alerts that look only at fatals no longer see these cases.
- **Array GET params.** `getParamNull()`, `getParamDefault()`, `getParamExists()` and `getParamOrFail()` throw `\Talis\Exception\InvalidParam` when the value is an array or object (for example `?id[]=1`). Scalars are cast to string. The doors turn an uncaught `InvalidParam` into a 400. `getAllGetParams()` returns the values as they are (`array<array-key, mixed>`).
- **`getBodyParamExists()`** throws `ParamNotFound` for a missing key (v4 returned null with a warning). A key that is present with a null value still returns null.
- **`getBodyParams()`** casts a JSON array `params` to a `stdClass` (v4 threw a `TypeError`). A scalar `params` value throws `InvalidParam`.
- **`getPayload()`.** Only a null payload becomes a new `stdClass`. A falsy payload (`''`, `0`, `false`, `[]`) is returned as set. Code that calls `getPayload()->x` after setting a falsy payload must change. In the JSON, `setPayload([])` now sends `[]`; it was `{}`.
- **`ResponseType`.** `getResponseType()` returns the enum. Compare with `=== ResponseType::Error`; use `->value` for the string. The JSON body still says `"type": "error"`.
- **`bailOut()`** returns `aChainLink` (was `aError`) and takes any `aChainLink&iRenderable`, so you can bail out with `DoneSuccessful` too. A good replacement for `$this->chain_container->clear(); return (new DoneSuccessfull(...))->process();` is `return $this->bailOut(new \Talis\Chain\DoneSuccessful($this->Request, $this->Response));`.
- **`nextLinkInChain()`** on `TalisMain` returns `aChainLink&iRenderable`. It throws `\Talis\Exception\LastLinkNotRenderable` if the last link cannot render (v4 had a `TypeError`).
- **Bad chain entries** throw `\Talis\Exception\InvalidChainEntry` (an entry that is not a callable or an `aChainLink` class, an abstract class, or a missing or non-string link param).
- **Routes.** `DefaultRouter` checks the first three URL segments against `^[A-Za-z0-9_]+$`. A segment with `-`, `.`, `%` and so on is now a 404. The extra key/value segments after them are not checked. The loaded class must extend `aChainLink`, or the route is a 404.
- **Root URI.** `HTTP` and `Rest` strip the root URI only when it is a whole path part: with root `/api`, `/api` and `/api/x/y/z` are stripped, but `/apiary/x/y` is left as is (and ends as a 404). v3 and v4 cut the URI at the first place where the root appears. So an app with root `/api` and addresses like `/api01/x/y/z` worked by accident. Now every route of such an app is a 404: pass the real root, `/api01`. Since 5.1.0 a slash at the end of the root is ignored, and a request outside the root logs an `info` line.
- **Filters.** `AddGetQueryStringOverriding` and `FormPostIntoGetOverride` merge with `array_replace`, so numeric keys and array values are kept. The superglobal still wins.
- **`DefaultValueGet`** keeps a value of `'0'`. Before, it was replaced by the default. Only a missing value or `''` gets the default.
- **`CLIOnly`** passes for any CLI SAPI, not only `./lord_commander`.
- **`registeredInitFunc`** must be a `\Closure` or null. A string or array callable must become a closure, for example `foo(...)`.
- **`Context`** stores falsy values (0, '', false, null).
- **Exception messages** are reworded: `Bad URI [x]`, `Param [x] not found`. Code that matches the old text must change.
- **Hidden exceptions.** With `showExceptions` off, a 500 says `An error has occurred.`. With it on, `TalisErrorStack` in the payload is a list of trace lines.
- **Invalid UTF-8** in a message is scrubbed by `Response::setMessage()`, so the response can still be sent as JSON (5.0.0 did this only for the errors that the doors build). Payloads are not scrubbed: bad bytes in a payload give a 500.
- **JSON errors.** `PayloadToJson200`, `PayloadToString200` and the renderers encode with `JSON_THROW_ON_ERROR`. A payload that cannot be encoded (for example `INF`) throws `\JsonException`, and the door sends a 500. Nothing is sent before the encode, so the 500 is clean.
- **`Code403`** text is `Forbidden` (was `Forbbiden`). `Code200` keeps `Oook`.
- **`Renderers\HTTP`** sends every header (v4 dropped one when merging two lists). Its constructor takes an optional `?\Closure $sendHeader`, for tests.
- **`Request::__unserialize()`** only allows `stdClass` objects in the stored body.
- **Stored requests.** A `Request` that was serialized by v3 or v4 cannot be read by v5: `unserialize()` throws `UnexpectedValueException`. Empty such queues before you release.

### phpstan

The library is typed for phpstan level `max`, so phpstan in your app now checks your chain entries.

- A chain entry has the type alias `ChainEntry`, defined on `\Talis\Chain\ChainContainer`:
  `array{0: class-string<aChainLink>|(callable(Request, Response, array<mixed>): mixed), 1: array<mixed>}`.
- `aFilteredValidatedChainLink::$filters` is `list<array{0: class-string<\Talis\Chain\Filters\aFilter>, 1: array<mixed>}>`.
- `aFilteredValidatedChainLink::$dependencies` is `list<array{0: class-string<\Talis\Chain\Dependencies\aDependency>, 1: array<mixed>}>`.
- `getNextBl()` returns `list<ChainEntry>`.

The native type is still `array`, so your code runs without changes. phpstan will flag a filter entry that is not an `aFilter` class, a dependency entry that is not an `aDependency` class, and an old `@return array` on `getNextBl()`. Write the docblocks like this:

```php
/**
 * @phpstan-import-type ChainEntry from \Talis\Chain\ChainContainer
 */
class ShopItemUpdate extends \Talis\Chain\aFilteredValidatedChainLink
{
    /** @var list<array{0: class-string<\Talis\Chain\Filters\aFilter>, 1: array<mixed>}> */
    protected array $filters = [[\Talis\Chain\Filters\DefaultValueGet::class, ['field' => 'page', 'default' => '1']]];

    /** @var list<array{0: class-string<\Talis\Chain\Dependencies\aDependency>, 1: array<mixed>}> */
    protected array $dependencies = [[\Talis\Chain\Dependencies\GetFieldUInt::class, ['field' => 'id']]];

    /**
     * @return list<ChainEntry>
     */
    #[\Override]
    protected function getNextBl(): array
    {
        return [[\Talis\Chain\DoneSuccessful::class, []]];
    }
}
```

If you leave out the `@var` on `$filters` and `$dependencies`, phpstan uses the parent's type. Other things phpstan may now report:

- `ADependency` written with the wrong case in a docblock.
- `getResponseType()` compared with a string.
- A docblock that still says `bailOut()` returns `aError`.

`cloneResponse()` and `getResponse()` on the result of `TalisMain::nextLinkInChain()` need no `instanceof` check now, because the result is typed `aChainLink&iRenderable`.

### New

- **`\Talis\Doors\SpoolWorker`**: a long-running PHP worker that feeds spool files to the `Daemon` door. It watches `incoming/`, claims each `*.json` file with an atomic `rename()` into `processing/`, and moves it to `done/` or `failed/` (keeping its name). It stops cleanly on SIGTERM/SIGINT after the current file. `runOnce()` handles what is there and returns. Run it under systemd or supervisord. Files left in `processing/` after a crash are not retried; the worker logs a warning at start and you move them by hand. See `demo/doors/daemon/worker.php`.
- **`\Talis\Doors\aDoor`**: the shared base of every door. Every door takes its emitter in the constructor, with the old renderer as the default.
- **`\Talis\Message\ResponseType`**: an enum with `Response`, `Dependency` and `Error`.
- **`Context::get()`, `set()`, `has()`**.
- **`Response::hasStatus()`**.
- **Status classes `Code405`, `Code409` and `Code501`**.
- **`NullLogger` fallback**: `TalisMain::logger()` works without `setLogger()`.
- **Exceptions** `\Talis\Exception\InvalidParam`, `InvalidChainEntry` and `LastLinkNotRenderable`. All Talis exceptions take an optional `?\Throwable $previous`.
- **`HTTP::readInput()`**: override it to feed the request body in tests.
- **A demo app** in `demo/`: one user CRUD resource served through every door. See [demo/README.md](https://github.com/itay-moav/TalisMS/blob/master/demo/README.md).

### Deleted

- The Python daemon listener (`listener.py`, `environment.py`) and `the_devil.php`. Use `SpoolWorker`.
- The root `application/`, `config/` and `doors/` folders and the old `demo/*_client` folders. Their working parts are now the demo app in `demo/`.
- `.github/workflows/phpstan.yml`. CI is now `.github/workflows/ci.yml` (phpstan and tests with 100% line coverage).

### Outdated dependencies found

- `phpunit/phpunit` moved to `^13` (dev dependency only). The whole suite runs on 13 with no changes and no deprecation notices.
- `phpstan/phpstan ^2` and `phpstan/phpstan-phpunit ^2` are up to date.
- `director-moav/zimlogger` was removed from the dev dependencies; Talis no longer needs it.
