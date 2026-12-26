# Upgrading from 0.4

Version 0.5 is a new library under the same name. Programs for 0.4 have to be changed. It needs a
noglobe server of version 0.5 or newer.

## Why there is no login any more

Version 0.4 signed in with a user name, a password and a second factor, like a person. So a program had
to store the password of an administrator and the secret of the second factor, and it had a session that
could end at any moment. For files it needed another library in addition.

Now a program has an **access key** and signs each request with it. A key can be limited to one bucket or
to a few actions, can expire, and can be disabled without changing a password. There is no session, so
there is nothing to open, to renew or to close. The library also stores files and makes links.

## Step by step

1. **Upgrade the server** to 0.5.
2. **Make keys.** For a program that stores files: **Buckets**, your bucket, **Connect an application**. For
   a program that administers: a service account with its own policy, see
   [Administration](Administration.md#the-key-it-needs).
3. **Change the version**: `composer require noglobe/client:^0.5`.
4. **Replace the class.** Management calls are in `Noglobe\Admin` now, files in `Noglobe\Client`.
5. **Remove** `login()`, `logout()`, the password and the secret of the second factor from the program and
   its settings.
6. **Rename the calls** with the table below.
7. **Read [what behaves differently](#what-behaves-differently)**, above all: uploads replace files now.
8. **Change the password** that the program had, and delete its second factor if nobody else uses it.

Before:

```text
$c = new Client('https://storage.example.com');
$c->login('admin', getenv('PASSWORD'), totpSecret: getenv('TOTP_SECRET'));
$c->createBucket('photos');
$c->putObject('photos', $data, 'cat.jpg');
$c->logout();
```

After:

```php
<?php
require 'vendor/autoload.php';

use Noglobe\Admin;
use Noglobe\Client;

$accessKey = getenv('NOGLOBE_ACCESS_KEY');
$secretKey = getenv('NOGLOBE_SECRET_KEY');

$admin = new Admin('https://storage.example.com', $accessKey, $secretKey);
$admin->createBucket('photos');

$storage = new Client('https://storage.example.com', $accessKey, $secretKey);
$storage->upload('photos', 'cat.jpg', 'the bytes of the picture');
```

## Old and new names

Calls that are not in these tables have the same name and the same arguments, now in `Admin`.

### Sign-in

| 0.4 | 0.5 |
|---|---|
| `new Client($address)` | `new Client(...)` or `new Admin(...)` with `endpoint`, `accessKey`, `secretKey` |
| `login`, `logout`, `getSession`, `totp` | not needed |
| `startMfaEnrollment`, `finishMfaEnrollment`, `changePassword`, `listSignInProviders` | in the console: they belong to a person |

### Files

| 0.4 | 0.5, in `Client` |
|---|---|
| `putObject($bucket, $data, $key)` | `upload($bucket, $key, $data)`: **another order** |
| `getObject` | `download` |
| `getObject` with `version:` | none; use an S3 SDK |
| `getObjectDetails` | `getInfo`; for the tags [`request`](Administration.md#any-other-request) |
| `listObjects` | `list`: all files under a prefix and not only one folder |
| `beginUpload`, `uploadPart`, `completeUpload` | `upload` up to 5 GiB; an S3 SDK for more |
| `s3Options($key)` | none; [see below](#with-an-s3-sdk) |

### Links

| 0.4 | 0.5 |
|---|---|
| `createLink` | `createShareLink` in `Admin` |
| `endLink` | `deleteShareLink` in `Admin` |
| | `createLink` in `Client` is **new and something else**: [a link that is calculated](Links.md#links-to-open-a-file) |

### Administration

| 0.4 | 0.5, in `Admin` |
|---|---|
| `putBucketPolicy` | `setBucketPolicy` |
| `putBucketLifecycle` | `setBucketLifecycle` |
| `putBucketTags` | `setBucketTags` |
| `putBucketCors` | `setBucketCors` |
| `putBucketNotifications` | `setBucketNotifications` |
| `putBucketReplication` | `setBucketReplication` |
| `putObjectTags` | `setObjectTags` |
| `putTarget` | `updateTarget` |
| `undeleteObject` | `restoreDeletedObject` |
| `setPublic` | `setPublicAccess` |
| `listUploads` | `listUnfinishedUploads` |
| `listUserKeys` | `listUserAccessKeys` |
| `listAllKeys` | `listAccessKeys` |
| `createKey` | `createAccessKey` |
| `setKeyStatus` | `setAccessKeyStatus` |
| `deleteKey` | `deleteAccessKey` |
| `listAllSessions` | `listSessions` |
| `endSession` | `deleteSession` |
| `putPolicy` | `setPolicy` |
| `checkPolicy` | `validatePolicy` |
| `simulate` | `simulatePolicy` |
| `putIdentityProvider` | `updateIdentityProvider` |
| `checkDisks` | `startDiskCheck` |
| `rebalance` | `setRebalancing` |

## What behaves differently

- **`upload` replaces a file with the same key.** `putObject` refused with `ObjectExists` unless you wrote
  `overwrite: true`. For the old behaviour write `overwrite: false`; the code is `PreconditionFailed` now.
- **`$e->error` is called `$e->errorCode`.** The message no longer contains the code and the status.
- **No connection is a `RuntimeException`** that is not a `NoglobeException`. Before, it was a
  `NoglobeException` with the status 0. See [Errors and retries](Errors-and-retries.md).
- **Some requests are repeated** when the connection breaks or the server has too much to do.
- **A stream that can seek is sent from its beginning.** Before, it was sent from where it stood.
- **`deleteObjects` returns an array.** Repeat the call while `more` is `true`.
- **The option `timeout` is gone.** `caFile` is still there; give it by name.

## With an S3 SDK

If you use the AWS SDK for PHP, for example for files over 5 GiB, write the settings yourself. Here `$key`
is the answer of `createAccessKey`:

```text
$s3 = new Aws\S3\S3Client([
    'version' => 'latest',
    'region' => 'us-east-1',
    'endpoint' => 'https://files.example.com',
    'use_path_style_endpoint' => true,
    'credentials' => ['key' => $key['access_key_id'], 'secret' => $key['secret_key']],
]);
```

These are the settings that `s3Options()` returned. They were not run again for this page.
