<?php

declare(strict_types=1);

namespace Noglobe;

/** The server refused a request. */
final class NoglobeException extends \RuntimeException
{
    /**
     * @param int $status the HTTP status, also what getCode() returns
     * @param string $errorCode stable, for example NoSuchKey or AccessDenied
     * @param string $requestId finds the request in the server's log
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly string $requestId = '',
    ) {
        parent::__construct($message, $status);
    }
}
