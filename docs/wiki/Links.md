# Links

Files are private. A **link** opens one file for somebody who has no account and no access key, until
its time is over. A second kind of link takes an upload.

The examples on this page belong together and begin with this:

```php
<?php
require 'vendor/autoload.php';

use Noglobe\Admin;
use Noglobe\Client;

const DAY = 86_400; // seconds

$storage = new Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);
$storage->uploadFile('statements', '2026/12/customer-1842.pdf', 'statement.pdf', expiresIn: 90 * DAY);
```

## Links to open a file

```text
createLink(string $bucket, string $key, int|DateInterval $expiresIn,
           downloadAs: ?string, now: ?DateTimeInterface): string
```

```php
$link = $storage->createLink('statements', '2026/12/customer-1842.pdf', 30 * DAY);
```

- `expiresIn` is 1 second to 366 days, as seconds or a `DateInterval`. Outside of this you get an
  `InvalidArgumentException`.
- The link can be opened as often as people like.
- `now` is the time at which the link begins, if it is not now. You rarely need it.

**The library calculates the link and does not ask the server.** This is fast, also for thousands of
them. It also means that you get a link for a file that does not exist, or with a wrong key. The
person who opens it then sees a page that says that there is nothing, or that the link does not work.

A link stops working at the earliest of these:

- its own time is over,
- the file is deleted or has ended,
- the access key that made it ends, is disabled or deleted, or loses the right to read the file.

So a link of 30 days needs a file and a key that live for at least 30 days.

### The name of the saved file

Without `downloadAs` a browser shows a PDF or a picture itself. With it, the browser saves the file
under this name:

```php
$link = $storage->createLink('statements', '2026/12/customer-1842.pdf', 30 * DAY,
    downloadAs: 'Statement December 2026.pdf');
```

Any UTF-8 text is possible. Very old programs get a form in which other characters than
`A-Z a-z 0-9 . _ -` and spaces are replaced by `_`.

The key and this name can be read in the link. Do not put personal data into them.

## Another address for people

If your application reaches the storage in an internal network, and people under a public address, give
both. Requests go to `endpoint`, and links begin with `publicEndpoint`:

```php
$internal = new Client(
    endpoint: 'http://10.0.0.5:9000',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
    publicEndpoint: 'https://files.example.com',
);

echo $internal->createLink('statements', '2026/12/customer-1842.pdf', 3600), "\n";
// https://files.example.com/statements/2026/12/customer-1842.pdf?...
```

The host is part of the signature. You cannot replace it in a finished link, and a proxy in front of
the storage must pass the header `Host` on unchanged.

## Links to upload a file

```text
createUploadLink(string $bucket, string $key, int|DateInterval $expiresIn): string
```

A browser or another program can send a file directly to the storage, without the access key and
without passing it through PHP. `expiresIn` is 1 second to 7 days. The access key needs
`s3:PutObject`.

```php
$key = 'incoming/' . bin2hex(random_bytes(16)) . '.pdf';
$address = $storage->createUploadLink('statements', $key, 600);
```

The other side sends the content with `PUT`:

```sh
curl -T statement.pdf -H 'Content-Type: application/pdf' "$ADDRESS"
```

You choose the key, and this decides where the file goes. The rest is up to the one who has the link:

- The content, its type and its size (up to 5 GiB) are not checked. Check the file afterwards, before
  you use it.
- Until the link ends, it can be used again and then replaces the file. Use a new, random key for each
  upload and a short time.

```php
// After the other side says that it is ready:
if ($storage->exists('statements', $key)) {
    $info = $storage->getInfo('statements', $key);
    if ($info->size > 20_000_000) {
        $storage->delete('statements', $key);
    }
}
```

### From a web page

PHP makes the link and gives it to the page. The page sends the file:

```js
const file = document.querySelector("input[type=file]").files[0];
const answer = await fetch(address, { method: "PUT", body: file });
if (!answer.ok) throw new Error(`the upload failed: ${answer.status}`);
```

A browser does this only if the bucket allows the web site to do so (CORS). Do it once, in the console
under **Settings > Access from web pages (CORS)** of the bucket, or with a key that may
`s3:PutBucketCORS`:

```php
$admin = new Admin(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);
$admin->setBucketCors('statements', [[
    'origins' => ['https://app.example.com'], // the address of your web site
    'methods' => ['PUT'],
    'headers' => ['content-type'],
]]);
```

This replaces all CORS rules of the bucket. It gives nobody access: a link is still needed.

## Ending a link early

A single link of an application cannot be taken back. What you can do:

| To end | Do this |
|---|---|
| all links to one file | delete the file, or store it under another key |
| all links that one application has made | disable its access key in the console, or with `setAccessKeyStatus` |

Do not only replace the file: the old link opens the new content, because it belongs to the key.

If you must be able to end links one by one, let the server make them. It remembers them:

```php
$share = $admin->createShareLink('statements', '2026/12/customer-1842.pdf',
    seconds: 30 * DAY, download: true);
$link = 'https://files.example.com' . $share['address'];

$admin->deleteShareLink('statements', $share['id']); // from now on it does not work
```

This asks the server for each link, and the console shows them under **Sharing** of the bucket. The
key needs `s3:GetObject`.
