<?php

declare(strict_types=1);

namespace Componenta\I18n;

/** Bounded in-process LRU of catalogue snapshots, including missing resources. */
final class MemoizingMessageLoader implements MessageLoaderInterface
{
    /** @var array<string, array<int|string, string>|null> */
    private array $entries = [];

    // An invalidation advances the epoch even if the resource is not cached yet.
    private object $epoch;

    public function __construct(private readonly MessageLoaderInterface $loader, private readonly int $capacity = 128)
    {
        if ($capacity < 1) {
            throw new \InvalidArgumentException('Cache capacity must be positive.');
        }
        $this->epoch = new \stdClass();
    }

    public function load(Locale $locale, string $domain): ?array
    {
        $key = $this->key($locale, $domain);
        if (array_key_exists($key, $this->entries)) {
            $value = $this->entries[$key];
            unset($this->entries[$key]);
        } else {
            $epoch = $this->epoch;
            $loaded = $this->loader->load($locale, $domain);
            $value = null;
            if ($loaded !== null) {
                $value = [];
                foreach ($loaded as $id => $message) {
                    $value[$id] = $message;
                }
            }
            // A source may suspend or reenter. Return its result to this caller,
            // but do not undo invalidation or replace a published snapshot.
            if ($epoch !== $this->epoch || array_key_exists($key, $this->entries)) {
                return $value;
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
        $this->epoch = new \stdClass();
        unset($this->entries[$this->key($locale, $domain)]);
    }

    public function clear(): void
    {
        $this->epoch = new \stdClass();
        $this->entries = [];
    }

    private function key(Locale $locale, string $domain): string
    {
        return $locale->tag . ':' . $domain;
    }
}
