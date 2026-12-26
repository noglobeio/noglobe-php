# Administration

`Noglobe\Admin` does in a program what administrators do in the console: buckets, users, access keys,
policies, and the state of the server. An application that only stores files does not need it.

## The key it needs

- **For buckets**, any access key works whose policy allows the matching `s3:` actions, such as
  `s3:CreateBucket`.
- **For users, keys, policies and the server**, the key needs a policy **of its own** that names `iam:` or
  `admin:` actions. Other keys get `AccessDenied`, also those of an administrator.

To make such a key, sign in to the console as an administrator with a second factor. Open **My access
keys**, press **Create access key**, choose the type **Service account**, let it expire, and enter a
policy that allows only what the program does. This one is enough for the example below:

```json
{
  "Version": "2012-10-17",
  "Statement": [{
    "Effect": "Allow",
    "Action": [
      "s3:CreateBucket", "s3:PutLifecycleConfiguration",
      "iam:CreatePolicy", "iam:CreateUser", "iam:AttachUserPolicy",
      "iam:CreateServiceAccount"
    ],
    "Resource": "*"
  }]
}
```

Such a key works without a second factor. Store it like the password of an administrator, and give it
only to the program that administers. It cannot change the user that it belongs to, and cannot give
others more rights than it has. More about policies:
[Users and policies](https://noglobe.io/docs/users-and-policies.html).

## How the calls look

- What is in the path of the request comes first, such as the bucket or the user. Give optional
  arguments by name. What you leave out is not sent.
- Verbs: `list`, `get`, `create`, `update`, `delete`. `set` replaces a setting **as a whole**. `add` and
  `remove` are for members, `attach` and `detach` for policies.
- Answers are arrays with the names of the API, such as `$key['access_key_id']`. Times are Unix seconds.
- Calls that change something are not repeated after a broken connection. See
  [Errors and retries](Errors-and-retries.md#what-is-repeated).

## Give a new application its bucket and key

This program prepares everything for an application that stores invoices. The examples on this page
belong together and begin with it:

```php
<?php
require 'vendor/autoload.php';

use Noglobe\Admin;

$admin = new Admin(
    endpoint: 'https://console.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);

// 1. A bucket. Everything under tmp/ is deleted after 7 days.
$admin->createBucket('invoices');
$admin->setBucketLifecycle('invoices', [
    ['id' => 'clean-up', 'enabled' => true, 'prefix' => 'tmp/', 'expire_days' => 7],
]);

// 2. What the application may do: store and read files in this bucket.
$policy = json_encode([
    'Version' => '2012-10-17',
    'Statement' => [[
        'Effect' => 'Allow',
        'Action' => ['s3:PutObject', 's3:GetObject'],
        'Resource' => 'arn:aws:s3:::invoices/*',
    ]],
]);
$admin->setPolicy('invoice-files', $policy);

// 3. A user without a password: it cannot sign in, but it can own keys.
$admin->createUser('invoice-app', policies: ['invoice-files']);

// 4. The key. The secret part is returned only here.
$key = $admin->createAccessKey('invoice-app', description: 'invoices, web server',
    expiresInDays: 365, policy: $policy);

echo 'access key: ', $key['access_key_id'], "\n";
echo 'secret key: ', strlen($key['secret_key']), " characters, store them safely\n";
```

A key with its own `policy` may do what **both** this policy and those of its user allow. Without
`policy` it may do everything that the user may.

## Common tasks

These need more rights than the policy above, for example those of the built-in policies
`StorageAdmin` and `IamAdmin`.

### Look at buckets and keys

```php
foreach ($admin->listBuckets()['buckets'] as $bucket) {
    echo "{$bucket['name']}: {$bucket['objects']} files, {$bucket['bytes']} bytes\n";
}

foreach ($admin->listUserAccessKeys('invoice-app')['access_keys'] as $k) {
    $ends = $k['expires_at'] === null ? 'never' : date('Y-m-d', $k['expires_at']);
    echo "{$k['description']}: {$k['status']}, ends $ends\n";
}
```

### Replace the key of an application

Make the new key, give it to the application, then disable the old one. Links that were made with the
old key end with it.

```php
$new = $admin->createAccessKey('invoice-app', description: 'invoices, web server 2', policy: $policy);
// ... give it to the application, and when it works:
$admin->setAccessKeyStatus($key['access_key_id'], 'inactive');
$admin->deleteAccessKey($key['access_key_id']);
```

### Check a policy

```php
$check = $admin->validatePolicy('{"Version":"2012-10-17","Statement":[{"Effect":"Allow","Action":"s3:Read","Resource":"*"}]}');
if (!$check['valid']) {
    echo "{$check['path']}: {$check['message']}\n";
}

$answer = $admin->simulatePolicy('invoice-app', 's3:DeleteObject', 'arn:aws:s3:::invoices/1001.pdf');
echo $answer['allowed'] ? "may delete\n" : "may not delete\n";
```

### Change rules

`setBucketLifecycle` replaces all rules, so read them, change them and send them back. JSON knows `{}`
and `[]`, but PHP has one empty array for both. Write an empty `tags` as an object before you send it:

```php
$rules = $admin->getBucketLifecycle('invoices')['rules'];
foreach ($rules as &$rule) {
    $rule['tags'] = (object) $rule['tags'];
}
unset($rule);
$rules[] = ['id' => 'drafts', 'enabled' => true, 'prefix' => 'drafts/', 'expire_days' => 30];

$admin->setBucketLifecycle('invoices', $rules);
```

### Keep old versions

With versioning, a file that was replaced or deleted can be brought back:

```php
$admin->setBucketVersioning('invoices', true);

foreach ($admin->listDeletedObjects('invoices')['entries'] as $deleted) {
    $admin->restoreDeletedObject('invoices', $deleted['key'], $deleted['id']);
}
```

### Protect files from being deleted

Object lock protects versions of files from being deleted for good until a time is over. It needs
versioning and cannot be turned off again. The second argument is how long new files are protected if an
upload does not say it itself; `null` means that they are not:

```php
$admin->createBucket('contracts', versioning: true);
$admin->setBucketObjectLock('contracts', null);
```

For 30 days it is `['mode' => 'GOVERNANCE', 'period' => 30, 'years' => false]`.
[What the modes mean](https://noglobe.io/docs/buckets-and-objects.html#object-lock).

### Delete a folder and a bucket

`deleteObjects` deletes a part and says whether there is more:

```php
do {
    $answer = $admin->deleteObjects('invoices', prefix: 'tmp/');
} while ($answer['more']);

$admin->deleteBucket('invoices'); // only works when it is empty
$admin->deleteUser('invoice-app');
$admin->deletePolicy('invoice-files');
```

## All calls

These are all 81 methods. Arguments in brackets are optional. What the answers contain is in the
[reference of the management API](https://noglobe.io/docs/api-reference.html).

### Buckets

The permissions are those of the matching S3 operations, such as `s3:CreateBucket`.

| Method | Arguments | Does |
|---|---|---|
| `listBuckets` |  | List buckets. |
| `createBucket` | `name`, `[versioning]`, `[objectLock]`, `[encryption]` | Create a bucket. |
| `getBucket` | `bucket` | Details of a bucket. |
| `deleteBucket` | `bucket` | Delete an empty bucket. |
| `getBucketPolicy` | `bucket` | Read the bucket policy. |
| `setBucketPolicy` | `bucket`, `document` | Replace the bucket policy. |
| `deleteBucketPolicy` | `bucket` | Remove the bucket policy. |
| `setBucketVersioning` | `bucket`, `enabled` | Turn versioning on or suspend it. |
| `setBucketEncryption` | `bucket`, `enabled` | Encrypt new objects on disk. |
| `setBucketObjectLock` | `bucket`, `default` | Turn object lock on, or change the default retention. `default` has `mode`, `period` and `years`, or is `null`. [An example](#protect-files-from-being-deleted) |
| `getBucketLifecycle` | `bucket` | Read the lifecycle rules. |
| `setBucketLifecycle` | `bucket`, `rules` | Replace the lifecycle rules; an empty list removes them. |
| `setBucketTags` | `bucket`, `tags` | Replace the tags of a bucket. |
| `setBucketCors` | `bucket`, `rules` | Replace the rules for web pages of other origins; an empty list removes them. |

### Files, versions and unfinished uploads

For storing and reading files, use [`Client`](Files.md).

| Method | Arguments | Does |
|---|---|---|
| `deleteObjects` | `bucket`, `[keys]`, `[prefix]` | Delete up to 1000 keys, or a folder: repeat it while more is true. `prefix` ends with `/`. |
| `setObjectTags` | `bucket`, `key`, `tags` | Replace the tags of an object. |
| `listObjectVersions` | `bucket`, `key` | Versions of one object, newest first. |
| `changeObjectVersion` | `bucket`, `key`, `id`, `action` | Make a version the current one, or delete it for good. `action` is `restore` or `delete`. |
| `listDeletedObjects` | `bucket`, `[prefix]`, `[after]` | Objects hidden by a delete marker. |
| `restoreDeletedObject` | `bucket`, `key`, `id` | Bring a deleted object back. |
| `listUnfinishedUploads` | `bucket` | Unfinished multipart uploads. |
| `abortUpload` | `bucket`, `key`, `id` | Abort a multipart upload. |

### Sharing

Links that the server remembers, and public files. [When to use them](Links.md#ending-a-link-early).

| Method | Arguments | Does |
|---|---|---|
| `getSharing` | `bucket`, `[key]` | What people without an account can read. |
| `createShareLink` | `bucket`, `key`, `seconds`, `download` | Create a link to an object. [An example](Links.md#ending-a-link-early) |
| `deleteShareLink` | `bucket`, `id` | End a link. |
| `setPublicAccess` | `bucket`, `path`, `public` | Make an object, a folder or the bucket public or private. `path` is a key, a folder with `/` at the end, or empty for the whole bucket. |

### Notifications and replication

[What the fields mean](https://noglobe.io/docs/notifications-and-replication.html).

| Method | Arguments | Does |
|---|---|---|
| `getBucketNotifications` | `bucket` | Read the notification rules and what waits to be sent. |
| `setBucketNotifications` | `bucket`, `rules` | Replace the notification rules; the field queue is ignored. |
| `getBucketReplication` | `bucket` | Read the replication rules and what waits to be sent. |
| `setBucketReplication` | `bucket`, `rules` | Replace the replication rules; the field queue is ignored. |
| `syncBucketReplication` | `bucket`, `id` | Copy all objects again that the other side does not have. |
| `listTargets` |  | List web hooks and S3 servers. |
| `createTarget` | `name`, `kind`, `url`, `[region]`, `[accessKey]`, `[secret]`, `[ca]` | Add a web hook or an S3 server. `kind` is `webhook` or `s3`. |
| `updateTarget` | `target`, `kind`, `url`, `[region]`, `[accessKey]`, `[secret]`, `[ca]` | Change a target. |
| `deleteTarget` | `target` | Remove a target that no bucket uses. |
| `testTarget` | `target` | Try to reach a target with its credentials. |

### Users

| Method | Arguments | Does |
|---|---|---|
| `listUsers` |  | List users. |
| `createUser` | `name`, `[password]`, `[policies]`, `[groups]` | Create a user. |
| `getUser` | `user` | Details of a user. |
| `deleteUser` | `user` | Delete a user. |
| `setUserStatus` | `user`, `status` | Enable or disable a user. `status` is `active` or `disabled`. |
| `setUserPassword` | `user`, `password` | Set a user's password. |
| `resetUserMfa` | `user` | Remove a user's second factor. |
| `attachUserPolicy` | `user`, `policy` | Attach a policy. |
| `detachUserPolicy` | `user`, `policy` | Detach a policy. |
| `listUserSessions` | `user` | Open sessions of a user. |
| `listSessions` |  | Every open session. |
| `deleteSession` | `sessionId` | End a session. |

### Access keys

| Method | Arguments | Does |
|---|---|---|
| `listAccessKeys` |  | Every access key. |
| `listUserAccessKeys` | `user` | List a user's access keys. |
| `createAccessKey` | `user`, `[description]`, `[expiresInDays]`, `[policy]` | Create an access key or service account. |
| `setAccessKeyStatus` | `keyId`, `status` | Enable or disable a key. `status` is `active` or `inactive`. |
| `deleteAccessKey` | `keyId` | Delete a key. |

### Groups

| Method | Arguments | Does |
|---|---|---|
| `listGroups` |  | List groups. |
| `createGroup` | `name` | Create a group. |
| `getGroup` | `group` | Details of a group. |
| `deleteGroup` | `group` | Delete a group. |
| `addGroupMember` | `group`, `user` | Add a member. |
| `removeGroupMember` | `group`, `user` | Remove a member. |
| `attachGroupPolicy` | `group`, `policy` | Attach a policy. |
| `detachGroupPolicy` | `group`, `policy` | Detach a policy. |

### Policies

A policy document is a string of JSON.

| Method | Arguments | Does |
|---|---|---|
| `listPolicies` |  | List policies. |
| `setPolicy` | `name`, `document` | Create or change a policy. |
| `getPolicy` | `policy` | A policy with its versions. |
| `deletePolicy` | `policy` | Delete a policy. |
| `validatePolicy` | `document` | Check a document without saving. |
| `simulatePolicy` | `user`, `action`, `resource`, `[context]` | Would this request be allowed? |
| `getPolicyCatalogue` |  | Known actions, conditions and operators. |

### Single sign-on

[What the fields mean](https://noglobe.io/docs/single-sign-on.html).

| Method | Arguments | Does |
|---|---|---|
| `listIdentityProviders` |  | List providers. |
| `createIdentityProvider` | `displayName`, `enabled`, `issuer`, `clientId`, `scopes`, `usernameClaim`, `createUsers`, `[id]`, `[clientSecret]`, `[groupsClaim]`, `[groupMappings]`, `[defaultGroups]`, `[removeClientSecret]` | Add a provider. |
| `getIdentityProvider` | `provider` | A provider. |
| `updateIdentityProvider` | `provider`, `displayName`, `enabled`, `issuer`, `clientId`, `scopes`, `usernameClaim`, `createUsers`, `[id]`, `[clientSecret]`, `[groupsClaim]`, `[groupMappings]`, `[defaultGroups]`, `[removeClientSecret]` | Change a provider. |
| `deleteIdentityProvider` | `provider` | Remove a provider. |
| `testIdentityProvider` | `issuer` | Read a provider's configuration. |

### Server and cluster

| Method | Arguments | Does |
|---|---|---|
| `getSystemInfo` |  | Version and disks of this node. |
| `getCluster` |  | Nodes, disks and repairs. |
| `getSecurityOverview` |  | Findings for the security center. |
| `startDiskCheck` |  | Check all stored data now. |
| `setRebalancing` | `running` | Start or stop moving data to disks and nodes that were added. |
| `declareDiskLost` | `diskId` | Declare a missing disk lost. |
| `removeNode` | `node` | Remove a stopped node. |

## Any other request

`request` sends any request to the management API. The path begins after `/_noglobe/v1`; encode special
characters in it with `rawurlencode`. It returns the answer as an array, or `null` if it is empty.

```text
request(string $method, string $path, array $query = [], ?array $body = null): mixed
```

For example, the details of a file with its tags, for which there is no method:

```php
<?php
require 'vendor/autoload.php';

$admin = new Noglobe\Admin(
    endpoint: 'https://console.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY'),
    secretKey: getenv('NOGLOBE_SECRET_KEY'),
);

$admin->setObjectTags('statements', 'hello.txt', ['team' => 'billing']);
print_r($admin->request('GET', '/buckets/statements/object', ['key' => 'hello.txt'])['tags']);
```

In `$query`, `null` is left out. In `$body` it is sent.
