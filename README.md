# noglobe client for PHP

[noglobe](https://noglobe.io) is open-source object storage for your own servers, with an
S3-compatible API and a web console. This library is for its management API: buckets,
users, access keys, policies, replication, the cluster. It covers everything the console
can do.

## Install

PHP 8.1 or newer with the extensions curl and json. No other dependencies. The library is
not on Packagist yet, so name this repository in your `composer.json`:

```sh
composer config repositories.noglobe vcs https://github.com/noglobeio/noglobe-php
composer require noglobe/client:dev-main
```

## Example

```php
use Aws\S3\S3Client;
use Noglobe\Client;

$c = new Client('https://storage.example.com');
$c->login('admin', getenv('PASSWORD'), totpSecret: getenv('TOTP_SECRET'));

$c->createBucket('photos', versioning: true);
$c->createUser('website', policies: ['ReadOnly']);
$key = $c->createKey('website', description: 'web server');
$s3 = new S3Client($c->s3Options($key));

$c->logout();
```

Applications that store objects should use the AWS SDK for PHP; `s3Options()` returns the
settings for it.

## Good to know

- Answers are arrays. An empty object of the server arrives as `[]`; write it back as
  `(object) []`, for example in a lifecycle rule without tags.
- Every call of the [console API](https://github.com/noglobeio/noglobe/blob/main/docs/wiki/Console-API.md)
  has a method. Names in the path come first; give optional arguments by name. What is
  `null` is left out.
- Answers are arrays with the names of the API, such as `$key['access_key_id']`.
- Failures throw a `NoglobeException` with `$status` and a stable `$error` such as
  `AccessDenied`. If the server cannot be reached, the status is 0.
- `putObject` and `uploadPart` take a string or an open file. `getObject` returns a stream;
  content over 2 MiB is kept in a temporary file, not in memory.
- A certificate authority of your own: `new Client($address, caFile: '/path/to/ca.crt')`.

The calls are generated in the noglobe repository (`node clients/generate.mjs`). Test
against a fresh server: `NOGLOBE_TEST_ADDRESS=... NOGLOBE_TEST_PASSWORD=... php tests/test.php`

## More

- [Using noglobe from applications](https://noglobe.io/docs/clients.html)
- [The management API](https://noglobe.io/docs/console-api.html) and
  [all of its calls](https://noglobe.io/docs/api-reference.html)
- [Start a server](https://noglobe.io/docs/quick-start.html) to try it

The version of the library follows its own count; it works with noglobe 0.4. The API may
still change until noglobe 1.0.

## Licence

[Apache-2.0](LICENSE). The code is written in the
[noglobe repository](https://github.com/noglobeio/noglobe/tree/main/clients); please open
issues and pull requests there.
