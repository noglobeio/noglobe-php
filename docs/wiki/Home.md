# noglobe for PHP

[noglobe](https://noglobe.io) is storage for files on your own servers. Files lie in **buckets**,
each under a name, its **key**, such as `2026/12/customer-1842.pdf`. Programs reach them with an
**access key**, people with a **link**.

With this library a PHP application

- stores, reads, lists and deletes files, and lets them end by themselves,
- makes links that open one file without an account, for as long as you say,
- administers the storage: buckets, users, access keys, policies.

It needs PHP 8.1 or newer with the extensions `curl` and `json`, and a noglobe server of version
0.5 or newer. It has no other dependencies.

## The shortest useful program

```sh
composer require noglobe/client
```

```php
<?php
require 'vendor/autoload.php';

$storage = new Noglobe\Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);

$storage->uploadFile('statements', '2026/12/customer-1842.pdf', 'statement.pdf');
echo $storage->createLink('statements', '2026/12/customer-1842.pdf', 3600), "\n";
```

It stores a file and prints a link to it that works for one hour. Where the address and the key
come from is explained in [Getting started](Getting-started.md).

## Pages

| Page | What it answers |
|---|---|
| [Getting started](Getting-started.md) | How do I install it, get a key and run a first program? |
| [Send a file to a customer](Send-a-file-to-a-customer.md) | How do I mail a PDF as a link, with Laravel or a plain script? |
| [Files](Files.md) | What can I do with files, and with which options? |
| [Links](Links.md) | How do links for downloads and uploads work, and how do they end? |
| [Administration](Administration.md) | How do I make buckets, users, keys and policies in a program? |
| [Errors and retries](Errors-and-retries.md) | What can go wrong, and what does the library repeat by itself? |
| [Configuration](Configuration.md) | Which options are there? Certificates, proxies, tests |
| [Upgrading from 0.4](Upgrading-from-0.4.md) | What changed since the version with a login? |

About the server: [its documentation](https://noglobe.io/docs/).
