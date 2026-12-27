<?php

declare(strict_types=1);

namespace Noglobe;

/**
 * Signs and sends requests; what both classes have in common.
 *
 * @internal
 */
final class Connection
{
    private const ATTEMPTS = 3;
    private const CONNECT_SECONDS = 10;
    private const SILENCE_SECONDS = 60;
    private const HASH_OF_NOTHING = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    public readonly string $origin;
    private readonly ?string $caFile;
    private readonly \Closure $signingKey;
    private readonly \CurlHandle $curl;

    public function __construct(
        string $endpoint,
        private readonly string $accessKey,
        #[\SensitiveParameter] string $secretKey,
        private readonly string $region,
        ?string $caFile,
    ) {
        $this->origin = self::origin($endpoint, 'endpoint');
        if ($accessKey === '' || $secretKey === '') {
            throw new \InvalidArgumentException('accessKey and secretKey are needed');
        }
        if (!preg_match('/\A[!-~]+\z/', $accessKey) || !preg_match('/\A[A-Za-z0-9-]+\z/', $region)) {
            throw new \InvalidArgumentException('accessKey or region has a character that cannot be in it');
        }
        if ($caFile !== null && !(is_file($caFile) && is_readable($caFile))) {
            throw new \InvalidArgumentException("cannot read the caFile $caFile");
        }
        $this->caFile = $caFile === null ? null : (string) realpath($caFile);
        // Inside of a closure the secret key does not show up when somebody prints the object.
        $this->signingKey = static function (string $day) use ($secretKey, $region): string {
            $key = "AWS4$secretKey";
            foreach ([$day, $region, 's3', 'aws4_request'] as $part) {
                $key = hash_hmac('sha256', $part, $key, true);
            }
            return $key;
        };
        $this->curl = curl_init();
    }

    /** Checks an address and brings it into the form in which it is signed. */
    public static function origin(string $address, string $name): string
    {
        $pattern = '~\A(https?)://([a-z0-9._-]+|\[[0-9a-f:.]+\])(?::(\d{1,5}))?/?\z~i';
        if (!preg_match($pattern, $address, $m) || (int) ($m[3] ?? 1) < 1 || (int) ($m[3] ?? 1) > 65535) {
            throw new \InvalidArgumentException("$name must be like https://files.example.com");
        }
        $scheme = strtolower($m[1]);
        $port = (int) ($m[3] ?? 0);
        $usual = ['http' => 80, 'https' => 443][$scheme];
        return "$scheme://" . strtolower($m[2]) . ($port === 0 || $port === $usual ? '' : ":$port");
    }

    /**
     * An address that carries its signature.
     *
     * @param array<string, string> $query
     */
    public function link(
        string $origin,
        string $method,
        string $path,
        int $seconds,
        array $query,
        \DateTimeInterface $now,
    ): string {
        $date = gmdate('Ymd\THis\Z', $now->getTimestamp());
        $q = self::query($query + [
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential' => "$this->accessKey/{$this->scope($date)}",
            'X-Amz-Date' => $date,
            'X-Amz-Expires' => $seconds,
            'X-Amz-SignedHeaders' => 'host',
        ]);
        $host = self::host($origin);
        $signature = $this->sign($date, "$method\n$path\n$q\nhost:$host\n\nhost\nUNSIGNED-PAYLOAD");
        return "$origin$path?$q&X-Amz-Signature=$signature";
    }

