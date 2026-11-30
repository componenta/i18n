<?php

declare(strict_types=1);

namespace Componenta\I18n;

/** Bounded in-process LRU of catalogue snapshots, including missing resources. */
final class MemoizingMessageLoader implements MessageLoaderInterface
{
    /** @var array<string, array<int|string, string>|null> */
    private array $entries = [];

    /**
     * A pending group exists only until its first successful publication,
     * invalidation, or the completion of all its failed loads.
     *
     * @var array<string, array{token: \stdClass, active: int}>
     */
    private array $pending = [];

    public function __construct(private readonly MessageLoaderInterface $loader, private readonly int $capacity = 128)
    {
        if ($capacity < 1) {
            throw new \InvalidArgumentException('Cache capacity must be positive.');
        }
    }

    public function __clone(): void
    {
        $this->pending = [];
    }

    #[\Override]
    public function load(Locale $locale, string $domain): ?array
    {
        $key = $this->key($locale, $domain);
        if (array_key_exists($key, $this->entries)) {
            $value = $this->entries[$key];
            unset($this->entries[$key]);
        } else {
            $this->pending[$key] ??= ['token' => new \stdClass(), 'active' => 0];
            $token = $this->pending[$key]['token'];
            ++$this->pending[$key]['active'];

            try {
                $loaded = $this->loader->load($locale, $domain);
                $value = null;
                if ($loaded !== null) {
                    $value = [];
                    foreach ($loaded as $id => $message) {
                        $value[$id] = $message;
                    }
                }

                // A newer group may already have published and been evicted.
                // The token, not current cache membership, controls publication.
                if (!$this->claimPublication($key, $token)) {
                    return $value;
                }
            } finally {
                $this->releasePending($key, $token);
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
        $key = $this->key($locale, $domain);
        unset($this->pending[$key], $this->entries[$key]);
    }

    public function clear(): void
    {
        $this->pending = [];
        $this->entries = [];
    }

    private function claimPublication(string $key, \stdClass $token): bool
    {
        if (!isset($this->pending[$key]) || $this->pending[$key]['token'] !== $token) {
            return false;
        }

        unset($this->pending[$key]);
        return true;
    }

    private function releasePending(string $key, \stdClass $token): void
    {
        if (!isset($this->pending[$key]) || $this->pending[$key]['token'] !== $token) {
            return;
        }

        if (--$this->pending[$key]['active'] === 0) {
            unset($this->pending[$key]);
        }
    }

    private function key(Locale $locale, string $domain): string
    {
        return $locale->tag . ':' . $domain;
    }
}
