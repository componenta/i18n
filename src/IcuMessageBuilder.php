<?php

declare(strict_types=1);

namespace Componenta\I18n;

/**
 * Builds ICU patterns from trusted pattern fragments.
 * Argument and selector syntax is validated; fragments are not escaped.
 * Validate the completed pattern with IcuMessageFormatter::validate().
 */
final class IcuMessageBuilder
{
    // ICU MessagePattern uses a 16-bit part length and a signed 16-bit
    // positional argument number. Its decimal parser has a 128-byte buffer.
    private const int MAX_IDENTIFIER_LENGTH = 65535;
    private const int MAX_ARGUMENT_NUMBER = 32767;
    private const int MAX_NUMBER_LENGTH = 127;

    /** @param array<int|string, string> $cases */
    public static function select(string $argument, array $cases): string
    {
        return self::build($argument, 'select', $cases, 0);
    }

    /** @param array<string, string> $cases */
    public static function plural(string $argument, array $cases, int $offset = 0): string
    {
        return self::build($argument, 'plural', $cases, $offset);
    }

    /** @param array<string, string> $cases */
    public static function ordinal(string $argument, array $cases, int $offset = 0): string
    {
        return self::build($argument, 'selectordinal', $cases, $offset);
    }

    /** @param array<int|string, mixed> $cases */
    private static function build(string $argument, string $type, array $cases, int $offset): string
    {
        if (strlen($argument) > self::MAX_IDENTIFIER_LENGTH
            || preg_match('/\A(?:[A-Za-z_][A-Za-z0-9_]*|0|[1-9][0-9]*)\z/D', $argument) !== 1
            || (is_numeric($argument) && (int) $argument > self::MAX_ARGUMENT_NUMBER)) {
            throw new FormattingException('Invalid ICU argument identifier.');
        }
        if ($offset < 0) {
            throw new FormattingException('ICU offset cannot be negative.');
        }
        if (!array_key_exists('other', $cases)) {
            throw new FormattingException('An ICU other branch is required.');
        }

        $branches = [];
        $exact = [];
        foreach ($cases as $selector => $fragment) {
            if (!is_string($fragment)) {
                throw new FormattingException('ICU branch fragments must be strings.');
            }
            $selector = (string) $selector;
            if ($type === 'select') {
                if (strlen($selector) > self::MAX_IDENTIFIER_LENGTH
                    || preg_match('/\A[A-Za-z0-9_]+\z/D', $selector) !== 1) {
                    throw new FormattingException('Invalid ICU select selector.');
                }
            } elseif (!in_array($selector, ['zero', 'one', 'two', 'few', 'many', 'other'], true)) {
                if (strlen($selector) - 1 > self::MAX_NUMBER_LENGTH
                    || preg_match('/\A=-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?\z/D', $selector) !== 1) {
                    throw new FormattingException('Invalid ICU plural selector.');
                }
                $number = (float) substr($selector, 1);
                $key = pack('d', $number == 0.0 ? 0.0 : $number);
                if (!is_finite($number) || isset($exact[$key])) {
                    throw new FormattingException('Nonfinite or duplicate exact ICU plural selector.');
                }
                $exact[$key] = true;
            }
            $branches[] = $selector . '{' . $fragment . '}';
        }

        return '{' . $argument . ', ' . $type . ', '
            . ($offset === 0 ? '' : 'offset:' . $offset . ' ')
            . implode(' ', $branches) . '}';
    }
}
