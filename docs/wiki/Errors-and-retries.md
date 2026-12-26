# Errors and retries

A call either does what it says or throws an exception. There are three kinds:

| Exception | Means | What to do |
|---|---|---|
| `InvalidArgumentException` | an argument is wrong, such as an empty key or a time that is too long. Nothing was stored | correct the program |
| `Noglobe\NoglobeException` | the server has answered and refused | look at `errorCode` |
| `RuntimeException` | there was no complete answer, or a local file cannot be read or written | try later, or look at the message |

`NoglobeException` is a `RuntimeException` too. Catch it **first**:

```php
<?php
require 'vendor/autoload.php';

use Noglobe\Client;
use Noglobe\NoglobeException;

$storage = new Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);

try {
    $stream = $storage->download('statements', '2026/12/customer-9999.pdf');
} catch (NoglobeException $e) {
    if ($e->errorCode === 'NoSuchKey') {
        echo "There is no statement for this month.\n";
    } else {
        error_log("storage: $e->errorCode, {$e->getMessage()}, request $e->requestId");
    }
} catch (RuntimeException $e) {
    error_log("storage is not reachable: {$e->getMessage()}");
}
```

## What a NoglobeException has

| | |
|---|---|
| `$e->status` | the HTTP status, such as 404. `getCode()` returns it, too |
| `$e->errorCode` | a stable name, such as `NoSuchKey`. Compare this and not the message |
| `$e->getMessage()` | a sentence for people |
| `$e->requestId` | finds the request in the server's log. Write it into yours. The management API does not send one: it is empty for `Admin` |

Neither the message nor `var_dump` of a client shows the secret key.

## The usual codes

| Code | Status | Cause | Remedy |
|---|---|---|---|
| `NoSuchKey` | 404 | there is no such file, or it has ended | |
| `NotFound` | 404 | the same, from `getInfo` | |
| `NoSuchBucket` | 404 | the bucket has another name, or is on another server | check the name and `endpoint` |
| `AccessDenied` | 403 | the key may not do this; or it is disabled; or the file is missing and the key may not list the bucket | the message says which. Change the policy of the key |
| `InvalidAccessKeyId` | 403 | there is no such access key | check it; it may have been deleted |
| `SignatureDoesNotMatch` | 403 | the secret key is wrong, or a proxy changes the request | check it; let the proxy pass the path and `Host` on unchanged |
| `RequestTimeTooSkewed` | 403 | the clock is wrong by more than 15 minutes | synchronise the clock |
| `ExpiredToken` | 400 | the access key had an end, and it is over | make a new key |
| `AuthorizationHeaderMalformed` | 400 | the server has another region | set [`region`](Configuration.md#options) to the one in the message |
| `PreconditionFailed` | 412 | the file exists, with `overwrite: false` | |
| `KeyTooLongError` | 400 | the key of the file is longer than 1024 bytes | |
| `MetadataTooLarge` | 400 | more than 2 KiB of metadata | |
| `EntityTooLarge` | 400 | the file is larger than 5 GiB | use an S3 SDK, which sends it in parts |
| `BucketAlreadyOwnedByYou` | 409 | `createBucket`: it exists | |
| `BucketNotEmpty` | 409 | `deleteBucket`: files are in it, or old versions | delete them first |
| `NoSuchEntity` | 404 | administration: there is no such user, group or policy | |
| `BadRequest` | 400 | administration: a value is wrong | the message says which |
| `SlowDown`, `ServiceUnavailable` | 503 | the server has too much to do | it was tried three times; try later |
| `InsufficientStorage` | 507 | the disks of the server are full | |

A code that the server does not name is `Unknown`.

## What is repeated

The library makes up to three attempts and waits about 0.2 and 0.6 seconds between them. It repeats

- when no connection could be made, or it broke, also in the middle of a download,
- after the status 500, 502, 503 and 504,

but only where a second attempt does no harm:

| Call | Repeated |
|---|---|
| `download`, `downloadFile`, `getInfo`, `exists`, `delete`, `list` | yes |
| `upload` of a string or a stream that can seek, `uploadFile` | yes |
| the same with `overwrite: false` | no |
| `upload` of a stream that can be read only once | no |
| `Admin`: calls that only read (`GET`) | yes |
| `Admin`: all others | no. After a broken connection, look whether it was done |

Other refusals, such as `AccessDenied`, are not repeated: the answer would be the same.

If the server is away for longer than a second, your application has to try later, for example with a
queue. [An example](Send-a-file-to-a-customer.md#the-job).

## Time limits

- 10 seconds to make a connection.
- 60 seconds in which no data moves at all.
- No limit for a whole transfer: a large file may take hours as long as it moves.

These apply to each attempt and cannot be changed.
