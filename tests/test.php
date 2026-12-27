<?php

// php tests/test.php, or with a server: node ../test-server.mjs -- php tests/test.php

declare(strict_types=1);

use Noglobe\Admin;
use Noglobe\Client;
use Noglobe\NoglobeException;

spl_autoload_register(static fn (string $c) => require __DIR__ . '/../src/' . substr($c, 8) . '.php');
set_error_handler(static function (int $n, string $m, string $f, int $l): bool {
    // With @ in front, a warning is expected.
    return (error_reporting() & $n) === 0 ? false : throw new ErrorException($m, 0, $n, $f, $l);
});

const DAY = 86_400;
const VECTOR = 'https://files.example.com/statements/2026/m%C3%BC%C5%9Ft%C9%99ri%201.pdf?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Credential=AKIAIOSFODNN7EXAMPLE%2F20260102%2Fus-east-1%2Fs3%2Faws4_request&X-Amz-Date=20260102T030405Z&X-Amz-Expires=2592000&X-Amz-SignedHeaders=host&response-content-disposition=attachment%3B%20filename%3D%22__xar__.pdf%22%3B%20filename%2A%3DUTF-8%27%27%25C3%2587%25C4%25B1xar%25C4%25B1%25C5%259F.pdf&X-Amz-Signature=2a96a70f4aaf81b8a3c3b0c5d7ccce5a92e4a89adb530f809b3f569c6b3af828';

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new Exception('expected ' . substr(var_export($expected, true), 0, 500) . ', got ' . substr(var_export($actual, true), 0, 500));
    }
}

/** @param class-string $class */
function fails(callable $f, string $class = NoglobeException::class, ?int $status = null, ?string $code = null): Throwable
{
    try {
        $f();
    } catch (Throwable $e) {
        if (!$e instanceof $class) {
            throw $e;
        }
        $status === null || same($status, $e->status);
        $code === null || same($code, $e->errorCode);
        return $e;
    }
    throw new Exception('no error');
}

/** A plain HTTP client: status, headers and content. */
function http(string $url, string $method = 'GET', ?string $body = null): array
{
    $c = curl_init($url);
    $headers = [];
    curl_setopt_array($c, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADERFUNCTION => static function ($_, string $line) use (&$headers): int {
            [$name, $value] = explode(':', $line, 2) + [1 => ''];
            $headers[strtolower($name)] = trim($value);
            return strlen($line);
        },
    ] + ($body === null ? [] : [CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => ['Content-Type:']]));
    $text = curl_exec($c);
    return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), $headers, $text];
}

function folder(): string
{
    $dir = sys_get_temp_dir() . '/noglobe-php-' . bin2hex(random_bytes(6));
    mkdir($dir);
    register_shutdown_function(static function () use ($dir): void {
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
    });
    return $dir;
}

