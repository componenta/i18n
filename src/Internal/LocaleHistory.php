<?php

declare(strict_types=1);

namespace Componenta\I18n\Internal;

/**
 * An exact set of already visited normalized language tags.
 *
 * Long descending fallback chains share the storage of a representative
 * prefix. A fingerprint indexes candidate entries; it is never sufficient
 * to establish equality.
 *
 * @internal
 */
final class LocaleHistory
{
    private const int SHORT_TAG_LIMIT = 255;

    /** @var array<string, true> */
    private array $short = [];

    /** @var array<string, list<array{string, int}>> */
    private array $long = [];

    private string $representative = '';

    /** True when a previously unseen normalized tag has been added. */
    public function add(string $tag): bool
    {
        $length = strlen($tag);
        if ($length <= self::SHORT_TAG_LIMIT) {
            if (isset($this->short[$tag])) {
                return false;
            }
            $this->short[$tag] = true;
            return true;
        }

        $fingerprint = hash('xxh128', $tag, true);
        foreach ($this->long[$fingerprint] ?? [] as [$representative, $size]) {
            if ($size === $length && strncmp($representative, $tag, $length) === 0) {
                return false;
            }
        }

        if (strlen($this->representative) < $length
            || strncmp($this->representative, $tag, $length) !== 0) {
            $this->representative = $tag;
        }

        // PHP strings are copy-on-write. Entries keep the same immutable
        // backing string while the representative covers their entire prefix.
        $this->long[$fingerprint][] = [$this->representative, $length];

        return true;
    }
}
