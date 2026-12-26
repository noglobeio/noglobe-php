<?php

// Written by clients/generate.mjs from docs/api/openapi.json.

declare(strict_types=1);

namespace Noglobe;

/** The calls of the API; see {@see Client}. */
trait Calls
{
    /**
     * Begin two-factor enrollment.
     */
    public function startMfaEnrollment(?string $currentPassword = null): array
    {
        return $this->call('POST', $this->path('/auth/mfa/enroll/start'), [], ['current_password' => $currentPassword]);
    }

    /**
     * Confirm two-factor enrollment.
     */
    public function finishMfaEnrollment(string $enrollmentToken, string $code): array
    {
        return $this->call('POST', $this->path('/auth/mfa/enroll/finish'), [], ['enrollment_token' => $enrollmentToken, 'code' => $code]);
    }

    /**
     * Who is signed in, and what they may administer.
     */
    public function getSession(): array
    {
        return $this->call('GET', $this->path('/auth/session'), []);
    }

    /**
     * Change your password.
     */
    public function changePassword(string $currentPassword, string $newPassword): void
    {
        $this->call('POST', $this->path('/auth/password'), [], ['current_password' => $currentPassword, 'new_password' => $newPassword]);
    }

    /**
     * Providers offered on the sign-in page.
     */
    public function listSignInProviders(): array
    {
        return $this->call('GET', $this->path('/auth/providers'), []);
    }

    /**
     * List buckets.
     */
    public function listBuckets(): array
    {
        return $this->call('GET', $this->path('/buckets'), []);
    }

    /**
     * Create a bucket.
     */
    public function createBucket(string $name, ?bool $versioning = null, ?bool $objectLock = null, ?bool $encryption = null): void
    {
        $this->call('POST', $this->path('/buckets'), [], ['name' => $name, 'versioning' => $versioning, 'object_lock' => $objectLock, 'encryption' => $encryption]);
    }