// ---- without a server
$example = new Client('https://files.example.com', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');
$at = new DateTimeImmutable('2026-01-02T07:04:05+04:00');
same(VECTOR, $example->createLink('statements', '2026/müştəri 1.pdf', 30 * DAY, downloadAs: 'Çıxarış.pdf', now: $at));
same(VECTOR, $example->createLink('statements', '2026/müştəri 1.pdf', new DateInterval('P30D'), 'Çıxarış.pdf', $at));

$form = $example->createUploadForm('uploads', keyPrefix: 'customer-42/', maxBytes: 1048576, expiresIn: DAY, contentType: 'image/png', now: $at);
same('https://files.example.com/uploads', $form['url']);
same('customer-42/' . '${filename}', $form['fields']['key']);
same('ea030c09f68528e65da521417c7b703e6a972bb0e9c274eccc199316632cb806', $form['fields']['x-amz-signature']);
same(false, str_contains(json_encode($form['fields']), 'EXAMPLEKEY'));
$exampleAdmin = new Admin('https://files.example.com', 'AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY');
foreach ([$example, $exampleAdmin] as $object) {
    ob_start();
    var_dump($object);
    print_r($object);
    var_export($object);
    same(false, str_contains(ob_get_clean() . json_encode($object), 'EXAMPLEKEY'));
    fails(fn () => serialize($object), Exception::class);
}
foreach (['files.example.com', 'ftp://x', 'https://x/path', 'https://u:p@x', 'https://x?q', 'https://x#f', 'https://', 'https://x:0', "https://x\n", ''] as $endpoint) {
    fails(fn () => new Client($endpoint, 'a', 'b'), InvalidArgumentException::class);
    fails(fn () => new Admin($endpoint, 'a', 'b'), InvalidArgumentException::class);
    fails(fn () => new Client('https://x', 'a', 'b', publicEndpoint: $endpoint), InvalidArgumentException::class);
}
fails(fn () => new Client('https://x', '', 'b'), InvalidArgumentException::class);
fails(fn () => new Client('https://x', 'a', ''), InvalidArgumentException::class);
fails(fn () => new Client('https://x', 'a', 'b', caFile: '/none.pem'), InvalidArgumentException::class);
fails(fn () => new Admin('https://x', 'a', 'b', caFile: '/none.pem'), InvalidArgumentException::class);
$public = new Client('http://10.0.0.1:9000', 'a', 'b', publicEndpoint: 'HTTPS://Files.example.com:443/');
same(true, str_starts_with($public->createLink('b1b', 'k', 1), 'https://files.example.com/b1b/k?'));
same(true, str_starts_with((new Client('http://x:9000', 'a', 'b'))->createLink('b1b', 'k', 1), 'http://x:9000/b1b/k?'));
foreach ([
    fn () => $example->createLink('b1b', 'k', 367 * DAY),
    fn () => $example->createLink('b1b', 'k', 0),
    fn () => $example->createLink('b1b', 'k', 60, downloadAs: "\xff"),
    fn () => $example->createUploadLink('b1b', 'k', 8 * DAY),
    fn () => $example->createUploadLink('b1b', 'k', new DateInterval('P8D')),
    fn () => $example->getInfo('b1b', 'a/../b'),
    fn () => $example->getInfo('b1b', './b'),
    fn () => $example->getInfo('b1b', ''),
    fn () => $example->getInfo('b1b', "\xff"),
    fn () => $example->getInfo('B/x', 'k'),
    fn () => $example->list('B/x'),
    fn () => $example->upload('b1b', 'k', 5),
    fn () => $example->upload('b1b', 'k', 'x', expiresIn: 5),
    fn () => $example->upload('b1b', 'k', 'x', expiresIn: 3651 * DAY),
    fn () => $example->upload('b1b', 'k', 'x', contentType: "text/plain\r\nx: y"),
    fn () => $example->upload('b1b', 'k', 'x', metadata: ['a b' => 'x']),
    fn () => $example->upload('b1b', 'k', 'x', metadata: ['a' => "x\n"]),
    fn () => $example->upload('b1b', 'k', 'x', metadata: ['a' => 'ü']),
    fn () => $exampleAdmin->getUser(''),
    fn () => $exampleAdmin->request('GET', '/buckets?x=y'),
] as $wrong) {
    fails($wrong, InvalidArgumentException::class);
}

// ---- a server that fails
/** Starts broken-server.php; returns the process and its port. */
function brokenServer(string ...$arguments): array
{
    $process = proc_open([PHP_BINARY, __DIR__ . '/broken-server.php', ...$arguments], [1 => ['pipe', 'w']], $pipes);
    register_shutdown_function(static fn () => is_resource($process) && proc_terminate($process));
    return [$process, trim(fgets($pipes[1]))];
}

[$process, $port] = brokenServer();
$address = "http://127.0.0.1:$port";
$broken = new Client($address, 'a', 'b');
$dir = folder();
file_put_contents("$dir/data", str_repeat('x', 100_000));
same('ok', stream_get_contents($broken->download('b1b', 'busy-twice')));
same('whole!', stream_get_contents($broken->download('b1b', 'cut-once')));
$e = fails(fn () => $broken->downloadFile('b1b', 'cut', "$dir/cut"), RuntimeException::class);
same(false, $e instanceof NoglobeException);
$e = fails(fn () => $broken->downloadFile('b1b', 'busy', "$dir/busy"), status: 503, code: 'Slow');
same('a <b> &f;', $e->getMessage());
same(['data'], array_values(array_diff(scandir($dir), ['.', '..'])));
fails(fn () => $broken->download('b1b', 'moved'), status: 307);
$broken->uploadFile('b1b', 'put/busy-twice', "$dir/data");
fails(fn () => $broken->upload('b1b', 'once/busy', 'x', overwrite: false), status: 503);
fails(fn () => $broken->upload('b1b', 'pipe/busy', popen('printf abc 2>&-', 'r'), size: 3), status: 503);
(new Admin($address, 'a', 'b'))->createGroup('busy');
fails(fn () => (new Admin($address, 'a', 'b'))->request('GET', '/page'), RuntimeException::class);
fails(fn () => (new Admin($address, 'a', 'b'))->request('POST', '/busy', body: []), status: 503);
$broken->delete('b1b', "a//b c/%2F+'(~\u{1F600}");
same([
    ...array_fill(0, 3, 'GET /b1b/busy-twice 0'),
    ...array_fill(0, 2, 'GET /b1b/cut-once 0'),
    ...array_fill(0, 3, 'GET /b1b/cut 0'),
    ...array_fill(0, 3, 'GET /b1b/busy 0'),
    'GET /b1b/moved 0',
    ...array_fill(0, 3, 'PUT /b1b/put/busy-twice 100000'),
    'PUT /b1b/once/busy 1',
    'PUT /b1b/pipe/busy 3',
    'POST /_noglobe/v1/iam/groups 15',
    'GET /_noglobe/v1/page 0',
    'POST /_noglobe/v1/busy 2',
    'DELETE /b1b/a//b%20c/%252F%2B%27%28~%F0%9F%98%80 0',
], json_decode(file_get_contents("$address/log")));
proc_terminate($process);
proc_close($process);
$started = microtime(true);
$e = fails(fn () => $broken->exists('b1b', 'k'), RuntimeException::class);
same([false, true], [$e instanceof NoglobeException, microtime(true) - $started > 0.35]);

// ---- a private authority
if (extension_loaded('openssl')) {
    file_put_contents("$dir/openssl.cnf", "[req]\ndistinguished_name=n\n[n]\n[v]\nsubjectAltName=IP:127.0.0.1\nbasicConstraints=CA:TRUE\n");
    $config = ['config' => "$dir/openssl.cnf", 'x509_extensions' => 'v', 'digest_alg' => 'sha256', 'private_key_bits' => 2048];
    $private = openssl_pkey_new($config);
    $request = openssl_csr_new(['commonName' => 'noglobe test'], $private, $config);
    openssl_x509_export(openssl_csr_sign($request, null, $private, 1, $config), $certificate);
    openssl_pkey_export($private, $pem, null, $config);
    file_put_contents("$dir/ca.pem", $certificate);
    file_put_contents("$dir/server.pem", $certificate . $pem);
    [$process, $port] = brokenServer("$dir/server.pem");
    $trusting = new Client("https://127.0.0.1:$port", 'a', 'b', caFile: "$dir/ca.pem");
    same('{}', stream_get_contents($trusting->download('b1b', 'k')));
    (new Admin("https://127.0.0.1:$port", 'a', 'b', caFile: "$dir/ca.pem"))->deleteUser('x');
    $e = fails(fn () => (new Client("https://127.0.0.1:$port", 'a', 'b'))->download('b1b', 'k'), RuntimeException::class);
    same([false, true], [$e instanceof NoglobeException, stripos($e->getMessage(), 'certificate') !== false]);
    proc_terminate($process);
    array_map('unlink', ["$dir/openssl.cnf", "$dir/ca.pem", "$dir/server.pem"]);
}

$endpoint = getenv('NOGLOBE_ENDPOINT');
if (!$endpoint) {
    echo 'ok, without a server, PHP ', PHP_VERSION, "\n";
    exit;
}
$accessKey = getenv('NOGLOBE_ACCESS_KEY');
$secretKey = getenv('NOGLOBE_SECRET_KEY');
$admin = new Admin($endpoint, $accessKey, $secretKey);
$client = new Client($endpoint, $accessKey, $secretKey);
$b = 'php-test';
$read = static fn (string $key): string => stream_get_contents($client->download($b, $key));

// ---- files
$admin->createBucket($b);
$odd = "a b/ü+?&%'()*!~.txt";
$up = $client->upload($b, $odd, 'hello', metadata: ['Owner' => 'a b', 'empty' => '', 'spaces' => 'a  b']);
same([true, null], [$up->etag !== '', $up->expiresAt]);
same('hello', $read($odd));
$info = $client->getInfo($b, $odd);
same([5, 'text/plain; charset=utf-8', $up->etag, null], [$info->size, $info->contentType, $info->etag, $info->expiresAt]);
$metadata = $info->metadata;
ksort($metadata);
same(['empty' => '', 'owner' => 'a b', 'spaces' => 'a  b'], $metadata);
same(true, abs($info->lastModified->getTimestamp() - time()) < 60);
fails(fn () => $client->upload($b, $odd, 'again', overwrite: false), status: 412, code: 'PreconditionFailed');
$client->upload($b, 'new', 'x', contentType: 'text/x-own', overwrite: false);
same('text/x-own', $client->getInfo($b, 'new')->contentType);

// ---- browser upload form (POST)
$form = $client->createUploadForm($b, keyPrefix: 'forms/', maxBytes: 1 << 20, contentType: 'text/plain');
$boundary = '----noglobephptest';
$body = '';
foreach ($form['fields'] as $fname => $fvalue) {
    $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$fname\"\r\n\r\n$fvalue\r\n";
}
$body .= "--$boundary\r\nContent-Disposition: form-data; name=\"file\"; filename=\"note.txt\"\r\nContent-Type: text/plain\r\n\r\nphp browser upload\r\n--$boundary--\r\n";
$post = curl_init($form['url']);
curl_setopt_array($post, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ["Content-Type: multipart/form-data; boundary=$boundary"]]);
curl_exec($post);
same(204, curl_getinfo($post, CURLINFO_RESPONSE_CODE));
same('php browser upload', $read('forms/note.txt'));
$client->upload($b, 'empty', '');
same([0, ''], [$client->getInfo($b, 'empty')->size, $read('empty')]);
foreach (['pdf' => 'application/octet-stream', 'a.pdf/b' => 'application/octet-stream', 'b.PDF' => 'application/pdf'] as $name => $type) {
    $client->upload($b, $name, 'x');
    same($type, $client->getInfo($b, $name)->contentType);
}
$large = str_repeat("0123456\n", 3 << 17);
file_put_contents("$dir/in.pdf", $large);
$stream = fopen("$dir/in.pdf", 'rb');
fread($stream, 10); // sent from its beginning all the same
$client->upload($b, 'stream', $stream);
same($large, $read('stream'));
same(true, is_resource($stream));
fclose($stream);
$client->upload($b, 'pipe', popen("cat $dir/in.pdf", 'r'), size: strlen($large));
same($large, $read('pipe'));
fails(fn () => $client->upload($b, 'x', popen('printf xy 2>&-', 'r')), InvalidArgumentException::class);
fails(fn () => $client->upload($b, 'x', popen('printf xy 2>&-', 'r'), size: 3), InvalidArgumentException::class);
fails(fn () => $client->upload($b, 'x', popen('printf xy 2>&-', 'r'), size: 1), InvalidArgumentException::class);
fails(fn () => $client->upload($b, 'x', popen('printf xy 2>&-', 'r'), size: 0), InvalidArgumentException::class);
fails(fn () => $client->upload($b, 'x', 'xy', size: 3), InvalidArgumentException::class);
fails(fn () => $client->upload($b, 'x', fopen("$dir/unread", 'wb')), InvalidArgumentException::class);
unlink("$dir/unread");
same([false, true], [$client->exists($b, 'x'), $client->exists($b, $odd)]);
same(false, $client->exists('no-such-bucket-1', 'x'));
$e = fails(fn () => $client->download($b, 'none'), status: 404, code: 'NoSuchKey');
same([true, 404], [$e->requestId !== '', $e->getCode()]);
fails(fn () => $client->getInfo($b, 'none'), status: 404, code: 'NotFound');
$client->uploadFile($b, 'in.pdf', "$dir/in.pdf");
same('application/pdf', $client->getInfo($b, 'in.pdf')->contentType);
$client->downloadFile($b, 'in.pdf', "$dir/out.pdf");
same($large, file_get_contents("$dir/out.pdf"));
$client->downloadFile($b, 'new', "$dir/out.pdf"); // takes the place of a file
same('x', file_get_contents("$dir/out.pdf"));
fails(fn () => $client->downloadFile($b, 'none', "$dir/none"), status: 404);
fails(fn () => $client->downloadFile($b, 'new', "$dir/none/x"), RuntimeException::class);
fails(fn () => $client->uploadFile($b, 'x', $dir), RuntimeException::class);
fails(fn () => $client->uploadFile($b, 'x', "$dir/none"), RuntimeException::class);
same(['data', 'in.pdf', 'out.pdf'], array_values(array_diff(scandir($dir), ['.', '..'])));

