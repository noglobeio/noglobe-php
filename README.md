# noglobe for PHP

[noglobe](https://noglobe.io) is open-source object storage for your own servers, with an
S3-compatible API and a web console. With this library an application stores files, gives
people links to them that end by themselves, and administers the storage.

PHP 8.1 or newer with the extensions curl and json. No other dependencies.

```sh
composer require noglobe/client
```

## Send a file to a customer

Store a statement for 90 days and mail a link that works for 30:

```php
use Noglobe\Client;

const DAY = 86_400; // seconds

$storage = new Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);

$storage->upload('statements', '2026/12/customer-1842.pdf', $pdf, expiresIn: 90 * DAY);

$link = $storage->createLink('statements', '2026/12/customer-1842.pdf', 30 * DAY,
    downloadAs: 'Statement December 2026.pdf');
// Put the link into the mail. It opens without an account or a password.
```

Files are private: only this link opens this one file, as often as the customer likes. After
30 days the link ends, after 90 days the server deletes the file. Whoever has the link can open
it, so send it only to the customer; to end it earlier, delete the file or disable the key.

Create the key in the console under **Access keys**, with a policy that allows only what the
application does:

```json
{ "Version": "2012-10-17",
  "Statement": [{ "Effect": "Allow", "Action": ["s3:PutObject", "s3:GetObject"], "Resource": "arn:aws:s3:::statements/*" }] }
```

## Files

```php
$storage->uploadFile('photos', 'cat.jpg', '/tmp/cat.jpg');
$storage->downloadFile('photos', 'cat.jpg', '/tmp/copy.jpg');

$text = stream_get_contents($storage->download('notes', 'todo.txt'));
$info = $storage->getInfo('notes', 'todo.txt'); // $info->size, $info->expiresAt, ...
if ($storage->exists('notes', 'old.txt')) {
    $storage->delete('notes', 'old.txt');
}

foreach ($storage->list('photos', '2026/') as $file) {
    echo $file->key, ' ', $file->size, "\n";
}

// A browser can send a file directly: fetch(address, { method: "PUT", body: file })
$address = $storage->createUploadLink('photos', 'from-browser.jpg', 600);
```

`upload` takes a string or an open stream. A stream that can seek, such as a file, is sent from
its beginning; another one, such as a pipe, needs its `size`. Options: `contentType`,
`metadata`, `expiresIn`, `overwrite: false`. One upload is at most 5 GiB; for larger files use
an S3 SDK with the same address and key.

Lengths of time are seconds or a `DateInterval`. `download` returns a stream when the whole
content has arrived; more than 2 MiB are in a temporary file and not in memory.

## Administration

```php
use Noglobe\Admin;

$admin = new Admin('https://console.example.com', $accessKey, $secretKey);

$admin->createBucket('statements');
$admin->createUser('billing', policies: ['ReadOnly']);
$key = $admin->createAccessKey('billing', description: 'billing job');
// $key['access_key_id'], $key['secret_key']
```

Names in the path come first; give optional arguments by name. Answers are arrays with the names
of the API. An empty object of the server arrives as `[]`; inside of a rule that you send back,
write it as `(object) []`. For users, keys, policies and the cluster the access key needs a
policy of its own that allows the `iam:` or `admin:` actions.

## Good to know

- There is nothing to open or close: each request is signed with the access key. Keep the
  secret key on the server, never in a web page.
- Failures throw a `NoglobeException` with `$status`, a stable `$errorCode` such as `NoSuchKey`
  or `AccessDenied`, and a `$requestId` to find it in the server's log. Without a connection it
  is another `RuntimeException`, and an `InvalidArgumentException` for a wrong argument.
- Broken connections and overloaded servers are tried again, up to three times.
- If people reach the storage under another address than the application, give it as
  `publicEndpoint`: it is used in links.
- If the server's certificate comes from a private authority, give its certificate as a PEM
  file: `caFile: '/etc/ssl/our-ca.pem'`, for `Client` and for `Admin`. If the server may also
  use a public certificate, put that authority into the same file. Certificates are always
  checked.

## More

- [Using noglobe from applications](https://noglobe.io/docs/clients.html)
- [All calls of the management API](https://noglobe.io/docs/api-reference.html)
- [Start a server](https://noglobe.io/docs/quick-start.html) to try it

Version 0.5 of the library needs noglobe 0.5. The API may still change until noglobe 1.0.

## Licence

[Apache-2.0](https://github.com/noglobeio/noglobe-php/blob/main/LICENSE). The code is written in the
[noglobe repository](https://github.com/noglobeio/noglobe/tree/main/clients); please open
issues and pull requests there.
