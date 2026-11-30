<?php

declare(strict_types=1);

namespace Componenta\I18n;

interface MessageLoaderInterface
{
    /**
     * Load one flat catalogue. Null means the resource is absent; [] means an empty resource.
     * Every present entry must be a string, including the empty string.
     * Implementations must report malformed resources as errors, not misses.
     * @return array<int|string, string>|null
     * @throws I18nExceptionInterface
     */
    public function load(Locale $locale, string $domain): ?array;
}