// 64 MiB each way without having them in memory
$f = fopen("$dir/big", 'wb');
for ($i = 0; $i < 64; $i++) {
    fwrite($f, str_repeat(chr($i), 1 << 20));
}
fclose($f);
$before = memory_get_peak_usage();
$client->uploadFile($b, 'big', "$dir/big");
$client->downloadFile($b, 'big', "$dir/big2");
fclose($client->download($b, 'big'));
same(true, memory_get_peak_usage() - $before < 4 << 20);
same(hash_file('sha256', "$dir/big"), hash_file('sha256', "$dir/big2"));

// ---- a file that ends, and links to it
$statement = $client->upload($b, 'statement.pdf', '%PDF-1.7', expiresIn: 90 * DAY);
same(true, abs($statement->expiresAt->getTimestamp() - time() - 90 * DAY) < 60);
same($statement->expiresAt->getTimestamp(), $client->getInfo($b, 'statement.pdf')->expiresAt->getTimestamp());
$hour = $client->upload($b, 'hour', 'x', expiresIn: new DateInterval('PT1H'));
same(true, abs($hour->expiresAt->getTimestamp() - time() - 3600) < 60);
[$status, $headers, $text] = http($client->createLink($b, 'statement.pdf', 60 * DAY, downloadAs: 'Çıxarış.pdf'));
same([200, 'application/pdf', '%PDF-1.7'], [$status, $headers['content-type'], $text]);
same(1, preg_match("/^attachment; filename=\"__xar__\\.pdf\"; filename\\*=UTF-8''%C3%87/", $headers['content-disposition']));
same(200, http($client->createLink($b, $odd, 60))[0]);
same(200, http($client->createUploadLink($b, 'from-browser.txt', 60), 'PUT', 'sent')[0]);
same('sent', $read('from-browser.txt'));
$wrong = new Client($endpoint, $accessKey, 'wrong');
fails(fn () => $wrong->getInfo($b, $odd), status: 403, code: 'AccessDenied');
fails(fn () => $wrong->download($b, $odd), status: 403, code: 'SignatureDoesNotMatch');
fails(fn () => $wrong->exists($b, $odd), status: 403);
same(403, http($wrong->createLink($b, $odd, 60))[0]);

