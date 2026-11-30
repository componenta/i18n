<?php

declare(strict_types=1);

namespace Componenta\I18n\Internal;

/** @internal */
final class LanguageRangeLookup
{
    /**
     * RFC 4647 section 3.4 lookup candidates, excluding the original range.
     * Input must already be a syntactically valid basic range or language tag.
     *
     * @return iterable<string>
     */
    public static function parents(string $range): iterable
    {
        $parts = explode('-', $range);
        while (count($parts) > 1) {
            array_pop($parts);
            if (strlen((string) end($parts)) === 1) {
                array_pop($parts);
            }
            if ($parts !== []) {
                yield implode('-', $parts);
            }
        }
    }
}
