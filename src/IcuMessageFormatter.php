<?php

declare(strict_types=1);

namespace Componenta\I18n;

/** Native ICU only. No silent fallback after syntax or formatting failures. */
final readonly class IcuMessageFormatter implements MessageFormatterInterface
{
    public function __construct()
    {
        if (!extension_loaded('intl')) {
            throw new FormattingException('The intl extension is required for ICU formatting.');
        }
    }

    public function format(string $message, array $parameters, Locale $locale): string
    {
        try {
            $formatter = new \MessageFormatter($locale->tag, $message);
            $result = $formatter->format($parameters);
            if ($result === false) {
                throw new FormattingException($formatter->getErrorMessage());
            }
            return $result;
        } catch (\IntlException|\ValueError|\TypeError $error) {
            throw new FormattingException('ICU message formatting failed.', previous: $error);
        }
    }
}
