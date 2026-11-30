<?php

declare(strict_types=1);

namespace Componenta\I18n;

/** Bounded in-process LRU of catalogue snapshots, including missing resources. */
final class MemoizingMessageLoader implements MessageLoaderInterface
{
    /** @var array<string, array<int|string, string>|null> */
    private array $entries = [];

    public function __construct(private readonly MessageLoaderInterface $loader, private readonly int $capacity = 128)
    {
        if ($capacity < 1) {
            throw new \InvalidArgumentException('Cache capacity must be positive.');
        }
    }

    public function load(Locale $locale, string $domain): ?array
    {
        $key = $this->key($locale, $domain);
        if (array_key_exists($key, $this->entries)) {
            $value = $this->entries[$key];
            unset($this->entries[$key]);
        } else {
            $loaded = $this->loader->load($locale, $domain);
            $value = null;
            if ($loaded !== null) {
                $value = [];
                foreach ($loaded as $id => $message) {
                    $value[$id] = $message;
                }
            }
        }
        $this->entries[$key] = $value;
        if (count($this->entries) > $this->capacity) {
            array_shift($this->entries);
        }
        return $value;
    }

    public function invalidate(Locale $locale, string $domain): void
    {
        unset($this->entries[$this->key($locale, $domain)]);
    }

    public function clear(): void
    {
        $this->entries = [];
    }

    private function key(Locale $locale, string $domain): string
    {
        return $locale->tag . ':' . $domain;
    }
}