// ---- a list of more than one page
for ($i = 0; $i < 1001; $i++) {
    $client->upload($b, "many/ü+& $i", '');
}
$keys = array_map(static fn ($o) => $o->key, iterator_to_array($client->list($b, 'many/')));
same([1001, 1001, true], [count($keys), count(array_unique($keys)), in_array('many/ü+& 1000', $keys, true)]);
$entry = $client->list($b, 'statement')->current();
same(['statement.pdf', 8, $statement->etag], [$entry->key, $entry->size, $entry->etag]);
same(true, abs($entry->lastModified->getTimestamp() - time()) < 60);
same([], iterator_to_array($client->list($b, 'nothing/')));
$client->delete($b, $odd);
$client->delete($b, $odd);
same(false, $client->exists($b, $odd));

// ---- administration
$policy = static fn (string $action, string $resource): string => json_encode([
    'Version' => '2012-10-17',
    'Statement' => [['Effect' => 'Allow', 'Action' => $action, 'Resource' => $resource]],
]);
$admin->setPolicy('read-php', $policy('s3:GetObject', "arn:aws:s3:::$b/*"));
$admin->createUser('robot', policies: ['read-php']);
$admin->createGroup('team');
$admin->addGroupMember('team', 'robot');
same(['robot'], $admin->getGroup('team')['members']);
same(true, $admin->simulatePolicy('robot', 's3:GetObject', "arn:aws:s3:::$b/x")['allowed']);
$key = $admin->createAccessKey('robot', description: 'php');
$robot = new Client($endpoint, $key['access_key_id'], $key['secret_key']);
same('sent', stream_get_contents($robot->download($b, 'from-browser.txt')));
fails(fn () => $robot->upload($b, 'x', 'x'), status: 403, code: 'AccessDenied');
fails(fn () => (new Admin($endpoint, $key['access_key_id'], $key['secret_key']))->listUsers(), status: 403, code: 'AccessDenied');
$admin->setAccessKeyStatus($key['access_key_id'], 'inactive');
fails(fn () => $robot->download($b, 'from-browser.txt'), status: 403);
$admin->deleteAccessKey($key['access_key_id']);
$admin->removeGroupMember('team', 'robot');
$admin->deleteGroup('team');
$admin->deleteUser('robot');
$admin->deletePolicy('read-php');
$admin->setBucketLifecycle($b, [['id' => 'r', 'enabled' => false, 'prefix' => '', 'expire_days' => 1]]);
same(1, $admin->getBucketLifecycle($b)['rules'][0]['expire_days']);
$admin->setBucketTags($b, ['team' => 'media']);
same(['team' => 'media'], $admin->getBucket($b)['tags']);
$admin->setBucketTags($b, []);
$admin->setObjectTags($b, 'in.pdf', ['a' => 'b']);
$admin->createBucket('php-lock', versioning: true);
foreach ([null, ['mode' => 'GOVERNANCE', 'period' => 30, 'years' => false], null] as $default) {
    $admin->setBucketObjectLock('php-lock', $default);
    same(['default' => $default], $admin->getBucket('php-lock')['object_lock']);
}
$admin->deleteBucket('php-lock');
same(1, count($admin->listObjectVersions($b, 'in.pdf')['versions']));
same(30, $admin->getCluster()['scrub']['days']);
same(1, count($admin->request('GET', '/buckets')['buckets']));
fails(fn () => $admin->deleteBucket($b), status: 409);
do {
    $more = $admin->deleteObjects($b, prefix: 'many/')['more'];
} while ($more);
foreach ($client->list($b) as $file) {
    $client->delete($b, $file->key);
}
$admin->deleteBucket($b);
fails(fn () => $admin->getBucket($b), status: 404);
echo 'ok, PHP ', PHP_VERSION, "\n";
