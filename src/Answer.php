<?php

declare(strict_types=1);

namespace Noglobe;

/**
 * An answer of the server, filled while it arrives.
 *
 * @internal
 */
final class Answer
{
    public int $status = 0;
    public string $reason = '';
    /** @var array<string, string> the names in lower case */
    public array $headers = [];
    /** Empty if the content went into a stream. */
    public string $body = '';
    /** Why there is no complete answer; null if there is one. */
    public ?string $broken = null;

    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status <= 299;
    }

    /** Takes one line of the head. A new status line starts a new answer. */
    public function addLine(string $line): void
    {
        if (preg_match('~^HTTP/\S+ (\d{3}) ?(.*)~', $line, $m)) {
            $this->status = (int) $m[1];
            $this->reason = trim($m[2]);
            $this->headers = [];
        } elseif (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $name = strtolower($name);
            $before = isset($this->headers[$name]) ? "{$this->headers[$name]}, " : '';
            $this->headers[$name] = $before . trim($value);
        }
    }

    /** The error in an answer that is not a success: JSON, XML or nothing. */
    public function failure(): NoglobeException
    {
        $json = json_decode($this->body, true);
        $code = $json['error'] ?? Xml::text($this->body, 'Code');
        $message = $json['message'] ?? Xml::text($this->body, 'Message');
        $usual = [403 => 'AccessDenied', 404 => 'NotFound', 412 => 'PreconditionFailed'];
        return new NoglobeException(
            $this->status,
            is_string($code) ? $code : $usual[$this->status] ?? 'Unknown',
            is_string($message) ? $message : ($this->reason !== '' ? $this->reason : "status $this->status"),
            $this->headers['x-amz-request-id'] ?? '',
        );
    }
}
