<?php

declare(strict_types=1);

namespace Componenta\I18n;

interface MessageCatalogueInterface
{
    /**
     * Return null only for a missing message; an empty string is a valid translation.
     * Implementations must not conceal malformed resources or I/O failures as misses.
     * @throws I18nExceptionInterface
     */
    public function find(string $id, Locale $locale, string $domain): ?string;
}
