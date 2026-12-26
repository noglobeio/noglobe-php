# Getting started

At the end of this page a small program has stored a file and printed a link to it.

You need a noglobe server. To try it on your own computer, follow the
[quick start](https://noglobe.io/docs/quick-start.html); the address is then
`http://localhost:9000`.

## 1. Install the library

In the folder of your project:

```sh
composer require noglobe/client
```

It needs PHP 8.1 or newer. `php -m` must list `curl` and `json`.

## 2. Make a bucket and a key

A **bucket** holds files. An **access key** lets a program use them. It has two parts: the access
key, which is a name, and the secret key, which is like a password.

1. Open the console of your server in a browser and sign in.
2. Open **Buckets**, press **Create bucket** and call it `statements`. It is private: nobody can
   read it without a key or a link.
3. Open the bucket and press **Connect an application**.
4. Enter a name for the application. Leave **Store files** and **Read files and create links to
   them** on. Choose how long the key works; links end together with the key that made them.
5. Press **Create key** and copy both parts. The secret key is shown only once.

This key works for this bucket only. Give each application its own, so that you can disable one
without disturbing the others.

## 3. Give the key to the program

Keep the key out of the source code. This library takes it as an argument; the examples read it
from the environment:

```sh
export NOGLOBE_ACCESS_KEY='NK...'
export NOGLOBE_SECRET_KEY='...'
```

## 4. The first program

Save this as `first.php` and put your own address into it. The address is the one of the server
only, without a path.

```php
<?php
require 'vendor/autoload.php';

use Noglobe\Client;

const DAY = 86_400; // seconds

// Nothing is sent here: the object only keeps the address and the key.
$storage = new Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);

// Store a text under the key hello.txt. The server deletes it after one day.
$stored = $storage->upload('statements', 'hello.txt', "Hello!\n", expiresIn: 1 * DAY);
echo 'Stored until ', $stored->expiresAt->format('Y-m-d H:i'), " UTC\n";

// Read it again.
echo stream_get_contents($storage->download('statements', 'hello.txt'));

// Make a link that works for one hour, and open it in a browser.
echo $storage->createLink('statements', 'hello.txt', 3600), "\n";
```

```sh
php first.php
```

It prints something like this. The real link is longer:

```text
Stored until 2026-12-27 18:30 UTC
Hello!
https://files.example.com/statements/hello.txt?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-...
```

## When it does not work

| What you see | What to do |
|---|---|
| `Class "Noglobe\Client" not found` | Run the program in the folder that has `vendor/`, and `require 'vendor/autoload.php'` first |
| `accessKey and secretKey are needed` | The two variables are not set where PHP runs. PHP does not read a file `.env` by itself |
| `endpoint must be like https://files.example.com` | Write `http://` or `https://`, and nothing after the host and the port |
| `no complete answer from ...: Failed to connect ...` | The server is not running, or a firewall is between you and it |
| `no complete answer from ...` and something about a certificate | [A certificate of your own authority](Configuration.md#certificates-of-an-own-authority) |
| `SignatureDoesNotMatch` | The secret key is not complete, or belongs to another access key |
| `InvalidAccessKeyId` | The access key has a typing error, or was deleted |
| `RequestTimeTooSkewed` | The clock of your computer is wrong by more than 15 minutes |
| `NoSuchBucket` | The bucket has another name |
| `AccessDenied` | The key may not do this. See [Errors and retries](Errors-and-retries.md#the-usual-codes) |

## Next

- [Send a file to a customer](Send-a-file-to-a-customer.md): the whole case with a mail
- [Files](Files.md): everything that you can do with files
