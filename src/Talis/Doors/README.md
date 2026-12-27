# Doors

A door is the entry point of a request. It reads one kind of input
(a web request, CLI arguments, a queued message), turns it into request
parts, a body and a URI, runs the chain through `TalisMain`, and sends
the result out through an emitter.

Every door extends `aDoor`, which holds the shared logic:

- `dispatch()` runs the chain and renders the last link. It returns the
  `Response` that was sent. It never ends the process.
- A missing or bad request param (`ParamNotFound`, `InvalidParam`) thrown
  from the chain becomes a 400 error response. The exception is logged
  once, with `warning()` and its trace.
- Any other exception is logged with `fatal()` and becomes a 500 error
  response.
- A last link that sends a `Response` without a status is a bug in the
  chain. The door logs one `error()` with the class of the link and sends a
  500 error response. With the `Log` emitter (the Daemon default) that line
  is `info()`, because the emitter already logs the response as `fatal()`.
  A link that writes its own output is left alone.
- Bad input (bad JSON, bad base64, no url) gets a 400 error response and
  the chain is not run.
- A `render()` that throws must not have sent headers or output first, so
  the door can still send the 500.

## Emitter injection

Every door takes the emitter as its first constructor argument. The
default is the renderer the door always used:

| Door        | Default emitter                         |
|-------------|-----------------------------------------|
| HTTP, Rest  | `\Talis\Message\Renderers\HTTP`         |
| Cli         | `\Talis\Message\Renderers\Cli`          |
| CliEmbedded | `\Talis\Message\Renderers\Cli`          |
| Daemon      | `\Talis\Message\Renderers\Log`          |

Pass your own `iEmitter` to send the output somewhere else, or to keep it
quiet and read the returned `Response`.

## HTTP

```php
(new \Talis\Doors\HTTP())->gogogo('/talisroot');
```

The argument is the folder the door is served from (`''` for the domain
root). A slash at its end is ignored. It is cut from the start of the
request URI when it is a whole path part: `/api` is cut from `/api/x`, not
from `/api01/x`. A URI outside the root is used as is, which usually ends
as a 404, and an `info` log line says so. The path must hold the three route parts,
for example `/event/repeat/read`.

`new HTTP($emitter, showExceptions: true)` puts the exception text and
stack (`payload.TalisErrorStack`) into 500 responses. Keep it off in
production; the default message is `An error has occurred.`

## Rest

Same as HTTP, but the URI holds only two route parts and the HTTP method
gives the third: POST = create, GET = read, PUT = update,
PATCH = partialupdate, DELETE = delete, HEAD = head, OPTIONS = options.
Any other method is read.

## Form bodies (HTTP and Rest)

The Content-Type decides how the body is read:

| Content-Type | Body | Request body |
|---|---|---|
| `multipart/form-data` | anything | empty; the input is not read |
| `application/x-www-form-urlencoded` | a JSON object | the object, and one `info` log line |
| `application/x-www-form-urlencoded` | anything else | empty, never a 400 |
| any other, or none | a JSON object, or nothing | the object, or empty |
| any other, or none | anything else | none; the door answers with a 400 |

Form data stays in `$_POST` (see the `FormPostIntoGetOverride` filter).
A JSON object with the urlencoded type is what `curl -d '{"a":1}'` sends.
Clients should send `application/json`.

## Cli

```php
exit((new \Talis\Doors\Cli())->gogogo($url, $rawBody, $isBase64));
```

`$rawBody` is a JSON object, or the base64 of one when `$isBase64` is
true. `gogogo()` returns an exit code and does not call `exit()`:

- `Cli::EXIT_OK` (0): the final response is a normal response.
- `Cli::EXIT_ERROR` (1): an error or dependency response, bad input (400)
  or an exception (500).

## CliEmbedded

For calling Talis from inside other PHP code. The caller builds the body:

```php
$Response = (new \Talis\Doors\CliEmbedded($emitter))->gogogo('/a/b/c', $body);
```

## Daemon

Takes the raw JSON of one queued message (no base64):

```json
{"url": "/event/repeat/create", "params": {"id": 5}}
```

`url` picks the route. The rest of the object, without `url`, is the
Request body. An empty message, bad JSON or a missing url gives a 400.
`gogogo()` returns the `Response`, so the caller can tell success from
failure.

## SpoolWorker

A long-running worker that feeds spool files to the Daemon door:

```php
(new \Talis\Doors\SpoolWorker('/var/spool/myapp'))->run();      // loop
(new \Talis\Doors\SpoolWorker('/var/spool/myapp'))->runOnce();  // one pass
```

It uses four folders under the spool folder, created when missing:

- `incoming/`: producers drop `*.json` files here. Write `x.json.tmp`
  first and rename it to `x.json`; only `*.json` is picked up, so a
  half-written file is never read.
- `processing/`: a file is claimed by moving it here with `rename()`.
  This is atomic on one filesystem, so many workers can share a spool.
- `done/`: the final response type was a normal response.
- `failed/`: an error or dependency response, bad JSON, an unreadable
  file or an exception.

Files are taken in name order and keep their name in `done/` and
`failed/`. `run()` sleeps `idleSleepMs` (default 1000) only after a pass
with no work. SIGTERM and SIGINT (with pcntl) finish the current file and
then stop the loop. `run()` does no daemonizing; run it under systemd or
supervisord. If `processing/` holds files when `run()` starts, an earlier
run died mid-file: a warning is logged and the files are left for you to
check and move by hand.
