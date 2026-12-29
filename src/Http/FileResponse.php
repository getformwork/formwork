<?php

namespace Formwork\Http;

use Formwork\Utils\FileSystem;
use Formwork\Utils\Str;
use LogicException;
use RuntimeException;

/**
 * Sends a file from the filesystem as the HTTP response
 */
class FileResponse extends Response
{
    /**
     * Chunk size for file streaming
     */
    protected const int CHUNK_SIZE = 512 * 1024;

    /**
     * File size in bytes
     */
    protected readonly int $fileSize;

    /**
     * Offset for partial content responses
     */
    protected int $offset = 0;

    /**
     * Length of partial content responses
     */
    protected int $length;

    /**
     * @param bool $download         Whether to download the file instead of displaying it
     * @param bool $autoEtag         Whether to send an `ETag` header obtained from the file
     * @param bool $autoLastModified Whether to send the last modified time of the file
     * @param bool $deleteAfterSend  Whether to delete the file after sending it
     */
    public function __construct(
        protected readonly string $path,
        ResponseStatus $responseStatus = ResponseStatus::OK,
        array $headers = [],
        protected readonly bool $download = false,
        protected readonly bool $autoEtag = false,
        protected readonly bool $autoLastModified = false,
        protected bool $deleteAfterSend = false,
    ) {
        $this->fileSize = FileSystem::fileSize($path);

        $headers = Header::fixHeaderNames($headers) + [
            'Content-Type'        => FileSystem::mimeType($path),
            'Content-Disposition' => $download ? self::attachmentDisposition(basename($path)) : 'inline',
            'Content-Length'      => (string) $this->fileSize,
        ];

        parent::__construct('', $responseStatus, $headers);
    }

    public function send(): void
    {
        if (PHP_SAPI !== 'cli') {
            $this->cleanOutputBuffers();
        }

        $this->sendHeaders();

        $length = $this->length ?? $this->fileSize;

        if ($length === 0) {
            $this->flush();
            return;
        }

        $file = fopen($this->path, 'r');

        if ($file === false) {
            throw new RuntimeException(sprintf('Unable to open file: %s', $this->path));
        }

        $output = fopen('php://output', 'w');

        if ($output === false) {
            fclose($file);
            throw new RuntimeException('Unable to open output stream');
        }

        try {
            ignore_user_abort(true);

            if ($this->offset > 0) {
                fseek($file, $this->offset);
            }

            while ($length > 0 && !feof($file)) {
                $read = fread($file, min(self::CHUNK_SIZE, $length));

                if ($read === false) {
                    break;
                }

                $written = fwrite($output, $read);

                if (connection_aborted() || $written === false) {
                    break;
                }

                $length -= $written;
            }
        } finally {
            fclose($file);
            fclose($output);
        }

        $this->flush();
    }

    public function prepare(Request $request): static
    {
        if ($this->autoEtag && !$this->headers->has('ETag')) {
            $this->headers->set('ETag', 'W/' . Str::wrap(hash('sha256', $this->path . ':' . FileSystem::lastModifiedTime($this->path)), '"'));
        }

        if ($this->autoLastModified && !$this->headers->has('Last-Modified')) {
            $this->headers->set('Last-Modified', gmdate('D, d M Y H:i:s T', FileSystem::lastModifiedTime($this->path)));
        }

        parent::prepare($request);

        if ($this->requiresEmptyContent()) {
            $this->length = 0;
            return $this;
        }

        if (!$this->headers->has('Accept-Ranges') && in_array($request->method(), [RequestMethod::HEAD, RequestMethod::GET], true)) {
            $this->headers->set('Accept-Ranges', 'bytes');
        }

        if ($request->method() === RequestMethod::GET && preg_match('/^bytes=(\d+)?-(\d+)?$/', $request->headers()->get('Range', ''), $matches, PREG_UNMATCHED_AS_NULL)) {
            [, $start, $end] = $matches;

            // RFC 7233: ignore invalid "bytes=-"
            if ($start === null && $end === null) {
                return $this;
            }

            if ($start === null) {
                $start = max(0, $this->fileSize - (int) $end);
                $end = $this->fileSize - 1;
            } elseif ($end === null || $end > $this->fileSize - 1) {
                $end = $this->fileSize - 1;
            }

            $this->offset = (int) $start;

            if ($start > $end) {
                $this->length = 0;
                $this->responseStatus = ResponseStatus::RangeNotSatisfiable;
                $this->headers->set('Content-Range', sprintf('bytes */%s', $this->fileSize));
                $this->headers->set('Content-Length', '0');
            } else {
                $this->length = (int) ($end - $start + 1);
                $this->responseStatus = ResponseStatus::PartialContent;
                $this->headers->set('Content-Range', sprintf('bytes %s-%s/%s', $start, $end, $this->fileSize));
                $this->headers->set('Content-Length', sprintf('%s', $this->length));
            }
        }

        if ($request->method() === RequestMethod::HEAD) {
            $this->length = 0;
            $this->deleteAfterSend = false;
        }

        return $this;
    }

    /**
     * Set the filename for the download
     *
     * @throws LogicException If the response is not a download response
     *
     * @since 2.4.0
     */
    public function setFilename(string $filename): static
    {
        if (!$this->download) {
            throw new LogicException('Cannot set filename for inline file response');
        }
        $this->headers->set('Content-Disposition', self::attachmentDisposition($filename));
        return $this;
    }

    /**
     * Make the `Content-Disposition` header value to download a file with the given name
     */
    protected static function attachmentDisposition(string $filename): string
    {
        // The name is quoted with only printable ASCII characters, and is also given encoded as UTF-8 when it has other characters (RFC 6266)
        $fallback = preg_replace('/[^\x20-\x7E]/u', '_', $filename, -1, $replacements)
            ?? preg_replace('/[^\x20-\x7E]/', '_', $filename, -1, $replacements);
        $fallback = addcslashes((string) $fallback, '"\\');

        $disposition = "attachment; filename=\"{$fallback}\"";

        if ($replacements > 0) {
            $encoded = rawurlencode($filename);
            $disposition .= "; filename*=UTF-8''{$encoded}";
        }

        return $disposition;
    }

    protected function flush(): void
    {
        parent::flush();

        if ($this->deleteAfterSend) {
            FileSystem::deleteFile($this->path);
        }
    }
}
