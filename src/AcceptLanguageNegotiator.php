<?php

declare(strict_types=1);

namespace Componenta\I18n;

use Componenta\I18n\Internal\LanguageRangeLookup;

/**
 * Negotiates a single supported language from an HTTP Accept-Language value.
 * HTTP basic filtering and quality weights with exact parent-tag fallback.
 * Unlike a pure RFC 4647 lookup, explicit ranges may match longer tags.
 */
final readonly class AcceptLanguageNegotiator
{
    /** @var array<string, Locale> */
    private array $supported;

    public function __construct(Locale ...$supported)
    {
        $locales = [];
        foreach ($supported as $locale) {
            $locales[strtolower($locale->tag)] = $locale;
        }
        $this->supported = $locales;
    }

    /**
     * Null indicates no preference can be satisfied (including absent headers).
     * Ignore malformed list members; reject oversized fields. Equal qualities
     * preserve client order, then server order; exact matches precede prefixes.
     * Specific explicit ranges override broader ranges, including exclusions.
     * An inferred parent must match exactly; never infer a sibling script or region.
     */
    public function negotiate(string $header): ?Locale
    {
        if (strlen($header) > 8192 || str_contains($header, "\r") || str_contains($header, "\n")) {
            return null;
        }
        $ranges = $this->parse($header);
        arsort($ranges, SORT_NUMERIC);

        // Find the longest explicitly listed prefix for each supported tag.
        $direct = [];
        foreach ($this->supported as $tag => $locale) {
            $prefix = $tag;
            while (!isset($ranges[$prefix])) {
                $separator = strrpos($prefix, '-');
                if ($separator === false) {
                    $prefix = '';
                    break;
                }
                $prefix = substr($prefix, 0, $separator);
            }
            $direct[$tag] = $prefix === '' ? null : $prefix;
        }

        foreach ($ranges as $range => $quality) {
            if ($quality === 0) {
                continue;
            }
            if ($range === '*') {
                foreach ($this->supported as $tag => $locale) {
                    if ($direct[$tag] === null) {
                        return $locale;
                    }
                }
                continue;
            }
            // Exact explicit match first, then explicitly matched descendants.
            if (isset($this->supported[$range]) && $direct[$range] === $range) {
                return $this->supported[$range];
            }
            foreach ($this->supported as $tag => $locale) {
                if ($direct[$tag] === $range) {
                    return $locale;
                }
            }

            // RFC 4647-style parent fallback, not prefix filtering again.
            foreach (LanguageRangeLookup::parents($range) as $candidate) {
                if (isset($this->supported[$candidate])
                    && $direct[$candidate] === null
                    && ($ranges['*'] ?? 1) > 0) {
                    return $this->supported[$candidate];
                }
            }
        }
        return null;
    }

    /** @return array<string, int> Integer weights from 0 to 1000. */
    private function parse(string $header): array
    {
        $result = [];
        foreach (explode(',', $header) as $member) {
            $member = trim($member, " \t");
            if (preg_match('/\A(\*|[a-z]{1,8}(?:-[a-z0-9]{1,8})*)(?:[ \t]*;[ \t]*q=(0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?))?\z/iD', $member, $match) !== 1) {
                continue;
            }
            $range = strtolower($match[1]);
            $quality = $match[2] ?? '1';
            $parts = explode('.', $quality, 2);
            $weight = (int) $parts[0] * 1000 + (int) str_pad($parts[1] ?? '', 3, '0');
            // Duplicate contradictory preferences: conservatively use the lower weight.
            $result[$range] = isset($result[$range]) ? min($result[$range], $weight) : $weight;
        }
        return $result;
    }
}
