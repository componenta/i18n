<?php

declare(strict_types=1);

namespace Componenta\I18n;

interface TranslatorInterface
{
    /**
     * Translate without changing the locale of this or any subsequent call.
     * @param array<int|string, mixed> $parameters
     * @throws I18nExceptionInterface
     */
    public function translate(string $id, array $parameters = [], ?Locale $locale = null, string $domain = 'messages'): string;
}
