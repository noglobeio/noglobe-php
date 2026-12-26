# Files

Every file has a **bucket** and a **key**. The key is its name in the bucket, such as
`2026/12/customer-1842.pdf`. Slashes look like folders in the console, but there is nothing to
create first.

The examples on this page belong together and begin with this:

```php
<?php
require 'vendor/autoload.php';

use Noglobe\Client;
use Noglobe\NoglobeException;

const DAY = 86_400; // seconds

$storage = new Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);
```

| Method | Does | The key needs |
|---|---|---|
| [`upload`](#upload) | stores a string or a stream | `s3:PutObject` |
| [`uploadFile`](#uploadfile) | stores a file from the disk | `s3:PutObject` |
| [`download`](#download) | returns the content as a stream | `s3:GetObject` |
| [`downloadFile`](#downloadfile) | writes the content into a file | `s3:GetObject` |
| [`getInfo`](#getinfo) | size, type, times, metadata | `s3:GetObject` |
| [`exists`](#exists) | true or false | `s3:GetObject`, and `s3:ListBucket` to get `false` |
| [`delete`](#delete) | deletes a file | `s3:DeleteObject` |
| [`list`](#list) | all files whose key begins with a text | `s3:ListBucket` |
| `createLink`, `createUploadLink` | see [Links](Links.md) | |

All of them can throw the exceptions in [Errors and retries](Errors-and-retries.md). Below, only
what is special to a method is named.

**Keys** are UTF-8 text of up to 1024 bytes. Any character is possible, also spaces, `ü` or `?`: the
library encodes them. An empty key, and a part `.` or `..` between slashes, are refused with an
`InvalidArgumentException`.

## upload

```text
upload(string $bucket, string $key, string|resource $data,
       contentType: ?string, metadata: array, expiresIn: int|DateInterval,
       overwrite: bool = true, size: ?int): UploadResult
```

```php
$pdf = '%PDF-1.7 ...'; // the bytes of your document

$stored = $storage->upload('statements', '2026/12/customer-1842.pdf', $pdf, expiresIn: 90 * DAY);

echo $stored->expiresAt->format('Y-m-d'), "\n";
```

What it returns:

| Property | |
|---|---|
| `etag` | changes when the content changes. It includes double quotes: `"9dd4e461..."` |
| `versionId` | the version, if the bucket keeps versions; otherwise `null` |
| `expiresAt` | a `DateTimeImmutable` in UTC when the server deletes the file; `null` if it stays |

A file appears when it is complete. If the connection breaks before, the old file stays as it was.
One upload is at most 5 GiB. For larger files use an S3 SDK, which sends them in parts, with the same
address and key and with path-style addresses.

### From a stream

An open file or another stream is sent piece by piece and does not have to fit into memory:

```php
$report = fopen('php://temp', 'w+');
fputcsv($report, ['customer', 'amount'], escape: '');
fputcsv($report, ['1842', '19.90'], escape: '');

$storage->upload('statements', 'reports/2026-12.csv', $report);
fclose($report);
```

- **A stream that can seek**, such as a file, is sent from its beginning, wherever it stands. It is
  read twice: once for a checksum and once to send it. It stays open.
- **A stream that can be read only once**, such as a pipe or a network connection, needs its length
  in bytes as `size`:

```php
$pipe = popen('printf "%s" "hello from a pipe"', 'r');
$storage->upload('statements', 'pipe.txt', $pipe, size: 17);
pclose($pipe);
```

If the stream is longer or shorter than `size`, you get an `InvalidArgumentException` and nothing is
stored. Such an upload is not repeated when the connection breaks.

### Content type

The content type tells a browser what a file is. Without `contentType` the ending of the key decides:
`pdf`, `txt`, `csv`, `html`, `json`, `xml`, `zip`, `png`, `jpg`, `jpeg`, `gif`, `webp`, `svg`, `mp4`,
`mp3`, `docx` and `xlsx` are known. Everything else is `application/octet-stream`, which browsers
save instead of showing.

```php
$storage->upload('statements', 'calendar', "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n",
    contentType: 'text/calendar; charset=utf-8');
```

### Metadata

Metadata are short texts that stay with the file. `getInfo` returns them.

```php
$storage->upload('statements', '2026/12/customer-1842.pdf', $pdf, metadata: [
    'Statement-Id' => '58213',
    'Made-By' => 'billing job',
]);

print_r($storage->getInfo('statements', '2026/12/customer-1842.pdf')->metadata);
// [statement-id] => 58213, [made-by] => billing job
```

Names consist of `A-Z a-z 0-9 -` and come back in lower case. Values are strings of plain ASCII
without spaces at the ends; encode others yourself, for example with `rawurlencode`. All together
may have 2 KiB. A new upload under the same key replaces them, too. The person who opens a link can
see them in the headers of the answer, so do not write secrets into them.

### Files that end

With `expiresIn` the server deletes the file by itself. Nobody can read it after this time, and no
clean-up job is needed. It is 60 seconds to 3650 days, as a number of seconds or as a
`DateInterval`:

```php
$storage->upload('statements', 'export.zip', 'PK...', expiresIn: new DateInterval('P7D'));
```

The time belongs to this upload. Uploading again under the same key starts a new time, or none if you
leave `expiresIn` out: the file then stays. To change the time, upload the file again.

### Not replacing a file

Normally an upload replaces a file with the same key. With `overwrite: false` it fails instead, also
if two programs do it at the same moment:

```php
$storage->upload('statements', 'invoice-1001.pdf', $pdf);

try {
    $storage->upload('statements', 'invoice-1001.pdf', $pdf, overwrite: false);
} catch (NoglobeException $e) {
    if ($e->errorCode !== 'PreconditionFailed') {
        throw $e;
    }
    echo "This invoice is there already.\n";
}
```

Such an upload is not repeated by the library when the connection breaks, because the first attempt
may have arrived. If you repeat it yourself, `PreconditionFailed` can mean your own first attempt.

## uploadFile

```text
uploadFile(string $bucket, string $key, string $path,
           contentType: ?string, metadata: array, expiresIn: int|DateInterval,
           overwrite: bool = true): UploadResult
```

The same as `upload`, for a file on the disk. The content type follows from the **key** and not from
the name of the file.

```php
$storage->uploadFile('statements', '2026/12/customer-1842.pdf', 'statement.pdf', expiresIn: 90 * DAY);
```

If the file cannot be read, you get a `RuntimeException`.

## download

```text
download(string $bucket, string $key): resource
```

Returns the content as a stream that stands at its beginning:

```php
$stream = $storage->download('statements', '2026/12/customer-1842.pdf');
$content = stream_get_contents($stream);
fclose($stream);
```

The whole content has arrived when `download` returns, so you never work with half a file. More than
2 MiB are kept in a temporary file and not in memory; the folder for temporary files needs the space.

To hand a file to a visitor of your web site, a [link](Links.md) is better: the file does not pass
through PHP.

If there is no such file, the exception has the code `NoSuchKey`. With a key that may not list the
bucket it is `AccessDenied`, so that nobody can find out which files exist.

## downloadFile

```text
downloadFile(string $bucket, string $key, string $path): void
```

```php
$storage->downloadFile('statements', '2026/12/customer-1842.pdf', '/tmp/copy.pdf');
```

The file appears under `$path` only when it is complete, and replaces one that is there. Until then
it is written next to it with the ending `.part`, so the folder must be writable. After a failure this
part is removed. If it cannot be written, you get a `RuntimeException`.

## getInfo

```text
getInfo(string $bucket, string $key): ObjectInfo
```

Everything about a file without its content:

```php
$info = $storage->getInfo('statements', '2026/12/customer-1842.pdf');

echo "$info->size bytes, $info->contentType\n";
echo 'changed ', $info->lastModified->format(DATE_ATOM), "\n";
echo 'ends ', $info->expiresAt?->format(DATE_ATOM) ?? 'never', "\n";
```

| Property | |
|---|---|
| `size` | in bytes |
| `contentType` | such as `application/pdf` |
| `etag` | as in [`upload`](#upload) |
| `lastModified` | `DateTimeImmutable` |
| `versionId` | `null` if the bucket does not keep versions |
| `expiresAt` | `DateTimeImmutable`, or `null` if the file stays |
| `metadata` | array of names in lower case and values |

The code for a missing file is `NotFound` here and not `NoSuchKey`: this answer has no body that
could name it. `$e->status` is 404 in both cases.

## exists

```text
exists(string $bucket, string $key): bool
```

```php
if ($storage->exists('statements', '2026/12/customer-1842.pdf')) {
    echo "The statement is there.\n";
}
```

Every failure except 404 is an exception and not `false`. **A key without `s3:ListBucket` gets
`AccessDenied` for a missing file.** If you use `exists`, switch on **List all files** when you make
the key. For a bucket that does not exist, `exists` returns `false`.

To store something only if it is not there, use [`overwrite: false`](#not-replacing-a-file): between
`exists` and `upload` another program could be faster.

## delete

```text
delete(string $bucket, string $key): void
```

```php
$storage->delete('statements', 'export.zip');
$storage->delete('statements', 'export.zip'); // no error: it is gone already
```

Links to the file stop working at once. If the bucket keeps versions, the file is only hidden and can
be brought back, see [Administration](Administration.md#all-calls).

## list

```text
list(string $bucket, string $prefix = ''): Generator of ObjectEntry
```

Every file whose key begins with `$prefix`. The library loads page after page while you go through
them, so a million files do not have to fit into memory.

```php
$bytes = 0;
foreach ($storage->list('statements', '2026/12/') as $file) {
    echo $file->key, ' ', $file->size, "\n";
    $bytes += $file->size;
}
echo "$bytes bytes together\n";
```

An entry has `key`, `size`, `etag` and `lastModified`. For the metadata, the type or the end, ask with
`getInfo`.

The list can be gone through once. For an array, use
`iterator_to_array($storage->list('statements'))`. Wrong rights or a missing bucket show when the
loop begins, not at the call of `list`.
