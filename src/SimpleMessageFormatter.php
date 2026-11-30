<?php

declare(strict_types=1);

namespace Componenta\I18n;

/** Named/positional braces, single-pass substitution, no ICU grammar. */
final readonly class SimpleMessageFormatter implements MessageFormatterInterface
{
    public function format(string $message, array $parameters, Locale $locale): string
    {
        $result = preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_.-]*|[0-9]+)\}/', static function (array $match) use ($parameters): string {
            $key = $match[1];
            if (!array_key_exists($key, $parameters)) {
                throw new FormattingException('Missing message parameter: ' . $key);
            }
            $value = $parameters[$key];
            if (!is_scalar($value) && !$value instanceof \Stringable && $value !== null) {
                throw new FormattingException('Unsupported message parameter: ' . $key);
            }
            try {
                return (string) $value;
            } catch (\Throwable $error) {
                throw new FormattingException('Cannot convert message parameter: ' . $key, previous: $error);
            }
        }, $message);
        if ($result === null) {
            throw new FormattingException('Message substitution failed.');
        }
        return $result;
    }
}
