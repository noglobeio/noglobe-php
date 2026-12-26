<?php

declare(strict_types=1);

namespace Noglobe;

/**
 * Reads the simple XML of the S3 API: elements with text, without attributes.
 * There is no parser behind it, so declarations and entities of a document do
 * nothing.
 *
 * @internal
 */
final class Xml
{
    /** The text of the first element with this name. */
    public static function text(string $xml, string $name): ?string
    {
        return preg_match("~<$name>([^<]*)</$name>~", $xml, $m)
            ? html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8')
            : null;
    }

    /** @return list<string> the insides of all elements with this name */
    public static function all(string $xml, string $name): array
    {
        preg_match_all("~<$name>(.*?)</$name>~s", $xml, $m);
        return $m[1];
    }
}
