<?php

declare(strict_types=1);

namespace Componenta\I18n;

final class StrictMissingTranslationHandler implements MissingTranslationHandlerInterface
{
    public function handle(string $id, Locale $locale, string $domain): string
    {
        throw new TranslationNotFoundException($id, $locale, $domain);
    }
}
