<?php

declare(strict_types=1);

namespace Noglobe;

/**
 * Client for the management API of noglobe. For objects, use the AWS SDK for
 * PHP with the settings from {@see Client::s3Options()}.
 */
final class Client
{
    use Calls;

    private readonly string $origin;
    private readonly \CurlHandle $curl;
    private string $cookie = '';
    private string $csrf = '';

    /**
     * @param string $address for example https://storage.example.com
     * @param ?string $caFile a certificate authority of your own (PEM)
     * @param int $timeout seconds without any data until a call fails; large
     *     uploads and downloads may take longer in total
     */
    public function __construct(string $address, private readonly ?string $caFile = null, private readonly int $timeout = 60)
    {
        $u = parse_url($address);
        $scheme = strtolower($u['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || ($u['host'] ?? '') === '' || isset($u['user'])) {
            throw new \InvalidArgumentException('the address must look like https://storage.example.com');
        }
        $this->origin = "$scheme://{$u['host']}" . (isset($u['port']) ? ":{$u['port']}" : '');
        $this->curl = curl_init();
    }

    /** Sign in. An account with a second factor needs one of the last three. */
    public function login(
        string $user,
        #[\SensitiveParameter] string $password,
        #[\SensitiveParameter] ?string $totpSecret = null,
        ?string $code = null,
        #[\SensitiveParameter] ?string $recoveryCode = null,
    ): array {
        $s = $this->call('POST', '/auth/login', [], ['user' => $user, 'password' => $password]);
        if ($s['status'] !== 'mfa_required') {
            return $s;
        }
        if ($totpSecret !== null) {
            $code = self::totp($totpSecret);
        }
        if ($code === null && $recoveryCode === null) {
            throw new NoglobeException(401, 'MfaRequired', 'this account needs a second factor');
        }
        return $this->call('POST', '/auth/mfa', [], $code !== null ? ['code' => $code] : ['recovery_code' => $recoveryCode]);
    }

    /** End the session. */
    public function logout(): void
    {
        $this->call('POST', '/auth/logout', [], []);
        $this->cookie = $this->csrf = '';
    }

    /** Arguments for `new Aws\S3\S3Client(...)` with this access key. */
    public function s3Options(#[\SensitiveParameter] array $key, string $region = 'us-east-1'): array
    {
        return [
            'version' => 'latest',
            'region' => $region,
            'endpoint' => $this->origin,
            'use_path_style_endpoint' => true,
            'credentials' => ['key' => $key['access_key_id'], 'secret' => $key['secret_key']],
        ];
    }

    /** The code of a TOTP secret in base32, now or at a Unix time. */
    public static function totp(#[\SensitiveParameter] string $secret, ?int $at = null): string
    {
        $key = '';
        $bits = $have = 0;
        foreach (str_split(strtoupper(str_replace([' ', '-', '='], '', $secret))) as $c) {
            $v = $c === '' ? false : strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $c);
            if ($v === false) {
                throw new \InvalidArgumentException('the TOTP secret is not base32');
            }
            $bits = ($bits << 5 | $v) & 0xfff;
            $have += 5;
            if ($have >= 8) {
                $have -= 8;
                $key .= chr($bits >> $have & 0xff);
            }
        }
        $h = hash_hmac('sha1', pack('J', intdiv($at ?? time(), 30)), $key, true);
        $n = unpack('N', $h, ord($h[19]) & 15)[1] & 0x7fffffff;
        return sprintf('%06d', $n % 1_000_000);
    }

    private function path(string $template, string ...$values): string
    {
        foreach ($values as $v) {
            if ($v === '') {
                throw new \InvalidArgumentException("empty name in $template");
            }
            $from = strpos($template, '{');
            // Also escapes braces, so that a value is never taken for a place in the path.
            $template = substr($template, 0, $from) . rawurlencode($v) . substr($template, strpos($template, '}') + 1);
        }
        return $template;
    }

    /**
     * What is null in $query and $body is left out.
     *
     * @param ?array $body null for none; an empty one is sent as {}
     * @param string|resource|null $data
     * @param bool $raw return the answer as a stream instead of decoding it
     */
    private function call(string $method, string $path, array $query = [], ?array $body = null, mixed $data = null, bool $raw = false): mixed
    {
        $query = array_filter($query, static fn ($v) => $v !== null);
        $query = array_map(static fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string) $v, $query);
        $url = "$this->origin/_noglobe/v1$path" . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');

        // An upload must not wait for "100 Continue".
        $headers = ["Origin: $this->origin", 'Expect:'];
        if ($this->cookie !== '') {
            $headers[] = "Cookie: $this->cookie";
        }
        if ($this->csrf !== '' && $method !== 'GET') {
            $headers[] = "X-CSRF-Token: $this->csrf";
        }
        // Up to 2 MiB in memory, more in a temporary file.
        $answer = fopen('php://temp', 'w+b');
        $cookie = null;
        $options = [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_FILE => $answer,
            CURLOPT_HEADERFUNCTION => static function ($_, string $line) use (&$cookie): int {
                if (stripos($line, 'set-cookie:') === 0) {
                    $cookie = trim(explode(';', substr($line, 11), 2)[0]);
                }
                return strlen($line);
            },
            // The API never redirects; following one could give away the session.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CONNECTTIMEOUT => min(10, $this->timeout),
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => $this->timeout,
        ];
        if ($this->caFile !== null) {
            $options[CURLOPT_CAINFO] = $this->caFile;
        }
        if ($body !== null) {
            $given = (object) array_filter($body, static fn ($v) => $v !== null);
            $options[CURLOPT_POSTFIELDS] = json_encode($given, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
            $headers[] = 'Content-Type: application/json';
        } elseif (is_string($data)) {
            $options[CURLOPT_POSTFIELDS] = $data;
            $headers[] = 'Content-Type: application/octet-stream';
        } elseif ($data !== null) {
            $options += [
                CURLOPT_UPLOAD => true,
                CURLOPT_INFILE => $data,
                CURLOPT_INFILESIZE => self::remaining($data),
                // curl cannot start again with a stream if an old connection turns out to be closed.
                CURLOPT_FRESH_CONNECT => true,
            ];
            $headers[] = 'Content-Type: application/octet-stream';
        }
        $options[CURLOPT_HTTPHEADER] = $headers;

        curl_reset($this->curl); // keeps the connection
        curl_setopt_array($this->curl, $options);
        $sent = curl_exec($this->curl);
        $status = (int) curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($this->curl);
        curl_reset($this->curl); // lets go of the streams
        if ($sent === false) {
            throw new NoglobeException(0, 'ConnectionFailed', $error);
        }
        if ($cookie !== null) {
            $this->cookie = $cookie;
        }
        rewind($answer);
        if ($status < 200 || $status > 299) {
            $text = stream_get_contents($answer, 1 << 16);
            $e = json_decode($text, true);
            throw new NoglobeException(
                $status,
                is_string($e['error'] ?? null) ? $e['error'] : 'Unknown',
                is_string($e['message'] ?? null) ? $e['message'] : substr($text, 0, 200),
            );
        }
        if ($raw) {
            return $answer;
        }
        $text = stream_get_contents($answer);
        if ($text === '') {
            return [];
        }
        $result = json_decode($text, true);
        if (!is_array($result)) {
            throw new NoglobeException($status, 'Unknown', 'the answer is not JSON');
        }
        if (is_string($result['csrf_token'] ?? null)) {
            $this->csrf = $result['csrf_token'];
        }
        return $result;
    }

    private static function remaining(mixed $data): int
    {
        if (!is_resource($data)) {
            throw new \InvalidArgumentException('the data must be a string or a stream');
        }
        $size = fstat($data)['size'] ?? null;
        if (!stream_get_meta_data($data)['seekable'] || $size === null) {
            throw new \InvalidArgumentException('the server needs to know the length; use a string or an open file');
        }
        return $size - ftell($data);
    }
}
