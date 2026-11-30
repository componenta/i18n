<?php

declare(strict_types=1);

use Componenta\I18n\{CatalogueException, Locale, MessageLoaderInterface, Psr16MessageLoader};
use Psr\SimpleCache\{CacheInterface, CacheException};

function memoryPsrCache(): CacheInterface
{
    return new class implements CacheInterface {
        private array $entries = [];
        public function get(string $key, mixed $default = null): mixed { return $this->entries[$key] ?? $default; }
        public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool {
            if (strlen($key) > 64 || preg_match('/[{}()\/\\\\@:]/', $key)) {
                throw new RuntimeException('Nonportable cache key');
            }
            $this->entries[$key] = $value;
            return true;
        }
        public function delete(string $key): bool { unset($this->entries[$key]); return true; }
        public function clear(): bool { $this->entries = []; return true; }
        public function getMultiple(iterable $keys, mixed $default = null): iterable {
            foreach ($keys as $key) yield $key => $this->get($key, $default);
        }
        public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool {
            foreach ($values as $key => $value) $this->set($key, $value, $ttl);
            return true;
        }
        public function deleteMultiple(iterable $keys): bool {
            foreach ($keys as $key) $this->delete($key);
            return true;
        }
        public function has(string $key): bool { return array_key_exists($key, $this->entries); }
    };
}

it('isolates source namespaces and invalidates only the selected resource', function () {
    $cache = memoryPsrCache();
    $cache->set('unrelated', 'keep');
    $source = new class implements MessageLoaderInterface {
        public string $value = 'initial';
        public function load(Locale $locale, string $domain): ?array {
            return ['id' => &$this->value];
        }
    };
    $locale = new Locale('en');
    $a = new Psr16MessageLoader($source, $cache, 'source:A@release/1');
    $b = new Psr16MessageLoader($source, $cache, 'source:B@release/1');
    $first = $a->load($locale, 'messages');
    $first['id'] = 'external';
    $source->value = 'second';

    expect($a->load($locale,'messages'))->toBe(['id'=>'initial'])
        ->and($b->load($locale,'messages'))->toBe(['id'=>'second'])
        ->and($a->invalidate($locale,'messages'))->toBeTrue();
    $source->value = 'third';
    expect($a->load($locale,'messages'))->toBe(['id'=>'third'])
        ->and($b->load($locale,'messages'))->toBe(['id'=>'second'])
        ->and($cache->get('unrelated'))->toBe('keep');
});

it('does not persist resource absence but does persist an empty catalogue', function () {
    $source = new class implements MessageLoaderInterface {
        public ?array $result = null;
        public function load(Locale $locale, string $domain): ?array { return $this->result; }
    };
    $loader = new Psr16MessageLoader($source, memoryPsrCache(), 'test');
    $locale = new Locale('en');

    expect($loader->load($locale, 'messages'))->toBeNull();
    $source->result = [];
    expect($loader->load($locale, 'messages'))->toBe([]);
    $source->result = ['a'=>'new'];
    expect($loader->load($locale, 'messages'))->toBe([]);
});

it('maps cache failures into the catalogue exception contract', function () {
    $source = $this->createStub(MessageLoaderInterface::class);
    $cache = $this->createStub(CacheInterface::class);
    $error = new class('Cache failed') extends RuntimeException implements CacheException {};
    $cache->method('get')->willThrowException($error);
    $loader = new Psr16MessageLoader($source, $cache, 'test');

    try {
        $loader->load(new Locale('en'), 'messages');
        test()->fail('Expected a catalogue exception');
    } catch (CatalogueException $exception) {
        expect($exception->getPrevious())->toBe($error);
    }
});
