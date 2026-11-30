<?php

declare(strict_types=1);

namespace Componenta\I18n;

use Componenta\I18n\Internal\LanguageRangeLookup;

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
            if (!isset($seen[$candidate->tag])) {
                $seen[$candidate->tag] = true;
                yield $candidate;
            }
            foreach (LanguageRangeLookup::parents($candidate->tag) as $tag) {
                try {
                    $next = new Locale($tag);
                } catch (InvalidLocaleException) {
                    continue;
                }
                if (!isset($seen[$next->tag])) {
                    $seen[$next->tag] = true;
                    yield $next;
                }
            }
        }
    }
}
