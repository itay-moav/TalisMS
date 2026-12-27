<?php

declare(strict_types=1);

namespace Talis\Doors;

use Talis\commons\iEmitter;
use Talis\Message\Response;
use Talis\Message\Status\Code500;
use Talis\TalisMain;

/**
 * Door for web requests. The URI path after the root URI must hold the
 * three route parts, for example /event/repeat/read.
 *
 * Form posts (urlencoded or multipart) give a null body and the data stays
 * in $_POST. Only a JSON object sent as urlencoded, as curl -d does, is
 * decoded. With any other content type a non-empty body must be a JSON
 * object, or the request gets a 400.
 */
class HTTP extends aDoor
{
    /**
     * The request URI after the root URI is removed, query string included.
     */
    protected string $fullUri = '';

    /**
     * The sub folder the door is served from, e.g. '/talisroot' for
     * example.com/talisroot. '' when served from the domain root.
     * Never ends with a slash.
     */
    protected string $rootUri = '';

    /**
     * @param bool $showExceptions put the exception text and stack in 500 responses
     */
    public function __construct(iEmitter $emitter = new \Talis\Message\Renderers\HTTP(), protected readonly bool $showExceptions = false)
    {
        parent::__construct($emitter);
    }

    public function gogogo(string $rootUri): Response
    {
        TalisMain::logger()->debug('Request log starts here');
        $this->rootUri = rtrim($rootUri, '/');
        TalisMain::logger()->debug("Root URI [{$this->rootUri}]");

        $requestParts = $this->getUriFromServer();
        try {
            $body = $this->getRequestBody();
        } catch (\JsonException | \UnexpectedValueException $e) {
            return $this->badInput('Invalid JSON body: ' . $e->getMessage());
        }
        return $this->dispatch($requestParts, $body, $this->fullUri);
    }

    /**
     * Strips the root URI and splits the path. The root is stripped only when
     * it is a whole path part: '/api' strips '/api/x' but not '/apiary/x'.
     * A URI outside the root is used as is.
     *
     * @return list<string>
     */
    protected function getUriFromServer(): array
    {
        $uri = $this->serverValue('REQUEST_URI', '/');
        if ($this->rootUri !== '') {
            if ($this->startsWithRoot($uri)) {
                $uri = substr($uri, strlen($this->rootUri));
            } else {
                // Only info: scanners send such requests all day.
                TalisMain::logger()->info("Request URI [{$uri}] is outside the root URI [{$this->rootUri}]", false);
            }
        }
        $this->fullUri = $uri;
        return $this->uriParts($uri);
    }

    private function startsWithRoot(string $uri): bool
    {
        $root = $this->rootUri;
        return $uri === $root || str_starts_with($uri, $root . '/') || str_starts_with($uri, $root . '?');
    }

    /**
     * @throws \JsonException|\UnexpectedValueException on a body that is not a JSON object
     */
    protected function getRequestBody(): ?\stdClass
    {
        if ($this->isMultipart()) {
            return null;
        }

        $raw = $this->readInput();
        if ($this->isFormContentType()) {
            return $this->jsonSentAsForm($raw);
        }

        TalisMain::logger()->debug('Raw input from client');
        TalisMain::logger()->debug($raw);
        return $this->decodeJsonObject($raw);
    }

    /**
     * Clients such as curl -d send JSON with the urlencoded content type.
     * A real form post is never a JSON object, because { is sent as %7B.
     * Anything that is not a JSON object is left to $_POST.
     */
    private function jsonSentAsForm(string $raw): ?\stdClass
    {
        if (!str_starts_with(ltrim($raw), '{')) {
            return null;
        }
        $decoded = json_decode($raw);
        if (!$decoded instanceof \stdClass) {
            return null;
        }
        TalisMain::logger()->info('JSON body sent with a form content type; the client should send application/json', false);
        return $decoded;
    }

    /**
     * Seam for tests: the raw request body.
     */
    protected function readInput(): string
    {
        return (string) file_get_contents('php://input');
    }

    private function isMultipart(): bool
    {
        return str_starts_with(strtolower($this->serverValue('CONTENT_TYPE', '')), 'multipart/form-data');
    }

    protected function isFormContentType(): bool
    {
        $contentType = strtolower($this->serverValue('CONTENT_TYPE', ''));
        return str_starts_with($contentType, 'application/x-www-form-urlencoded')
            || str_starts_with($contentType, 'multipart/form-data');
    }

    /**
     * $_SERVER[$key] when it is a string, else $default.
     */
    protected function serverValue(string $key, string $default): string
    {
        $value = $_SERVER[$key] ?? null;
        return is_string($value) ? $value : $default;
    }

    /**
     * Hides the exception unless showExceptions is on.
     */
    #[\Override]
    protected function exceptionResponse(\Throwable $e): Response
    {
        if (!$this->showExceptions) {
            return $this->errorResponse(new Code500(), 'An error has occurred.');
        }

        $Response = parent::exceptionResponse($e);
        $stack = array_map(
            static fn (string $line): string => mb_scrub($line, 'UTF-8'),
            explode("\n", $e->getTraceAsString()),
        );
        $Response->setPayload((object) ['TalisErrorStack' => $stack]);
        return $Response;
    }
}
