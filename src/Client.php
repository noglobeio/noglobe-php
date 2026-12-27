<?php

declare(strict_types=1);

namespace Noglobe;

/**
 * Files and links, for applications. There is nothing to open or close: each
 * request is signed with the access key.
 *
 * A wrong argument is an \InvalidArgumentException, a refusal of the server a
 * {@see NoglobeException}, and no connection another \RuntimeException.
 */
final class Client
{
    private const DAY = 86_400;
    private const TYPES = [
        'pdf' => 'application/pdf',
        'txt' => 'text/plain; charset=utf-8',
        'csv' => 'text/csv; charset=utf-8',
        'html' => 'text/html; charset=utf-8',
        'json' => 'application/json',
        'xml' => 'application/xml',
        'zip' => 'application/zip',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
        'mp4' => 'video/mp4',
        'mp3' => 'audio/mpeg',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    private readonly Connection $connection;
    private readonly string $publicOrigin;

    /**
     * @param string $endpoint such as https://files.example.com
     * @param ?string $publicEndpoint the address in links, if people reach the server under another one
     * @param ?string $caFile a PEM file with the certificate of a private authority
     */
    public function __construct(
        string $endpoint,
        string $accessKey,
        #[\SensitiveParameter] string $secretKey,
        string $region = 'us-east-1',
        ?string $publicEndpoint = null,
        ?string $caFile = null,
    ) {
        $this->connection = new Connection($endpoint, $accessKey, $secretKey, $region, $caFile);
        $this->publicOrigin = $publicEndpoint === null
            ? $this->connection->origin
            : Connection::origin($publicEndpoint, 'publicEndpoint');
    }

    /**
     * Stores a string or a stream.
     *
     * @param string|resource $data a stream that can seek is sent from its beginning
     * @param ?string $contentType without it, the ending of the key decides
     * @param array<string, string> $metadata
     * @param int|\DateInterval|null $expiresIn seconds to keep the file, 60 to 3650 days; then the server deletes it
     * @param bool $overwrite false: fail with the code PreconditionFailed if the key exists
     * @param ?int $size needed for a stream that cannot seek: its length in bytes
     */
    public function upload(
        string $bucket,
        string $key,
        mixed $data,
        ?string $contentType = null,
        array $metadata = [],
        int|\DateInterval|null $expiresIn = null,
        bool $overwrite = true,
        ?int $size = null,
    ): UploadResult {
        $path = self::path($bucket, $key);
        $headers = ['content-type' => $contentType ?? self::typeOf($key)];
        if (!preg_match('/\A[!-~]([ -~]*[!-~])?\z/', $headers['content-type'])) {
            throw new \InvalidArgumentException('contentType is not plain ASCII text');
        }
        foreach ($metadata as $name => $value) {
            if (!preg_match('/\A[A-Za-z0-9-]+\z/', (string) $name)) {
                throw new \InvalidArgumentException("metadata: \"$name\" is not a name of letters, digits and -");
            }
            if (!is_string($value) || !preg_match('/\A([!-~]([ -~]*[!-~])?)?\z/', $value)) {
                throw new \InvalidArgumentException("metadata: the value of \"$name\" is not plain ASCII text");
            }
            $headers['x-amz-meta-' . strtolower((string) $name)] = $value;
        }
        if ($expiresIn !== null) {
            $headers['x-noglobe-expires-in'] = (string) self::seconds($expiresIn, 60, 3650 * self::DAY);
        }
        if (!$overwrite) {
            $headers['if-none-match'] = '*';
        }
        $body = Body::of($data, $size);
        $answer = $this->connection->send('PUT', $path, headers: $headers, body: $body, repeat: $overwrite);
        return new UploadResult(
            $answer->headers['etag'] ?? '',
            $answer->headers['x-amz-version-id'] ?? null,
            self::time($answer->headers['x-noglobe-expires-at'] ?? null),
        );
    }

    /**
     * Stores a file from the disk; the arguments are those of {@see upload()}.
     *
     * @param array<string, string> $metadata
     */
    public function uploadFile(
        string $bucket,
        string $key,
        string $path,
        ?string $contentType = null,
        array $metadata = [],
        int|\DateInterval|null $expiresIn = null,
        bool $overwrite = true,
    ): UploadResult {
        $file = is_file($path) ? @fopen($path, 'rb') : false;
        if ($file === false) {
            throw new \RuntimeException("cannot read the file $path");
        }
        try {
            return $this->upload($bucket, $key, $file, $contentType, $metadata, $expiresIn, $overwrite, fstat($file)['size']);
        } finally {
            fclose($file);
        }
    }

    /**
     * The content. It has arrived completely when this returns; more than 2 MiB
     * are in a temporary file and not in memory.
     *
     * @return resource a stream at its beginning
     */
    public function download(string $bucket, string $key): mixed
    {
        $stream = fopen('php://temp', 'w+b');
        $this->connection->send('GET', self::path($bucket, $key), into: $stream);
        rewind($stream);
        return $stream;
    }

    /** Writes a file, which appears only when it is complete. */
    public function downloadFile(string $bucket, string $key, string $path): void
    {
        $from = self::path($bucket, $key);
        $part = "$path." . bin2hex(random_bytes(8)) . '.part';
        $file = @fopen($part, 'xb');
        if ($file === false) {
            throw new \RuntimeException("cannot write the file $part");
        }
        $done = false;
        try {
            $this->connection->send('GET', $from, into: $file);
            $done = fsync($file) && fclose($file) && @rename($part, $path);
        } finally {
            if (!$done) {
                is_resource($file) && fclose($file);
                @unlink($part);
            }
        }
        if (!$done) {
            throw new \RuntimeException("cannot write the file $path");
        }
    }

    public function getInfo(string $bucket, string $key): ObjectInfo
    {
        $headers = $this->connection->send('HEAD', self::path($bucket, $key))->headers;
        $metadata = [];
        foreach ($headers as $name => $value) {
            if (str_starts_with($name, 'x-amz-meta-')) {
                $metadata[substr($name, 11)] = $value;
            }
        }
        return new ObjectInfo(
            (int) ($headers['content-length'] ?? 0),
            $headers['content-type'] ?? null,
            $headers['etag'] ?? '',
            new \DateTimeImmutable($headers['last-modified'] ?? '@0'),
            $headers['x-amz-version-id'] ?? null,
            self::time($headers['x-noglobe-expires-at'] ?? null),
            $metadata,
        );
    }

    /** Every failure except 404 is an exception, not false. */
    public function exists(string $bucket, string $key): bool
    {
        try {
            $this->connection->send('HEAD', self::path($bucket, $key));
            return true;
        } catch (NoglobeException $e) {
            return $e->status === 404 ? false : throw $e;
        }
    }

    /** Also succeeds if there is no such file. */
    public function delete(string $bucket, string $key): void
    {
        $this->connection->send('DELETE', self::path($bucket, $key));
    }

    /**
     * Every file whose key begins with the prefix, loaded page by page.
     *
     * @return \Generator<int, ObjectEntry>
     */
    public function list(string $bucket, string $prefix = ''): \Generator
    {
        return $this->entries(self::bucketPath($bucket), $prefix);
    }

    /**
     * A link that opens this file for anybody who has it, without an account.
     *
     * @param int|\DateInterval $expiresIn how long it works, in seconds: 1 second to 366 days
     * @param ?string $downloadAs browsers save the file under this name instead of showing it
     * @param ?\DateTimeInterface $now when the link begins, if not now
     */
    public function createLink(
        string $bucket,
        string $key,
        int|\DateInterval $expiresIn,
        ?string $downloadAs = null,
        ?\DateTimeInterface $now = null,
    ): string {
        $query = [];
        if ($downloadAs !== null) {
            $plain = preg_replace('/[^A-Za-z0-9 ._-]/u', '_', $downloadAs)
                ?? throw new \InvalidArgumentException('downloadAs is not UTF-8');
            $query['response-content-disposition'] =
                "attachment; filename=\"$plain\"; filename*=UTF-8''" . rawurlencode($downloadAs);
        }
        $seconds = self::seconds($expiresIn, 1, 366 * self::DAY);
        $path = self::path($bucket, $key);
        return $this->connection->link($this->publicOrigin, 'GET', $path, $seconds, $query, $now ?? new \DateTimeImmutable());
    }

    /**
     * A link that takes the content with a PUT. Until it ends it can be used
     * again, and then replaces the file.
     *
     * @param int|\DateInterval $expiresIn how long it works, in seconds: 1 second to 7 days
     */
    public function createUploadLink(string $bucket, string $key, int|\DateInterval $expiresIn): string
    {
        $seconds = self::seconds($expiresIn, 1, 7 * self::DAY);
        $path = self::path($bucket, $key);
        return $this->connection->link($this->publicOrigin, 'PUT', $path, $seconds, [], new \DateTimeImmutable());
    }

    /**
     * A signed HTML form for a browser to POST a file straight to a bucket,
     * without the access key reaching the browser. Unlike createUploadLink it
     * carries a POST policy that limits the key prefix, the size and the content
     * type. It is computed without asking the server.
     *
     * @param int|\DateInterval $expiresIn how long it works, in seconds: 1 second to 7 days
     * @return array{url: string, fields: array<string, string>} the form action and its hidden inputs
     */
    public function createUploadForm(
        string $bucket,
        string $keyPrefix = '',
        ?int $maxBytes = null,
        int|\DateInterval $expiresIn = 3600,
        ?string $contentType = null,
        ?\DateTimeInterface $now = null,
    ): array {
        $seconds = self::seconds($expiresIn, 1, 7 * self::DAY);
        $fields = $this->connection->uploadPolicy($bucket, $keyPrefix, $maxBytes, $seconds, $contentType, $now ?? new \DateTimeImmutable());
        return ['url' => $this->publicOrigin . self::bucketPath($bucket), 'fields' => $fields];
    }

    /** @return \Generator<int, ObjectEntry> */
    private function entries(string $path, string $prefix): \Generator
    {
        $query = ['encoding-type' => 'url', 'list-type' => 2, 'max-keys' => 1000, 'prefix' => $prefix];
        do {
            $xml = $this->connection->send('GET', $path, $query)->body;
            foreach (Xml::all($xml, 'Contents') as $entry) {
                yield new ObjectEntry(
                    urldecode((string) Xml::text($entry, 'Key')),
                    (int) Xml::text($entry, 'Size'),
                    (string) Xml::text($entry, 'ETag'),
                    new \DateTimeImmutable((string) Xml::text($entry, 'LastModified')),
                );
            }
            $more = Xml::text($xml, 'IsTruncated') === 'true';
            $query['continuation-token'] = Xml::text($xml, 'NextContinuationToken');
            if ($more && (string) $query['continuation-token'] === '') {
                throw new \RuntimeException('the list is cut off: the server gave no token for the rest');
            }
        } while ($more);
    }

    private static function bucketPath(string $bucket): string
    {
        if (!preg_match('/\A[a-z0-9][a-z0-9.-]+\z/', $bucket)) {
            throw new \InvalidArgumentException('this is not a bucket name');
        }
        return "/$bucket";
    }

    private static function path(string $bucket, string $key): string
    {
        $parts = explode('/', $key);
        if ($key === '') {
            throw new \InvalidArgumentException('the key is empty');
        }
        if (!preg_match('//u', $key)) {
            throw new \InvalidArgumentException('the key is not UTF-8');
        }
        if (in_array('.', $parts, true) || in_array('..', $parts, true)) {
            throw new \InvalidArgumentException('a key cannot have "." or ".." between slashes');
        }
        return self::bucketPath($bucket) . '/' . implode('/', array_map(rawurlencode(...), $parts));
    }

    private static function typeOf(string $key): string
    {
        $ending = preg_match('/\.([A-Za-z0-9]+)\z/', $key, $m) ? strtolower($m[1]) : '';
        return self::TYPES[$ending] ?? 'application/octet-stream';
    }

    private static function seconds(int|\DateInterval $time, int $least, int $most): int
    {
        if ($time instanceof \DateInterval) {
            // Months have no fixed length: count from today, in UTC.
            $now = new \DateTimeImmutable('@' . time());
            $time = $now->add($time)->getTimestamp() - $now->getTimestamp();
        }
        if ($time < $least || $time > $most) {
            throw new \InvalidArgumentException("expiresIn must be $least to $most seconds");
        }
        return $time;
    }

    private static function time(?string $unix): ?\DateTimeImmutable
    {
        return $unix === null || (int) $unix === 0 ? null : new \DateTimeImmutable('@' . (int) $unix);
    }
}
