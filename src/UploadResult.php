<?php

declare(strict_types=1);

namespace Noglobe;

/** What the server says about a stored file. */
final class UploadResult
{
    public function __construct(
        public readonly string $etag,
        public readonly ?string $versionId,
        public readonly ?\DateTimeImmutable $expiresAt,
    ) {
    }
}
