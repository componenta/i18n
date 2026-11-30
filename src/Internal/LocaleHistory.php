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

    /** @var array<string, list<array{string, int}>> */
    private array $long = [];

    private string $representative = '';

    /** @param array<string, true> $short */
    private function __construct(private array $short) {}

    /**
     * Ordinary short-tag histories are plain sets; allocate compact storage
     * only when a long tag occurs. True indicates a previously unseen tag.
     *
     * @param array<string, true>|self $history
     * @param-out array<string, true>|self $history
     */
    public static function add(array|self &$history, string $tag): bool
    {
        $length = strlen($tag);
        if (is_array($history)) {
            if (isset($history[$tag])) {
                return false;
            }
            if ($length <= self::SHORT_TAG_LIMIT) {
                $history[$tag] = true;
                return true;
            }
            $history = new self($history);
        }

        return $history->remember($tag, $length);
    }

    private function remember(string $tag, int $length): bool
    {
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