    /**
     * Details of a bucket.
     */
    public function getBucket(string $bucket): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}', $bucket), []);
    }

    /**
     * Delete an empty bucket.
     */
    public function deleteBucket(string $bucket): void
    {
        $this->call('DELETE', $this->path('/buckets/{bucket}', $bucket), []);
    }

    /**
     * Read the bucket policy.
     */
    public function getBucketPolicy(string $bucket): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/policy', $bucket), []);
    }

    /**
     * Replace the bucket policy.
     */
    public function putBucketPolicy(string $bucket, string $document): void
    {
        $this->call('PUT', $this->path('/buckets/{bucket}/policy', $bucket), [], ['document' => $document]);
    }

    /**
     * Remove the bucket policy.
     */
    public function deleteBucketPolicy(string $bucket): void
    {
        $this->call('DELETE', $this->path('/buckets/{bucket}/policy', $bucket), []);
    }

    /**
     * Turn versioning on or suspend it.
     */
    public function setBucketVersioning(string $bucket, bool $enabled): void
    {
        $this->call('PUT', $this->path('/buckets/{bucket}/versioning', $bucket), [], ['enabled' => $enabled]);
    }

    /**
     * Encrypt new objects on disk.
     */
    public function setBucketEncryption(string $bucket, bool $enabled): void
    {
        $this->call('PUT', $this->path('/buckets/{bucket}/encryption', $bucket), [], ['enabled' => $enabled]);
    }

    /**
     * Turn object lock on, or change the default retention.
     */
    public function setBucketObjectLock(string $bucket, array $default): void
    {
        $this->call('PUT', $this->path('/buckets/{bucket}/object-lock', $bucket), [], ['default' => (object) $default]);
    }

    /**
     * Read the lifecycle rules.
     */
    public function getBucketLifecycle(string $bucket): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/lifecycle', $bucket), []);
    }

    /**
     * Replace the lifecycle rules; an empty list removes them.
     */
    public function putBucketLifecycle(string $bucket, array $rules): void
    {
        $this->call('PUT', $this->path('/buckets/{bucket}/lifecycle', $bucket), [], ['rules' => $rules]);
    }

    /**
     * Replace the tags of a bucket.
     */
    public function putBucketTags(string $bucket, array $tags): void
    {
        $this->call('PUT', $this->path('/buckets/{bucket}/tags', $bucket), [], ['tags' => (object) $tags]);
    }

    /**
     * Replace the rules for web pages of other origins; an empty list removes them.
     */
    public function putBucketCors(string $bucket, array $rules): void
    {
        $this->call('PUT', $this->path('/buckets/{bucket}/cors', $bucket), [], ['rules' => $rules]);
    }

    /**
     * Read the notification rules and what waits to be sent.
     */
    public function getBucketNotifications(string $bucket): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/notifications', $bucket), []);
    }

    /**
     * Replace the notification rules; the field queue is ignored.
     */
    public function putBucketNotifications(string $bucket, array $rules): void
    {
        $this->call('PUT', $this->path('/buckets/{bucket}/notifications', $bucket), [], ['rules' => $rules]);
    }

    /**
     * Read the replication rules and what waits to be sent.
     */
    public function getBucketReplication(string $bucket): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/replication', $bucket), []);
    }

    /**
     * Replace the replication rules; the field queue is ignored.
     */
    public function putBucketReplication(string $bucket, array $rules): void
    {
        $this->call('PUT', $this->path('/buckets/{bucket}/replication', $bucket), [], ['rules' => $rules]);
    }

    /**
     * Copy all objects again that the other side does not have.
     */
    public function syncBucketReplication(string $bucket, string $id): void
    {
        $this->call('POST', $this->path('/buckets/{bucket}/replication/sync', $bucket), [], ['id' => $id]);
    }

    /**
     * List web hooks and S3 servers.
     */
    public function listTargets(): array
    {
        return $this->call('GET', $this->path('/admin/targets'), []);
    }

    /**
     * Add a web hook or an S3 server.
     */
    public function createTarget(string $name, string $kind, string $url, ?string $region = null, ?string $accessKey = null, ?string $secret = null, ?string $ca = null): void
    {
        $this->call('POST', $this->path('/admin/targets'), [], ['name' => $name, 'kind' => $kind, 'url' => $url, 'region' => $region, 'access_key' => $accessKey, 'secret' => $secret, 'ca' => $ca]);
    }

    /**
     * Change a target.
     */
    public function putTarget(string $target, string $kind, string $url, ?string $region = null, ?string $accessKey = null, ?string $secret = null, ?string $ca = null): void
    {
        $this->call('PUT', $this->path('/admin/targets/{name}', $target), [], ['kind' => $kind, 'url' => $url, 'region' => $region, 'access_key' => $accessKey, 'secret' => $secret, 'ca' => $ca]);
    }

    /**
     * Remove a target that no bucket uses.
     */
    public function deleteTarget(string $target): void
    {
        $this->call('DELETE', $this->path('/admin/targets/{name}', $target), []);
    }

    /**
     * Try to reach a target with its credentials.
     */
    public function testTarget(string $target): array
    {
        return $this->call('POST', $this->path('/admin/targets/{name}/test', $target), []);
    }

    /**
     * Replace the tags of an object.
     */
    public function putObjectTags(string $bucket, string $key, array $tags): void
    {
        $this->call('PUT', $this->path('/buckets/{bucket}/object/tags', $bucket), ['key' => $key], ['tags' => (object) $tags]);
    }

    /**
     * Versions of one object, newest first.
     */
    public function listObjectVersions(string $bucket, string $key): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/versions', $bucket), ['key' => $key]);
    }

    /**
     * Make a version the current one, or delete it for good.
     */
    public function changeObjectVersion(string $bucket, string $key, string $id, string $action): void
    {
        $this->call('POST', $this->path('/buckets/{bucket}/versions', $bucket), [], ['key' => $key, 'id' => $id, 'action' => $action]);
    }

    /**
     * Objects hidden by a delete marker.
     */
    public function listDeletedObjects(string $bucket, ?string $prefix = null, ?string $after = null): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/deleted', $bucket), ['prefix' => $prefix, 'after' => $after]);
    }

    /**
     * Bring a deleted object back.
     */
    public function undeleteObject(string $bucket, string $key, string $id): void
    {
        $this->call('POST', $this->path('/buckets/{bucket}/undelete', $bucket), [], ['key' => $key, 'id' => $id]);
    }

    /**
     * List one folder level.
     */
    public function listObjects(string $bucket, ?string $prefix = null, ?string $after = null): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/objects', $bucket), ['prefix' => $prefix, 'after' => $after]);
    }

    /**
     * What people without an account can read.
     */
    public function getSharing(string $bucket, ?string $key = null): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/sharing', $bucket), ['key' => $key]);
    }

    /**
     * Make an object, a folder or the bucket public or private.
     */
    public function setPublic(string $bucket, string $path, bool $public): array
    {
        return $this->call('PUT', $this->path('/buckets/{bucket}/sharing/public', $bucket), [], ['path' => $path, 'public' => $public]);
    }

    /**
     * Create a link to an object.
     */
    public function createLink(string $bucket, string $key, int $seconds, bool $download): array
    {
        return $this->call('POST', $this->path('/buckets/{bucket}/sharing/links', $bucket), [], ['key' => $key, 'seconds' => $seconds, 'download' => $download]);
    }

    /**
     * End a link.
     */
    public function endLink(string $bucket, string $id): void
    {
        $this->call('DELETE', $this->path('/buckets/{bucket}/sharing/links', $bucket), ['id' => $id]);
    }

    /**
     * Details of an object.
     */
    public function getObjectDetails(string $bucket, string $key): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/object', $bucket), ['key' => $key]);
    }

    /**
     * Upload an object (the body is its content).
     *
     * @param string|resource $data
     */
    public function putObject(string $bucket, $data, string $key, ?bool $overwrite = null): array
    {
        return $this->call('PUT', $this->path('/buckets/{bucket}/object', $bucket), ['key' => $key, 'overwrite' => $overwrite], null, $data);
    }

    /**
     * Download an object.
     *
     * @return resource a stream; close it with fclose()
     */
    public function getObject(string $bucket, string $key, ?string $version = null)
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/download', $bucket), ['key' => $key, 'version' => $version], null, null, true);
    }

    /**
     * Delete keys or a whole prefix, up to 500 objects per call.
     */
    public function deleteObjects(string $bucket, ?array $keys = null, ?string $prefix = null): void
    {
        $this->call('POST', $this->path('/buckets/{bucket}/delete', $bucket), [], ['keys' => $keys, 'prefix' => $prefix]);
    }

    /**
     * Unfinished multipart uploads.
     */
    public function listUploads(string $bucket): array
    {
        return $this->call('GET', $this->path('/buckets/{bucket}/uploads', $bucket), []);
    }

    /**
     * Begin to upload a large object in parts.
     */
    public function beginUpload(string $bucket, string $key, ?string $contentType = null, ?bool $overwrite = null): array
    {
        return $this->call('POST', $this->path('/buckets/{bucket}/uploads', $bucket), [], ['key' => $key, 'content_type' => $contentType, 'overwrite' => $overwrite]);
    }

    /**
     * Abort a multipart upload.
     */
    public function abortUpload(string $bucket, string $key, string $id): void
    {
        $this->call('DELETE', $this->path('/buckets/{bucket}/uploads', $bucket), ['key' => $key, 'id' => $id]);
    }

    /**
     * Upload one part (the body is its content): 5 MiB to 5 GiB, the last may be smaller.
     *
     * @param string|resource $data
     */
    public function uploadPart(string $bucket, $data, string $key, string $id, int $part): array
    {
        return $this->call('PUT', $this->path('/buckets/{bucket}/uploads/part', $bucket), ['key' => $key, 'id' => $id, 'part' => $part], null, $data);
    }

    /**
     * Make an object of the parts.
     */
    public function completeUpload(string $bucket, string $key, string $id, array $parts, ?bool $overwrite = null): array
    {
        return $this->call('POST', $this->path('/buckets/{bucket}/uploads/complete', $bucket), [], ['key' => $key, 'id' => $id, 'parts' => $parts, 'overwrite' => $overwrite]);
    }

    /**
     * List users.
     */
    public function listUsers(): array
    {
        return $this->call('GET', $this->path('/iam/users'), []);
    }

    /**
     * Create a user.
     */
    public function createUser(string $name, ?string $password = null, ?array $policies = null, ?array $groups = null): void
    {
        $this->call('POST', $this->path('/iam/users'), [], ['name' => $name, 'password' => $password, 'policies' => $policies, 'groups' => $groups]);
    }

    /**
     * Details of a user.
     */
    public function getUser(string $user): array
    {
        return $this->call('GET', $this->path('/iam/users/{name}', $user), []);
    }

    /**
     * Delete a user.
     */
    public function deleteUser(string $user): void
    {
        $this->call('DELETE', $this->path('/iam/users/{name}', $user), []);
    }

    /**
     * Enable or disable a user.
     */
    public function setUserStatus(string $user, string $status): void
    {
        $this->call('POST', $this->path('/iam/users/{name}/status', $user), [], ['status' => $status]);
    }

    /**
     * Set a user's password.
     */
    public function setUserPassword(string $user, string $password): void
    {
        $this->call('POST', $this->path('/iam/users/{name}/password', $user), [], ['password' => $password]);
    }

    /**
     * Remove a user's second factor.
     */
    public function resetUserMfa(string $user): void
    {
        $this->call('POST', $this->path('/iam/users/{name}/mfa/reset', $user), []);
    }

    /**
     * Attach a policy.
     */
    public function attachUserPolicy(string $user, string $policy): void
    {
        $this->call('POST', $this->path('/iam/users/{name}/policies', $user), [], ['policy' => $policy]);
    }

    /**
     * Detach a policy.
     */
    public function detachUserPolicy(string $user, string $policy): void
    {
        $this->call('DELETE', $this->path('/iam/users/{name}/policies/{policy}', $user, $policy), []);
    }

    /**
     * Open sessions of a user.
     */
    public function listUserSessions(string $user): array
    {
        return $this->call('GET', $this->path('/iam/users/{name}/sessions', $user), []);
    }

    /**
     * End a session.
     */
    public function endSession(string $sessionId): void
    {
        $this->call('DELETE', $this->path('/iam/sessions/{id}', $sessionId), []);
    }

    /**
     * List a user's access keys.
     */
    public function listUserKeys(string $user): array
    {
        return $this->call('GET', $this->path('/iam/users/{name}/keys', $user), []);
    }

    /**
     * Create an access key or service account.
     */
    public function createKey(string $user, ?string $description = null, ?int $expiresInDays = null, ?string $policy = null): array
    {
        return $this->call('POST', $this->path('/iam/users/{name}/keys', $user), [], ['description' => $description, 'expires_in_days' => $expiresInDays, 'policy' => $policy]);
    }

    /**
     * Enable or disable a key.
     */
    public function setKeyStatus(string $keyId, string $status): void
    {
        $this->call('POST', $this->path('/iam/keys/{id}/status', $keyId), [], ['status' => $status]);
    }

    /**
     * Delete a key.
     */
    public function deleteKey(string $keyId): void
    {
        $this->call('DELETE', $this->path('/iam/keys/{id}', $keyId), []);
    }

    /**
     * List groups.
     */
    public function listGroups(): array
    {
        return $this->call('GET', $this->path('/iam/groups'), []);
    }

    /**
     * Create a group.
     */
    public function createGroup(string $name): void
    {
        $this->call('POST', $this->path('/iam/groups'), [], ['name' => $name]);
    }

    /**
     * Details of a group.
     */
    public function getGroup(string $group): array
    {
        return $this->call('GET', $this->path('/iam/groups/{name}', $group), []);
    }

    /**
     * Delete a group.
     */
    public function deleteGroup(string $group): void
    {
        $this->call('DELETE', $this->path('/iam/groups/{name}', $group), []);
    }

    /**
     * Add a member.
     */
    public function addGroupMember(string $group, string $user): void
    {
        $this->call('POST', $this->path('/iam/groups/{name}/members', $group), [], ['user' => $user]);
    }

    /**
     * Remove a member.
     */
    public function removeGroupMember(string $group, string $user): void
    {
        $this->call('DELETE', $this->path('/iam/groups/{name}/members/{user}', $group, $user), []);
    }

    /**
     * Attach a policy.
     */
    public function attachGroupPolicy(string $group, string $policy): void
    {
        $this->call('POST', $this->path('/iam/groups/{name}/policies', $group), [], ['policy' => $policy]);
    }

    /**
     * Detach a policy.
     */
    public function detachGroupPolicy(string $group, string $policy): void
    {
        $this->call('DELETE', $this->path('/iam/groups/{name}/policies/{policy}', $group, $policy), []);
    }

    /**
     * List policies.
     */
    public function listPolicies(): array
    {
        return $this->call('GET', $this->path('/iam/policies'), []);
    }

    /**
     * Create or change a policy.
     */
    public function putPolicy(string $name, string $document): void
    {
        $this->call('POST', $this->path('/iam/policies'), [], ['name' => $name, 'document' => $document]);
    }

    /**
     * A policy with its versions.
     */
    public function getPolicy(string $policy): array
    {
        return $this->call('GET', $this->path('/iam/policies/{name}', $policy), []);
    }

    /**
     * Delete a policy.
     */
    public function deletePolicy(string $policy): void
    {
        $this->call('DELETE', $this->path('/iam/policies/{name}', $policy), []);
    }

    /**
     * Check a document without saving.
     */
    public function checkPolicy(string $document): array
    {
        return $this->call('POST', $this->path('/iam/policy-check'), [], ['document' => $document]);
    }

    /**
     * Known actions, conditions and operators.
     */
    public function getPolicyCatalogue(): array
    {
        return $this->call('GET', $this->path('/iam/policy-catalogue'), []);
    }

    /**
     * Would this request be allowed?.
     */
    public function simulate(string $user, string $action, string $resource, ?array $context = null): array
    {
        return $this->call('POST', $this->path('/iam/simulate'), [], ['user' => $user, 'action' => $action, 'resource' => $resource, 'context' => $context === null ? null : (object) $context]);
    }

    /**
     * List providers.
     */
    public function listIdentityProviders(): array
    {
        return $this->call('GET', $this->path('/iam/identity-providers'), []);
    }

    /**
     * Add a provider.
     */
    public function createIdentityProvider(string $displayName, bool $enabled, string $issuer, string $clientId, array $scopes, string $usernameClaim, bool $createUsers, ?string $id = null, ?string $clientSecret = null, ?string $groupsClaim = null, ?array $groupMappings = null, ?array $defaultGroups = null, ?bool $removeClientSecret = null): void
    {
        $this->call('POST', $this->path('/iam/identity-providers'), [], ['display_name' => $displayName, 'enabled' => $enabled, 'issuer' => $issuer, 'client_id' => $clientId, 'scopes' => $scopes, 'username_claim' => $usernameClaim, 'create_users' => $createUsers, 'id' => $id, 'client_secret' => $clientSecret, 'groups_claim' => $groupsClaim, 'group_mappings' => $groupMappings === null ? null : (object) $groupMappings, 'default_groups' => $defaultGroups, 'remove_client_secret' => $removeClientSecret]);
    }

    /**
     * A provider.
     */
    public function getIdentityProvider(string $provider): array
    {
        return $this->call('GET', $this->path('/iam/identity-providers/{id}', $provider), []);
    }

    /**
     * Change a provider.
     */
    public function putIdentityProvider(string $provider, string $displayName, bool $enabled, string $issuer, string $clientId, array $scopes, string $usernameClaim, bool $createUsers, ?string $id = null, ?string $clientSecret = null, ?string $groupsClaim = null, ?array $groupMappings = null, ?array $defaultGroups = null, ?bool $removeClientSecret = null): void
    {
        $this->call('PUT', $this->path('/iam/identity-providers/{id}', $provider), [], ['display_name' => $displayName, 'enabled' => $enabled, 'issuer' => $issuer, 'client_id' => $clientId, 'scopes' => $scopes, 'username_claim' => $usernameClaim, 'create_users' => $createUsers, 'id' => $id, 'client_secret' => $clientSecret, 'groups_claim' => $groupsClaim, 'group_mappings' => $groupMappings === null ? null : (object) $groupMappings, 'default_groups' => $defaultGroups, 'remove_client_secret' => $removeClientSecret]);
    }

    /**
     * Remove a provider.
     */
    public function deleteIdentityProvider(string $provider): void
    {
        $this->call('DELETE', $this->path('/iam/identity-providers/{id}', $provider), []);
    }

    /**
     * Read a provider's configuration.
     */
    public function testIdentityProvider(string $issuer): void
    {
        $this->call('POST', $this->path('/iam/identity-provider-test'), [], ['issuer' => $issuer]);
    }

    /**
     * Findings for the security center.
     */
    public function getSecurityOverview(): array
    {
        return $this->call('GET', $this->path('/security/overview'), []);
    }

    /**
     * Every access key.
     */
    public function listAllKeys(): array
    {
        return $this->call('GET', $this->path('/security/keys'), []);
    }

    /**
     * Every open session.
     */
    public function listAllSessions(): array
    {
        return $this->call('GET', $this->path('/security/sessions'), []);
    }

    /**
     * Version and disks of this node.
     */
    public function getSystemInfo(): array
    {
        return $this->call('GET', $this->path('/system/info'), []);
    }

    /**
     * Nodes, disks and repairs.
     */
    public function getCluster(): array
    {
        return $this->call('GET', $this->path('/cluster'), []);
    }

    /**
     * Declare a missing disk lost.
     */
    public function declareDiskLost(string $diskId): void
    {
        $this->call('POST', $this->path('/cluster/lost-disks'), [], ['disk_id' => $diskId]);
    }

    /**
     * Remove a stopped node.
     */
    public function removeNode(string $node): void
    {
        $this->call('DELETE', $this->path('/cluster/nodes/{id}', $node), []);
    }

    /**
     * Check all stored data now.
     */
    public function checkDisks(): void
    {
        $this->call('POST', $this->path('/cluster/scrub'), []);
    }

    /**
     * Start or stop moving data to disks and nodes that were added.
     */
    public function rebalance(bool $running): void
    {
        $this->call('POST', $this->path('/cluster/rebalance'), [], ['running' => $running]);
    }
}
