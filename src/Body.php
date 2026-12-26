<?php

declare(strict_types=1);

namespace Noglobe;

/**
 * What a request sends: a string or a stream, read piece by piece.
 *
 * @internal
 */
final class Body
{
    private int $sent = 0;

    /** @param string|resource $data */
    private function __construct(
        private readonly mixed $data,
        public readonly int $size,
        public readonly string $hash,
        public readonly bool $repeatable,
    ) {
    }

    /**
     * A stream that can seek is read twice, from its beginning: for the digest
     * and to send it. Another one is read once and needs its size.
     *
     * @param string|resource $data
     */
    public static function of(#[\SensitiveParameter] mixed $data, ?int $size = null): self
    {
        if (is_string($data)) {
            $length = strlen($data);
            $hash = hash('sha256', $data);
        } elseif (!is_resource($data) || get_resource_type($data) !== 'stream') {
            throw new \InvalidArgumentException('the data must be a string or an open stream');
        } elseif (strpbrk(stream_get_meta_data($data)['mode'], 'r+') === false) {
            throw new \InvalidArgumentException('the stream is not open for reading');
        } elseif (!stream_get_meta_data($data)['seekable']) {
            if ($size === null || $size < 0) {
                throw new \InvalidArgumentException('a stream that cannot seek needs its size');
            }
            return new self($data, $size, 'UNSIGNED-PAYLOAD', false);
        } else {
            rewind($data);
            $context = hash_init('sha256');
            $length = hash_update_stream($context, $data);
            $hash = hash_final($context);
        }
        if ($size !== null && $size !== $length) {
            throw new \InvalidArgumentException("the data has $length bytes and not $size");
        }
        return new self($data, $length, $hash, true);
    }

    /** Back to the beginning, before each attempt. */
    public function start(): void
    {
        $this->sent = 0;
        if ($this->repeatable && !is_string($this->data)) {
            rewind($this->data);
        }
        $this->checkEnd();
    }

    /** The next piece, for curl; empty at the end. */
    public function read(int $most): string
    {
        $most = min($most, $this->size - $this->sent);
        if ($most === 0) {
            return '';
        }
        $piece = is_string($this->data) ? substr($this->data, $this->sent, $most) : $this->next($most);
        if ($piece === '') {
            throw new \InvalidArgumentException('the stream is shorter than its size');
        }
        $this->sent += strlen($piece);
        $this->checkEnd();
        return $piece;
    }

    /** Before the last piece is sent: is there more than was said? The digest finds it otherwise. */
    private function checkEnd(): void
    {
        if (!$this->repeatable && $this->sent === $this->size && $this->next(1) !== '') {
            throw new \InvalidArgumentException('the stream is longer than its size');
        }
    }

    private function next(int $most): string
    {
        // An empty piece is not always the end, for example with TLS.
        while (($piece = fread($this->data, $most)) === '' && !feof($this->data)) {
            if (stream_get_meta_data($this->data)['timed_out']) {
                throw new \RuntimeException('the stream to send gave no data in time');
            }
            usleep(1000);
        }
        return (string) $piece;
    }
}
