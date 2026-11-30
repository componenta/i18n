<?php

declare(strict_types=1);

namespace Componenta\I18n;

/**
 * A well-formed BCP 47 language tag, normalized in case, not registry-validated.
 * No ICU locale IDs, underscores or surrounding whitespace are accepted.
 */
final readonly class Locale implements \Stringable
{
    public string $tag;

    public function __construct(string $tag)
    {
        $lower = strtolower($tag);
        if (in_array($lower, [
            'en-gb-oed', 'i-ami', 'i-bnn', 'i-default', 'i-enochian', 'i-hak',
            'i-klingon', 'i-lux', 'i-mingo', 'i-navajo', 'i-pwn', 'i-tao',
            'i-tay', 'i-tsu', 'sgn-be-fr', 'sgn-be-nl', 'sgn-ch-de',
            'art-lojban', 'cel-gaulish', 'no-bok', 'no-nyn', 'zh-guoyu',
            'zh-hakka', 'zh-min', 'zh-min-nan', 'zh-xiang',
        ], true)) {
            $this->tag = $lower;
            return;
        }
        if (preg_match('/\Ax(?:-[a-z0-9]{1,8})++\z/D', $lower) === 1) {
            $this->tag = $lower;
            return;
        }

        // Repeated subtag groups cannot consume a following singleton or
        // delimiter. Possessive repetitions avoid exhausting PCRE's stack on
        // long, otherwise well-formed private-use and extension sequences.
        $pattern = '/\A(?<language>[a-z]{2,3}(?:-[a-z]{3}){0,3}|[a-z]{4}|[a-z]{5,8})'
            . '(?:-(?<script>[a-z]{4}))?(?:-(?<region>[a-z]{2}|[0-9]{3}))?'
            . '(?<variants>(?:-(?:[a-z0-9]{5,8}|[0-9][a-z0-9]{3}))*+)'
            . '(?<extensions>(?:-[0-9a-wy-z](?:-[a-z0-9]{2,8})++)*+)'
            . '(?<private>(?:-x(?:-[a-z0-9]{1,8})++)?)\z/D';
        if (preg_match($pattern, $lower, $parts, PREG_UNMATCHED_AS_NULL) !== 1) {
            throw new InvalidLocaleException('Expected a well-formed BCP 47 language tag.');
        }

        $variants = $parts['variants'] === '' ? [] : explode('-', substr($parts['variants'], 1));
        $singletons = array_values(array_filter(explode('-', $parts['extensions']), static fn(string $part): bool => strlen($part) === 1));
        if (count($variants) !== count(array_unique($variants)) || count($singletons) !== count(array_unique($singletons))) {
            throw new InvalidLocaleException('Duplicate BCP 47 variant or extension singleton.');
        }

        $this->tag = $parts['language']
            . ($parts['script'] === null ? '' : '-' . ucfirst($parts['script']))
            . ($parts['region'] === null ? '' : '-' . strtoupper($parts['region']))
            . $parts['variants'] . $parts['extensions'] . $parts['private'];
    }

    /** @return array{tag: string} */
    public function __serialize(): array
    {
        return ['tag' => $this->tag];
    }

    /**
     * Reapply the same invariant when restoring a persisted value.
     *
     * @param array<array-key, mixed> $data
     * @throws InvalidLocaleException
     */
    public function __unserialize(array $data): void
    {
        if (count($data) !== 1 || !isset($data['tag']) || !is_string($data['tag'])) {
            throw new InvalidLocaleException('Invalid serialized locale.');
        }

        $this->__construct($data['tag']);
    }

    public function __toString(): string
    {
        return $this->tag;
    }

    public function equals(self $other): bool
    {
        return $this->tag === $other->tag;
    }
}
