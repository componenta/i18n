<?php

declare(strict_types=1);

namespace Componenta\I18n;

final class ReturnIdMissingTranslationHandler implements MissingTranslationHandlerInterface
{
    public function handle(string $id, Locale $locale, string $domain): string
    {
        return $id;
    }
}
