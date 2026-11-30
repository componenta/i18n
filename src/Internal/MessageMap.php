<?php

declare(strict_types=1);

namespace Componenta\I18n\Internal;

use Componenta\I18n\CatalogueException;

/** @internal */
final class MessageMap
{
    /**
     * Copy a flat map without retaining scalar references or coercing values.
     *
     * @param array<array-key, mixed> $messages
     * @return array<int|string, string>
     * @throws CatalogueException
     */
    public static function snapshot(array $messages): array
    {
        $result = [];
        foreach ($messages as $id => $message) {
            if (!is_string($message)) {
                throw new CatalogueException('Expected a string message: ' . $id);
            }
            $result[$id] = $message;
        }
        return $result;
    }

    /**
     * Inspect only the selected entry, without scanning the entire resource.
     *
     * @param array<array-key, mixed>|null $messages
     * @throws CatalogueException
     */
    public static function find(?array $messages, string $id): ?string
    {
        if ($messages === null || !array_key_exists($id, $messages)) {
            return null;
        }

        $message = $messages[$id];
        if (!is_string($message)) {
            throw new CatalogueException('Expected a string message: ' . $id);
        }

        return $message;
    }

    /**
     * Flatten nested maps into dotted identifiers. Ambiguous keys and non-string
     * leaves are errors. A depth bound rejects recursive PHP arrays.
     * @param array<array-key, mixed> $messages
     * @return array<int|string, string>
     */
    public static function flatten(array $messages): array
    {
        $result = [];
        self::walk($messages, '', $result, 0);
        return $result;
    }

    /**
     * @param array<array-key, mixed> $messages
     * @param array<int|string, string> $result
     */
    private static function walk(array $messages, string $prefix, array &$result, int $depth): void
    {
        if ($depth > 64) {
            throw new CatalogueException('Catalogue nesting limit exceeded.');
        }
        foreach ($messages as $key => $value) {
            $key = (string) $key;
            if ($key === '' || str_starts_with($key, '.') || str_ends_with($key, '.') || str_contains($key, '..')) {
                throw new CatalogueException('Invalid catalogue message identifier.');
            }
            $id = $prefix . $key;
            if (is_array($value)) {
                self::walk($value, $id . '.', $result, $depth + 1);
            } elseif (!is_string($value)) {
                throw new CatalogueException('Catalogue messages must be strings or nested maps.');
            } elseif (array_key_exists($id, $result)) {
                throw new CatalogueException('Duplicate flattened message identifier: ' . $id);
            } else {
                $result[$id] = $value;
            }
        }
    }
}
