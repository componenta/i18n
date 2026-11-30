<?php

declare(strict_types=1);

namespace Componenta\I18n;

/**
 * Negotiates a single supported language from an HTTP Accept-Language value.
 * Basic ranges and quality weights follow RFC 9110; progressively shorter
 * ranges are considered as a lookup fallback (RFC 4647).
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
     */
    public function negotiate(string $header): ?Locale
    {
        if (strlen($header) > 8192 || str_contains($header, "\r") || str_contains($header, "\n")) {
            return null;
        }
        $ranges = $this->parse($header);
        arsort($ranges, SORT_NUMERIC);

        // Determine the controlling explicit range for each supported language.
        $direct = [];
        foreach ($this->supported as $tag => $locale) {
            $best = null;
            foreach ($ranges as $range => $quality) {
                if ($range !== '*' && self::matches($tag, $range)
                    && ($best === null || strlen($range) > strlen($best))) {
                    $best = $range;
                }
            }
            $direct[$tag] = $best;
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
            $parts = explode('-', $range);
            while ($parts !== []) {
                $candidate = implode('-', $parts);
                $fallback = $candidate !== $range;
                // Exact match first, then prefix in server order.
                foreach ([$candidate, ...array_keys($this->supported)] as $tag) {
                    if (!isset($this->supported[$tag]) || !self::matches($tag, $candidate)) {
                        continue;
                    }
                    if ($direct[$tag] === $range
                        || ($fallback && $direct[$tag] === null && ($ranges['*'] ?? 1) > 0)) {
                        return $this->supported[$tag];
                    }
                }
                array_pop($parts);
                if ($parts !== [] && strlen((string) end($parts)) === 1) {
                    array_pop($parts);
                }
            }
        }
        return null;
    }

    private static function matches(string $tag, string $range): bool
    {
        return $tag === $range || str_starts_with($tag, $range . '-');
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
            $result[$range] = min($result[$range] ?? 1000, $weight);
        }
        return $result;
    }
}
