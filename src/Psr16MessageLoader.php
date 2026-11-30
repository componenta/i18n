<?php

declare(strict_types=1);

namespace Componenta\I18n;

use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\CacheException;

/** Persistent cache of successful resources. Namespace must identify source and deployment revision. */
final readonly class Psr16MessageLoader implements MessageLoaderInterface
{
    public function __construct(
        private MessageLoaderInterface $loader,
        private CacheInterface $cache,
        private string $namespace,
        private ?int $ttl = 3600,
    ) {
        if ($namespace === '' || ($ttl !== null && $ttl < 1)) {
            throw new \InvalidArgumentException('Expected a namespace and positive TTL or null.');
        }
    }

    public function load(Locale $locale, string $domain): ?array
    {
        $key = $this->key($locale, $domain);
        try {
            $cached = $this->cache->get($key);
        } catch (CacheException $error) {
            throw new CatalogueException('Catalogue cache read failed.', previous: $error);
        }
        if (is_array($cached)) {
            $snapshot = [];
            $valid = true;
            foreach ($cached as $id => $message) {
                if (!is_string($message)) {
                    $valid = false;
                    break;
                }
                $snapshot[$id] = $message;
            }
            if ($valid) {
                return $snapshot;
            }
        }
        $messages = $this->loader->load($locale, $domain);
        if ($messages !== null) {
            $messages = array_map(static fn(string $message): string => $message, $messages);
            try {
                $this->cache->set($key, $messages, $this->ttl);
            } catch (CacheException $error) {
                throw new CatalogueException('Catalogue cache write failed.', previous: $error);
            }
        }
        return $messages;
    }

    public function invalidate(Locale $locale, string $domain): bool
    {
        try {
            return $this->cache->delete($this->key($locale, $domain));
        } catch (CacheException $error) {
            throw new CatalogueException('Catalogue cache invalidation failed.', previous: $error);
        }
    }

    private function key(Locale $locale, string $domain): string
    {
        // Frame each arbitrary string independently and isolate this package's keys.
        return hash('sha256', serialize(['componenta/i18n/catalogue/v1', $this->namespace, $locale->tag, $domain]));
    }
}
