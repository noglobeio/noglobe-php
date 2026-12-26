# noglobe for PHP

[![Version](https://img.shields.io/packagist/v/noglobe/client)](https://packagist.org/packages/noglobe/client)
[![Licence](https://img.shields.io/packagist/l/noglobe/client)](https://github.com/noglobeio/noglobe-php/blob/main/LICENSE)

[noglobe](https://noglobe.io) is open-source object storage for your own servers, with an
S3-compatible API and a web console. With this library a PHP application stores files, gives people
links to them that end by themselves, and administers the storage.

## Install

```sh
composer require noglobe/client
```

PHP 8.1 or newer with the extensions `curl` and `json`. No other dependencies.

## Send a file to a customer

This program stores a statement for 90 days and prints a link that works for 30:

```php
<?php
require 'vendor/autoload.php';

use Noglobe\Client;

const DAY = 86_400; // seconds

$storage = new Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);

$key = '2026/12/customer-1842.pdf';
$storage->uploadFile('statements', $key, 'statement.pdf', expiresIn: 90 * DAY);

$link = $storage->createLink('statements', $key, 30 * DAY,
    downloadAs: 'Statement December 2026.pdf');

echo $link, "\n"; // put it into the mail
```

The customer opens the link without an account or a password. The bucket stays private: the link opens
only this file. After 30 days the link ends, after 90 days the server deletes the file.

**Whoever has the link can open the file**, so send it only to the customer. To end it early, delete the
file. The key of the file and the name in `downloadAs` can be read in the link, so keep personal data out
of them.

With Laravel, a queue and a mail:
[Send a file to a customer](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Send-a-file-to-a-customer.md).

### The access key

In the console of your server open **Buckets**, make a private bucket `statements`, and choose **Connect an
application**. This makes a key that works for this bucket only, with this policy:

```json
{
  "Version": "2012-10-17",
  "Statement": [{
    "Effect": "Allow",
    "Action": ["s3:PutObject", "s3:GetObject"],
    "Resource": "arn:aws:s3:::statements/*"
  }]
}
```

Add `s3:DeleteObject` for the same resource to delete files, and `s3:ListBucket` for
`arn:aws:s3:::statements` to list them. Keep the secret key on the server, never in a web page.

## Files

The examples from here on go on with the program above.

```php
// Store text or bytes. The ending of the key decides the content type.
$storage->upload('statements', 'notes/hello.txt', "Hello!\n");

// Store from an open stream, with metadata, and only if the key is free.
$file = fopen('statement.pdf', 'rb');
$storage->upload('statements', 'archive/1842.pdf', $file,
    metadata: ['Customer' => '1842'], overwrite: false);
fclose($file);

// Read: as a stream, or into a file that appears only when it is complete.
echo stream_get_contents($storage->download('statements', 'notes/hello.txt'));
$storage->downloadFile('statements', $key, '/tmp/copy.pdf');

// Look.
$info = $storage->getInfo('statements', $key);
echo "$info->size bytes, $info->contentType, ends {$info->expiresAt?->format('Y-m-d')}\n";

// Go through all files under a prefix.
foreach ($storage->list('statements', '2026/12/') as $entry) {
    echo $entry->key, ' ', $entry->size, "\n";
}

// Delete. This also succeeds if there is nothing.
$storage->delete('statements', 'notes/hello.txt');
```

| Method | Does | Returns |
|---|---|---|
| `upload($bucket, $key, $data, ...)` | stores a string or a stream | `UploadResult`: `etag`, `versionId`, `expiresAt` |
| `uploadFile($bucket, $key, $path, ...)` | stores a file from the disk | the same |
| `download($bucket, $key)` | reads a file | a stream |
| `downloadFile($bucket, $key, $path)` | writes it to the disk | |
| `getInfo($bucket, $key)` | everything but the content | `ObjectInfo`: `size`, `contentType`, `etag`, `lastModified`, `versionId`, `expiresAt`, `metadata` |
| `exists($bucket, $key)` | looks whether it is there | `bool` |
| `delete($bucket, $key)` | deletes it | |
| `list($bucket, $prefix)` | goes through all files | `Generator` of `ObjectEntry`: `key`, `size`, `etag`, `lastModified` |
| `createLink($bucket, $key, $expiresIn, ...)` | a link to open a file, up to 366 days | `string` |
| `createUploadLink($bucket, $key, $expiresIn)` | a link to upload a file under this key, up to 7 days | `string` |

Options of `upload` and `uploadFile`: `contentType`, `metadata`, `expiresIn` (60 seconds to 3650 days),
`overwrite`, and for `upload` also `size`, which a stream needs that can be read only once. Lengths of time
are seconds or a `DateInterval`. One upload is at most 5 GiB. Large files are never held in memory.

[All about files](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Files.md)

## Links

```php
// Open it for five minutes, for a customer who is signed in to your application.
$link = $storage->createLink('statements', $key, 300);

// Let a browser or another program send a file directly to the storage.
$address = $storage->createUploadLink('statements', 'incoming/' . bin2hex(random_bytes(16)), 600);
```

Links are calculated without asking the server. The other side sends the file with `PUT`; until the link ends,
it can do so again and replace the file. For a web page, the
bucket needs a CORS rule: [All about links](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Links.md).

## Administration

```php
use Noglobe\Admin;

$admin = new Admin(
    endpoint: 'https://console.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);

$admin->createBucket('invoices');
$admin->createUser('billing', policies: ['ReadOnly']);
$made = $admin->createAccessKey('billing', description: 'billing job');
echo $made['access_key_id'], "\n"; // the other part is $made['secret_key']

foreach ($admin->listBuckets()['buckets'] as $bucket) {
    echo $bucket['name'], ' ', $bucket['objects'], "\n";
}
```

There is a method for each call of the management API. Answers are arrays. For users, keys, policies and the
cluster the access key needs a policy of its own with `iam:` or `admin:` actions:
[Administration](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Administration.md).

## Errors

```php
use Noglobe\NoglobeException;

try {
    $storage->download('statements', 'no-such-file.pdf');
} catch (NoglobeException $e) {
    // The server refused.
    echo "$e->status $e->errorCode: {$e->getMessage()} (request $e->requestId)\n";
} catch (RuntimeException $e) {
    // There was no connection.
    echo $e->getMessage(), "\n";
}
```

A wrong argument is an `InvalidArgumentException`. When the connection breaks or the server has too much to
do, the library tries up to three times, but only where this does no harm.
[Codes, causes and remedies](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Errors-and-retries.md)

## Configuration

| Option | |
|---|---|
| `endpoint` | the address of the server, without a path |
| `accessKey`, `secretKey` | the two parts of the access key |
| `region` | `us-east-1` unless the server has another one |
| `publicEndpoint` | only `Client`: the address in links, if people reach the server under another one |
| `caFile` | a PEM file with the certificate of an own authority |

Make one object and use it everywhere. There is nothing to open or close.
[Certificates, proxies, tests](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Configuration.md)

## Versions

Version 0.5 needs a noglobe server 0.5 or newer. It was tested with PHP 8.1 and 8.6 on Linux. The API may
still change until noglobe 1.0.

## Documentation

- [Home](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Home.md)
- [Getting started](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Getting-started.md): step by step to the first link
- [Send a file to a customer](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Send-a-file-to-a-customer.md): Laravel, cron, mail
- [Files](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Files.md)
- [Links](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Links.md)
- [Administration](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Administration.md)
- [Errors and retries](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Errors-and-retries.md)
- [Configuration](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Configuration.md)
- [Upgrading from 0.4](https://github.com/noglobeio/noglobe-php/blob/main/docs/wiki/Upgrading-from-0.4.md)

About the server: [noglobe.io/docs](https://noglobe.io/docs/), and a
[quick start](https://noglobe.io/docs/quick-start.html) to try it.

## Contributing

The code is written in the [noglobe repository](https://github.com/noglobeio/noglobe/tree/main/clients), folder
`clients/php`, and copied from there. Please open issues and pull requests there.

## Licence

[Apache-2.0](https://github.com/noglobeio/noglobe-php/blob/main/LICENSE)
