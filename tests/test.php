<?php

// php tests/test.php: needs a fresh test instance whose root user has no
// second factor yet, in NOGLOBE_TEST_ADDRESS and NOGLOBE_TEST_PASSWORD.

declare(strict_types=1);

use Noglobe\Client;
use Noglobe\NoglobeException;

spl_autoload_register(static fn (string $c) => require __DIR__ . '/../src/' . substr($c, 8) . '.php');
set_error_handler(static fn (int $n, string $m, string $f, int $l) => throw new ErrorException($m, 0, $n, $f, $l));

function check(bool $ok, string $what): void
{
    $ok || throw new Exception("failed: $what");
}

function fails(callable $f): NoglobeException
{
    try {
        $f();
    } catch (NoglobeException $e) {
        return $e;
    }
    throw new Exception('no error');
}

check(Client::totp('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 59) === '287082', 'RFC 6238');
$address = getenv('NOGLOBE_TEST_ADDRESS');
$password = getenv('NOGLOBE_TEST_PASSWORD');
$c = new Client($address);
check(fails(fn () => $c->login('root', 'wrong password'))->status === 401, 'wrong password');
check($c->login('root', $password)['status'] === 'mfa_enrollment_required', 'enrollment');
$e = $c->startMfaEnrollment();
$done = $c->finishMfaEnrollment($e['enrollment_token'], Client::totp($e['secret']));

$b = 'php-test';
$k = 'a b/ü?.txt';
$c->createBucket($b, versioning: true);
$c->putObject($b, 'one', $k);
check(fails(fn () => $c->putObject($b, 'two', $k))->error === 'ObjectExists', 'overwriting asks');
$file = tmpfile();
fwrite($file, 'two');
rewind($file);
$c->putObject($b, $file, $k, overwrite: true);
check(stream_get_contents($c->getObject($b, $k)) === 'two', 'content');
$id = $c->beginUpload($b, 'large')['id'];
$pieces = [str_repeat('1', 5 << 20), str_repeat('2', 100)];
$parts = [];
foreach ($pieces as $n => $p) {
    $parts[] = ['part' => $n + 1, 'etag' => $c->uploadPart($b, $p, 'large', $id, $n + 1)['etag']];
}
$c->completeUpload($b, 'large', $id, $parts);
check(stream_get_contents($c->getObject($b, 'large')) === implode('', $pieces), 'upload in parts');
check(count($c->listObjectVersions($b, $k)['versions']) === 2, 'versions');
check(file_get_contents($address . $c->createLink($b, $k, 600, false)['address']) === 'two', 'link');
$c->setPublic($b, $k, true);
check(count($c->getSharing($b)['public']) === 1, 'public');
$c->putObjectTags($b, $k, ['a' => 'b']);
check($c->getObjectDetails($b, $k)['tags'] === ['a' => 'b'], 'tags');
$c->putObjectTags($b, $k, []);
$c->putBucketLifecycle($b, [['id' => 'r', 'enabled' => true, 'prefix' => '', 'expire_days' => 3]]);
check($c->getBucketLifecycle($b)['rules'][0]['expire_days'] === 3, 'lifecycle');
$c->createUser('robot');
$key = $c->createKey('root', description: 'php');
check($c->s3Options($key)['credentials']['secret'] === $key['secret_key'], 'settings');
$c->deleteKey($key['access_key_id']);
$c->deleteUser('robot');
$c->logout();
check(fails(fn () => $c->listBuckets())->status === 401, 'signed out');
$c->login('root', $password, recoveryCode: $done['recovery_codes'][0]);
echo 'ok, PHP ', PHP_VERSION, "\n";
