<?php

declare(strict_types=1);

namespace Componenta\I18n;

/** Native ICU only. No silent fallback after syntax or formatting failures. */
final class IcuMessageFormatter implements MessageFormatterInterface
{
    /** @var array<string, \MessageFormatter> */
    private array $cache = [];

    public function __construct(private readonly int $cacheCapacity = 64)
    {
        if ($cacheCapacity < 0) {
            throw new \InvalidArgumentException('ICU cache capacity cannot be negative.');
        }
        if (!extension_loaded('intl')) {
            throw new FormattingException('The intl extension is required for ICU formatting.');
        }
    }

    /** Compile and validate ICU syntax without requiring argument values. */
    public function validate(string $message, Locale $locale): void
    {
        $this->createFormatter($message, $locale);
    }

    #[\Override]
    public function format(string $message, array $parameters, Locale $locale): string
    {
        $key = $locale->tag . "\0" . date_default_timezone_get() . "\0" . $message;
        $formatter = $this->cache[$key] ?? $this->createFormatter($message, $locale);
        // Do not share an active formatter across reentrant calls.
        unset($this->cache[$key]);

        try {
            $result = $formatter->format($parameters);
            if ($result === false) {
                throw new FormattingException($formatter->getErrorMessage());
            }
        } catch (\IntlException|\ValueError|\TypeError $error) {
            throw new FormattingException('ICU message formatting failed.', previous: $error);
        }

        if ($this->cacheCapacity > 0) {
            unset($this->cache[$key]);
            $this->cache[$key] = $formatter;
            if (count($this->cache) > $this->cacheCapacity) {
                array_shift($this->cache);
            }
        }
        return $result;
    }

    private function createFormatter(string $message, Locale $locale): \MessageFormatter
    {
        try {
            return new \MessageFormatter($locale->tag, $message);
        } catch (\IntlException|\ValueError|\TypeError $error) {
            throw new FormattingException('Invalid ICU message pattern.', previous: $error);
        }
    }
}
