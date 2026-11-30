<?php

declare(strict_types=1);

namespace Componenta\I18n;

interface MessageFormatterInterface
{
    /**
     * Format a message using the locale of the resolved catalogue entry.
     * Failures converting supported argument values are reported through the
     * formatting exception contract; implementations may support different
     * message grammars and parameter types.
     * @param array<int|string, mixed> $parameters
     * @throws I18nExceptionInterface
     */
    public function format(string $message, array $parameters, Locale $locale): string;
}