    /**
     * The signed fields of a browser POST upload form.
     *
     * @return array<string, string>
     */
    public function uploadPolicy(
        string $bucket,
        string $keyPrefix,
        ?int $maxBytes,
        int $seconds,
        ?string $contentType,
        \DateTimeInterface $now,
    ): array {
        $date = gmdate('Ymd\THis\Z', $now->getTimestamp());
        $expiration = gmdate('Y-m-d\TH:i:s\Z', $now->getTimestamp() + $seconds);
        $conditions = [
            ['bucket' => $bucket],
            ['starts-with', '$key', $keyPrefix],
        ];
        if ($maxBytes !== null) {
            $conditions[] = ['content-length-range', 0, $maxBytes];
        }
        if ($contentType !== null) {
            $conditions[] = ['Content-Type' => $contentType];
        }
        $json = json_encode(['expiration' => $expiration, 'conditions' => $conditions], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $policy = base64_encode($json);
        $signature = hash_hmac('sha256', $policy, ($this->signingKey)(substr($date, 0, 8)));
        $fields = [
            'key' => $keyPrefix . '${filename}',
            'x-amz-algorithm' => 'AWS4-HMAC-SHA256',
            'x-amz-credential' => "$this->accessKey/{$this->scope($date)}",
            'x-amz-date' => $date,
            'policy' => $policy,
            'x-amz-signature' => $signature,
        ];
        if ($contentType !== null) {
            $fields['Content-Type'] = $contentType;
        }
        return $fields;
    }

    /**
     * Sends a request, again if that is without harm, and returns the answer if
     * it is a success.
     *
     * @param string $path percent-encoded
     * @param array<string, string|int|float|bool|null> $query null is left out
     * @param array<string, string> $headers the names in lower case
     * @param ?resource $into takes the content of the answer
     * @throws NoglobeException if the server refuses
     * @throws \RuntimeException if there is no answer
     */
    public function send(
        string $method,
        string $path,
        array $query = [],
        array $headers = [],
        ?Body $body = null,
        mixed $into = null,
        bool $repeat = true,
    ): Answer {
        $q = self::query($query);
        $url = $this->origin . $path . ($q === '' ? '' : "?$q");
        $repeat = $repeat && ($body === null || $body->repeatable);
        for ($attempt = 1; ; $attempt++) {
            $signed = $this->signedHeaders($method, $path, $q, $headers, $body->hash ?? self::HASH_OF_NOTHING);
            $answer = $this->exchange($method, $url, $signed, $body, $into, $repeat);
            if ($answer->broken === null && $answer->isSuccess()) {
                return $answer;
            }
            $passing = $answer->broken !== null || in_array($answer->status, [500, 502, 503, 504], true);
            if (!$repeat || !$passing || $attempt === self::ATTEMPTS) {
                throw $answer->broken === null
                    ? $answer->failure()
                    : new \RuntimeException("no complete answer from $this->origin: $answer->broken");
            }
            // About 0.2 s, then about 0.6 s.
            usleep((int) (200_000 * 3 ** ($attempt - 1) * random_int(50, 150) / 100));
        }
    }

    /** @return array{endpoint: string, region: string} */
    public function __debugInfo(): array
    {
        return ['endpoint' => $this->origin, 'region' => $this->region];
    }

    /**
     * One attempt.
     *
     * @param array<string, string> $headers
     * @param ?resource $into
     */
    private function exchange(
        string $method,
        string $url,
        array $headers,
        ?Body $body,
        mixed $into,
        bool $repeat,
    ): Answer {
        $answer = new Answer();
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_PATH_AS_IS => true, // sent exactly as signed
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_SECONDS,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => self::SILENCE_SECONDS,
            // curl itself repeats a request if an old connection turns out to be closed.
            CURLOPT_FRESH_CONNECT => !$repeat,
            CURLOPT_HTTPHEADER => self::headerLines($headers),
            CURLOPT_HEADERFUNCTION => static function ($_, string $line) use ($answer): int {
                $answer->addLine($line);
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($_, string $piece) use ($answer, $into): int {
                if ($into === null || !$answer->isSuccess()) {
                    $answer->body .= $piece;
                } elseif (@fwrite($into, $piece) !== strlen($piece)) {
                    throw new \RuntimeException('the download cannot be written; is the disk full?');
                }
                return strlen($piece);
            },
        ];
        if ($this->caFile !== null) {
            $options[CURLOPT_CAINFO] = $this->caFile;
        }
        if ($method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        } else {
            $options[CURLOPT_CUSTOMREQUEST] = $method;
        }
        if ($body !== null) {
            $body->start();
            $options[CURLOPT_UPLOAD] = true;
            $options[CURLOPT_INFILESIZE] = $body->size;
            $options[CURLOPT_READFUNCTION] = static fn ($_, $__, int $most): string => $body->read($most);
        }
        if ($into !== null) {
            rewind($into);
            ftruncate($into, 0);
        }
        try {
            curl_setopt_array($this->curl, $options);
            $complete = curl_exec($this->curl);
            $error = curl_error($this->curl);
        } finally {
            curl_reset($this->curl); // lets go of the streams and keeps the connection
        }
        // A refusal counts even if the server did not wait for the whole upload.
        if ($complete === false && $answer->status < 300) {
            $answer->broken = $error;
        } elseif ($into !== null && !isset($answer->headers['content-length']) && !isset($answer->headers['transfer-encoding'])) {
            $answer->broken = 'the length of the content is not known';
        }
        return $answer;
    }

    /**
     * @param array<string, string> $headers
     * @return array<string, string> with what the signature needs, and with it
     */
    private function signedHeaders(string $method, string $path, string $query, array $headers, string $hash): array
    {
        $date = gmdate('Ymd\THis\Z');
        $headers['host'] = self::host($this->origin);
        $headers['x-amz-content-sha256'] = $hash;
        $headers['x-amz-date'] = $date;
        ksort($headers, SORT_STRING);
        $names = preg_grep('/^(host|content-type|x-(amz|noglobe)-.*)$/', array_keys($headers));
        $lines = '';
        foreach ($names as $name) {
            // Signed with single spaces, sent as it is.
            $lines .= "$name:" . preg_replace('/ +/', ' ', trim($headers[$name], ' ')) . "\n";
        }
        $names = implode(';', $names);
        $signature = $this->sign($date, "$method\n$path\n$query\n$lines\n$names\n$hash");
        $headers['authorization'] = "AWS4-HMAC-SHA256 Credential=$this->accessKey/{$this->scope($date)}, "
            . "SignedHeaders=$names, Signature=$signature";
        return $headers;
    }

    private function sign(string $date, string $canonical): string
    {
        $text = "AWS4-HMAC-SHA256\n$date\n{$this->scope($date)}\n" . hash('sha256', $canonical);
        return hash_hmac('sha256', $text, ($this->signingKey)(substr($date, 0, 8)));
    }

    private function scope(string $date): string
    {
        return substr($date, 0, 8) . "/$this->region/s3/aws4_request";
    }

    private static function host(string $origin): string
    {
        return explode('://', $origin, 2)[1];
    }

    /**
     * @param array<string, string> $headers
     * @return list<string>
     */
    private static function headerLines(array $headers): array
    {
        $lines = ['Expect:']; // do not wait for "100 Continue"
        foreach ($headers as $name => $value) {
            // "name:" would tell curl to leave the header out.
            $lines[] = $value === '' ? "$name;" : "$name: $value";
        }
        return $lines;
    }

    /** @param array<string, string|int|float|bool|null> $query */
    private static function query(array $query): string
    {
        $pairs = [];
        foreach ($query as $name => $value) {
            if ($value !== null) {
                $text = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
                $pairs[rawurlencode((string) $name)] = rawurlencode($text);
            }
        }
        ksort($pairs, SORT_STRING);
        return implode('&', array_map(static fn ($name, $value) => "$name=$value", array_keys($pairs), $pairs));
    }
}
