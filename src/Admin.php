<?php

declare(strict_types=1);

namespace Noglobe;

/**
 * Buckets, users, access keys, policies and the cluster. Answers are arrays
 * with the names of the API, such as $key['access_key_id'].
 */
final class Admin
{
    use Calls;

    private readonly Connection $connection;

    /**
     * @param string $endpoint the address of the console, such as https://console.example.com
     * @param ?string $caFile a PEM file with the certificate of a private authority
     */
    public function __construct(
        string $endpoint,
        string $accessKey,
        #[\SensitiveParameter] string $secretKey,
        string $region = 'us-east-1',
        ?string $caFile = null,
    ) {
        $this->connection = new Connection($endpoint, $accessKey, $secretKey, $region, $caFile);
    }

    /**
     * Any other call of the management API.
     *
     * @param string $path such as /buckets/photos; special characters percent-encoded
     * @param array<string, string|int|float|bool|null> $query null is left out
     * @param ?array<string, mixed> $body
     * @return mixed the answer, null if it is empty
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        #[\SensitiveParameter] ?array $body = null,
    ): mixed {
        if (!preg_match('/\A[A-Z]+\z/', $method) || !preg_match('~\A/[A-Za-z0-9._\~%/-]*\z~', $path)) {
            throw new \InvalidArgumentException('the method must be like GET and the path like /buckets/photos');
        }
        $headers = [];
        $text = '';
        if ($body !== null) {
            $headers['content-type'] = 'application/json';
            $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;
            $text = json_encode($body === [] ? new \stdClass() : $body, $flags);
        }
        $answer = $this->connection->send(
            $method,
            "/_noglobe/v1$path",
            $query,
            $headers,
            $body !== null || in_array($method, ['POST', 'PUT'], true) ? Body::of($text) : null,
            repeat: $method === 'GET',
        );
        if ($answer->body === '') {
            return null;
        }
        try {
            return json_decode($answer->body, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException("the answer of {$this->connection->origin} is not JSON", 0, $e);
        }
    }

    /** For the calls in {@see Calls}: null in the body is left out, too. */
    private function call(string $method, string $path, array $query, #[\SensitiveParameter] ?array $body = null): array
    {
        if ($body !== null) {
            $body = array_filter($body, static fn (mixed $value) => $value !== null);
        }
        return $this->request($method, $path, $query, $body) ?? [];
    }

    private function path(string $template, string ...$names): string
    {
        return preg_replace_callback('/\{\w+\}/', static function (array $place) use (&$names): string {
            $name = array_shift($names);
            if ($name === '') {
                throw new \InvalidArgumentException("the name for $place[0] is empty");
            }
            return rawurlencode($name);
        }, $template);
    }
}
