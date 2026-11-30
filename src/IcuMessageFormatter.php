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

    /** A cloned formatter owns its compiled native instances independently. */
    public function __clone(): void
    {
        $this->cache = [];
    }

    /** Compile and validate ICU syntax without requiring argument values. */
    public function validate(string $message, Locale $locale): void
    {
        $this->createFormatter($message, $locale);
    }

    #[\Override]
    public function format(string $message, array $parameters, Locale $locale): string
    {
        // Native ICU converts arguments before setting its timezone. Object
        // conversions may execute arbitrary PHP code, including changing it.
        // Do not reuse or publish native formatters for such calls.
        $key = null;
        if ($this->cacheCapacity > 0 && $this->isCacheable($parameters)) {
            $key = $locale->tag . "\0" . date_default_timezone_get() . "\0" . $message;
        }
        $formatter = $key === null
            ? $this->createFormatter($message, $locale)
            : ($this->cache[$key] ?? $this->createFormatter($message, $locale));
        if ($key !== null) {
            unset($this->cache[$key]);
        }

        try {
            $result = $formatter->format($parameters);
        } catch (\Throwable $error) {
            // Native ICU may invoke user-defined argument conversions.
            throw new FormattingException('ICU message formatting failed.', previous: $error);
        }
        if ($result === false) {
            throw new FormattingException($formatter->getErrorMessage());
        }

        if ($key !== null) {
            unset($this->cache[$key]);
            $this->cache[$key] = $formatter;
            if (count($this->cache) > $this->cacheCapacity) {
                array_shift($this->cache);
            }
        }
        return $result;
    }

    /** @param array<int|string, mixed> $parameters */
    private function isCacheable(array $parameters): bool
    {
        foreach ($parameters as $parameter) {
            if ($parameter !== null && !is_scalar($parameter)) {
                return false;
            }
        }
        return true;
    }

    private function createFormatter(string $message, Locale $locale): \MessageFormatter
    {
        try {
            return new \MessageFormatter($locale->tag, $message);
        } catch (\Throwable $error) {
            // intl.error_level may invoke an application error handler before
            // the native constructor can throw its usual IntlException.
            throw new FormattingException('Cannot compile ICU message for the requested locale.', previous: $error);
        }
    }
}
