<?php

declare(strict_types=1);

namespace Componenta\I18n;

interface MissingTranslationHandlerInterface
{
    /** @throws I18nExceptionInterface */
    public function handle(string $id, Locale $locale, string $domain): string;
}
