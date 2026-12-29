# Configuration

## Options

```php
<?php
require 'vendor/autoload.php';

use Noglobe\Admin;
use Noglobe\Client;

$storage = new Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
    region: 'us-east-1',
    publicEndpoint: 'https://files.example.com',
    caFile: null,
);

$admin = new Admin(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
    region: 'us-east-1',
    caFile: null,
);
```

| Option | Needed | Meaning |
|---|---|---|
| `endpoint` | yes | the address of the server: `http://` or `https://`, a host, and a port if it is not the usual one. No path. `Client` needs the address of the S3 API, `Admin` the one of the console; on a single server they are the same |
| `accessKey` | yes | the name of the access key |
| `secretKey` | yes | its secret part |
| `region` | no | `us-east-1`, unless the server is set up with another one |
| `publicEndpoint` | no, only `Client` | the address in links, if people reach the server under another one. [Links](Links.md#another-address-for-people) |
| `caFile` | no | a PEM file, see [below](#certificates-of-an-own-authority) |

Wrong options are an `InvalidArgumentException` when the object is made. Whether the address and the
key are right shows at the first request: making the object sends nothing.

## Or the `s3` disk of Laravel

An application that already uses `Storage::disk('s3')` can keep it. noglobe speaks the S3 API, so
only the `.env` changes:

```ini
AWS_ACCESS_KEY_ID=NK...
AWS_SECRET_ACCESS_KEY=...
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=statements
AWS_ENDPOINT=https://files.example.com
AWS_USE_PATH_STYLE_ENDPOINT=true
```

`AWS_ENDPOINT` has to be the address that people use, because `temporaryUrl()` signs the host. What
else to know is in the [documentation of the server](https://noglobe.io/docs/clients.html#php-and-laravel).

This library adds what the disk cannot do: files that the server deletes after a time, links that work
for up to 366 days, and the administration.

The library reads no environment variables and no files for the key. Where it comes from is up to
your application. Never put it into a web page or an app that others install.

## One object for the whole program

Make one object and use it everywhere. There is nothing to open, to close or to renew. It keeps its
connection between calls, so many small requests in a row are faster than with a new object each time.
A process that runs for days, such as a worker of a queue, can keep it as well.

- A call waits until it is finished. To send many files at the same time, use several processes, for
  example several workers of a queue.
- After `pcntl_fork()`, make a new object in the child. Otherwise both processes would use the same
  connection. (This is advice; it was not tested.)
- The object cannot be serialized, because it holds the secret key. Do not store it in a job or a
  session; store the bucket and the key of the file.

## Certificates of an own authority

Servers in an own network often have a certificate from an authority that PHP does not know. Then the
first request fails with `no complete answer from ...` and a word about the certificate. Give the
certificate of the **authority** as a PEM file:

```php
<?php
require 'vendor/autoload.php';

$storage = new Noglobe\Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
    caFile: '/etc/ssl/our-ca.pem',
);
```

For this object, the file is used in place of PHP's own list of authorities. If the server may also
have a certificate of a public authority, add that one to the same file. A PEM file can hold many.

Without `caFile`, PHP's own list counts: the setting `curl.cainfo` in `php.ini`, or the one of the
system. Set `curl.cainfo` if all of your programs need the authority.

Checking certificates cannot be switched off.

## Proxies

There is no option for a proxy. The library uses curl, and curl reads these environment variables:

| Variable | |
|---|---|
| `http_proxy` | for an `endpoint` with `http://`; in lower case |
| `https_proxy` | for an `endpoint` with `https://` |
| `no_proxy` | hosts that are reached directly, separated by commas |

`http_proxy` and `no_proxy` were tested with this library, `https_proxy` was not. If your computer has
a proxy for the internet and the storage is in your own network, put its host into `no_proxy`.

## Testing your application

`Client` and `Admin` are `final` and cannot be replaced by a mock. Put a small interface of your own
between your application and the storage. It names what your application needs, and a test uses a
simple class for it:

```php
<?php
require 'vendor/autoload.php';

use Noglobe\Client;

interface Statements
{
    /** Stores the PDF and returns a link for the customer. */
    public function publish(string $month, int $customer, string $pdf): string;
}

final class StoredStatements implements Statements
{
    private const DAY = 86_400; // seconds

    public function __construct(private readonly Client $storage)
    {
    }

    public function publish(string $month, int $customer, string $pdf): string
    {
        $key = "$month/customer-$customer.pdf";
        $this->storage->upload('statements', $key, $pdf, expiresIn: 90 * self::DAY);

        return $this->storage->createLink('statements', $key, 30 * self::DAY);
    }
}

/** For tests: remembers what it gets. */
final class StatementsInMemory implements Statements
{
    /** @var array<string, string> */
    public array $files = [];

    public function publish(string $month, int $customer, string $pdf): string
    {
        $this->files["$month/customer-$customer.pdf"] = $pdf;

        return "https://files.example.com/$month/$customer";
    }
}

$statements = new StatementsInMemory();
$link = $statements->publish('2026/12', 1842, '%PDF-1.7 ...');
assert(isset($statements->files['2026/12/customer-1842.pdf']));

$real = new StoredStatements(new Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
));
echo $real->publish('2026/12', 1842, '%PDF-1.7 ...'), "\n";
```

Test the class with the real storage against a real server. The
[quick start](https://noglobe.io/docs/quick-start.html) starts one with Docker. Give each test run a
bucket of its own and delete it afterwards.
