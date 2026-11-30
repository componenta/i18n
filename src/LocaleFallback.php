<?php

declare(strict_types=1);

namespace Componenta\I18n;

/** RFC 4647 lookup-style truncation followed by configured defaults. */
final readonly class LocaleFallback implements LocaleFallbackInterface
{
    /** @var list<Locale> */
    private array $defaults;

    public function __construct(Locale ...$defaults)
    {
        $this->defaults = array_values($defaults);
    }

    public function resolve(Locale $locale): iterable
    {
        $seen = [$locale->tag => true];
        foreach ([$locale, ...$this->defaults] as $candidate) {
            $parts = explode('-', $candidate->tag);
            while ($parts !== []) {
                $tag = implode('-', $parts);
                try {
                    $next = new Locale($tag);
                } catch (InvalidLocaleException) {
                    $next = null;
                }
                if ($next !== null && !isset($seen[$next->tag])) {
                    $seen[$next->tag] = true;
                    yield $next;
                }
                array_pop($parts);
                if ($parts !== [] && strlen((string) end($parts)) === 1) {
                    array_pop($parts);
                }
            }
        }
    }
}
