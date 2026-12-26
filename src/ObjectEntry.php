<?php

declare(strict_types=1);

namespace Noglobe;

/** One file in a list. */
final class ObjectEntry
{
    public function __construct(
        public readonly string $key,
        public readonly int $size,
        public readonly string $etag,
        public readonly \DateTimeImmutable $lastModified,
    ) {
    }
}
