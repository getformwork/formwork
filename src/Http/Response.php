<?php

namespace Formwork\Http;

use Formwork\Http\Header as HttpHeader;
use Formwork\Http\Utils\Header;
use RuntimeException;

/**
 * Builds an HTTP response with its content, status and headers
 */
class Response implements ResponseInterface
{
    /**
     * Response HTTP headers
     */
    protected readonly ResponseHeaders $headers;

    /**
     * @param string         $content        Response content
     * @param ResponseStatus $responseStatus Response HTTP status
     */
    public function __construct(
        protected string $content,
        protected ResponseStatus $responseStatus = ResponseStatus::OK,
        array $headers = [],
    ) {
        $headers = HttpHeader::fixHeaderNames($headers) + [
            'Content-Type' => Header::make(['text/html', 'charset' => 'utf-8']),
        ];
        $this->headers = new ResponseHeaders($headers);
    }

    public static function __set_state(array $properties): static
    {
        return new static($properties['content'], $properties['status'], $properties['headers']);
    }

    /**
     * Get the response content
     */
    public function content(): string
    {
        return $this->content;
    }

    /**
     * Get the HTTP status
     */
    public function status(): ResponseStatus
    {
        return $this->responseStatus;
    }

    /**
     * Get the HTTP headers
     */
    public function headers(): ResponseHeaders
    {
        return $this->headers;
    }

    /**
     * Prepare the response according to the given HTTP request
     */
    public function prepare(Request $request): static
    {
        if ($request->method()->isCacheable() && $this->responseStatus->type() === ResponseStatusType::Successful) {
            $this->processConditionalRequest($request);
        }

        if ($request->method() === RequestMethod::HEAD || $this->requiresEmptyContent()) {
            $this->content = '';
        }

        if ($this->requiresEmptyContent()) {
            // Disable default MIME type set by PHP
            ini_set('default_mimetype', '');

            $this->headers->remove('Content-Length');
            $this->headers->remove('Content-Type');
        }

        return $this;
    }

    /**
     * Send the HTTP status
     */
    public function sendStatus(): void
    {
        Header::sendStatus($this->responseStatus);
    }

    /**
     * Send the HTTP status and headers
     */
    public function sendHeaders(): void
    {
        $this->sendStatus();

        foreach (headers_list() as $header) {
            [$name, $value] = HttpHeader::split($header, ':');
            if (strcasecmp($name, 'Set-Cookie') === 0) {
                continue;
            }
            if (!$this->headers->has($name)) {
                $this->headers->set($name, $value);
            }
            header_remove($name);
        }

        if (!$this->headers->has('Content-Type')) {
            $this->headers->set('Content-Type', Header::make(['text/html', 'charset' => 'utf-8']));
        } elseif (str_starts_with($contentType = $this->headers->get('Content-Type', ''), 'text/') && !str_contains($contentType, 'charset')) {
            $this->headers->set('Content-Type', Header::make([$contentType, 'charset' => 'utf-8']));
        }

        if (!$this->headers->has('Cache-Control')) {
            $this->headers->set('Cache-Control', 'no-cache, private');
        }

        foreach ($this->headers as $fieldName => $fieldValue) {
            Header::send($fieldName, $fieldValue);
        }
    }

    /**
     * Send the HTTP status and headers and output the content
     *
     * @throws RuntimeException If the headers have already been sent or the content cannot be output
     */
    public function send(): void
    {
        $this->sendHeaders();
        echo $this->content;
        $this->flush();
    }

    public function toArray(): array
    {
        return [
            'content' => $this->content,
            'status'  => $this->responseStatus,
            'headers' => $this->headers->toArray(),
        ];
    }

    public static function fromArray(array $data): static
    {
        return new static($data['content'], $data['status'], $data['headers']);
    }

    /**
     * Clean all the output buffers which were not sent
     */
    public static function cleanOutputBuffers(): void
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
    }

    /**
     * Check if the response requires empty content
     */
    protected function requiresEmptyContent(): bool
    {
        return in_array($this->responseStatus, [ResponseStatus::NoContent, ResponseStatus::NotModified], true);
    }

    /**
     * Process the conditional request headers (`If-None-Match` and `If-Modified-Since`)
     *
     * @since 2.4.0
     */
    protected function processConditionalRequest(Request $request): void
    {
        $notModified = false;

        $requestEtags = HttpHeader::parseETags($request->headers()->get('If-None-Match', ''));

        if ($requestEtags !== []) {
            // If-None-Match takes precedence over If-Modified-Since
            if (($etag = $this->headers->get('ETag')) !== null) {
                if (str_starts_with($etag, 'W/')) {
                    $etag = substr($etag, 2);
                }

                foreach ($requestEtags as $requestEtag) {
                    if (str_starts_with($requestEtag, 'W/')) {
                        $requestEtag = substr($requestEtag, 2);
                    }

                    if ($requestEtag === '*' || $requestEtag === $etag) {
                        $notModified = true;
                        break;
                    }
                }
            }
        } elseif (
            ($requestModified = $request->headers()->get('If-Modified-Since')) !== null
            && ($modified = $this->headers->get('Last-Modified')) !== null
        ) {
            $requestTime = strtotime($requestModified);
            $modifiedTime = strtotime($modified);
            $notModified = $requestTime !== false && $modifiedTime !== false && $requestTime >= $modifiedTime;
        }

        if ($notModified) {
            $this->responseStatus = ResponseStatus::NotModified;
        }
    }

    /**
     * Flush the response content
     */
    protected function flush(): void
    {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } else {
            flush();
        }
    }
}
