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
        $length = strlen($range);
        $end = $length;
        while ($end > 1) {
            // Search backwards within the remaining prefix without repeatedly
            // rebuilding an array of subtags. The boundary excludes the
            // delimiter already consumed during the preceding iteration.
            $separator = strrpos($range, '-', $end - $length - 1);
            if ($separator === false || $separator === 1) {
                // A leading singleton is removed with its final subtag.
                return;
            }

            $end = $separator;
            if ($range[$end - 2] === '-') {
                // Remove the preceding one-character subtag together with
                // the trailing subtag, as required by RFC 4647 lookup.
                $end -= 2;
            }

            yield substr($range, 0, $end);
        }
    }
}
