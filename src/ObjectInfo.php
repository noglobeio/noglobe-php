<?php

declare(strict_types=1);

namespace Noglobe;

/** Everything about a file except its content. */
final class ObjectInfo
{
    /** @param array<string, string> $metadata the names in lower case */
    public function __construct(
        public readonly int $size,
        public readonly ?string $contentType,
        public readonly string $etag,
        public readonly \DateTimeImmutable $lastModified,
        public readonly ?string $versionId,
        public readonly ?\DateTimeImmutable $expiresAt,
        public readonly array $metadata,
    ) {
    }
}
