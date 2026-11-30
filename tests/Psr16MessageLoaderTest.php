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


it('reloads from its source when a cache entry is malformed', function () {
    $cache = $this->createMock(CacheInterface::class);
    $cache->expects($this->once())->method('get')->willReturn(['a'=>42]);
    $cache->expects($this->once())->method('set')->with($this->isString(), ['a'=>'valid'], 60)->willReturn(true);
    $source = $this->createStub(MessageLoaderInterface::class);
    $source->method('load')->willReturn(['a'=>'valid']);

    expect((new Psr16MessageLoader($source, $cache, 'test', 60))->load(new Locale('en'), 'messages'))->toBe(['a'=>'valid']);
});

it('returns valid source messages even when cache persistence fails without an exception', function () {
    $source = $this->createStub(MessageLoaderInterface::class);
    $source->method('load')->willReturn(['a'=>'A']);
    $cache = $this->createStub(CacheInterface::class);
    $cache->method('get')->willReturn(null);
    $cache->method('set')->willReturn(false);

    expect((new Psr16MessageLoader($source, $cache, 'test'))->load(new Locale('en'), 'messages'))->toBe(['a'=>'A']);
});

it('does not hide exceptions during cache writes or invalidation', function (string $method) {
    $source = $this->createStub(MessageLoaderInterface::class);
    $source->method('load')->willReturn(['a'=>'A']);
    $cache = $this->createStub(CacheInterface::class);
    $cache->method('get')->willReturn(null);
    $cause = new class('Backend unavailable') extends RuntimeException implements CacheException {};
    $cache->method($method)->willThrowException($cause);
    $loader = new Psr16MessageLoader($source, $cache, 'test');
    try {
        if ($method === 'set') {
            $loader->load(new Locale('en'), 'messages');
        } else {
            $loader->invalidate(new Locale('en'), 'messages');
        }
        test()->fail('Expected catalogue exception');
    } catch (CatalogueException $error) {
        expect($error->getPrevious())->toBe($cause);
    }
})->with(['set','delete']);

it('requires a nonempty namespace and a positive or unspecified ttl', function (string $namespace, ?int $ttl) {
    expect(fn()=>new Psr16MessageLoader($this->createStub(MessageLoaderInterface::class), memoryPsrCache(), $namespace, $ttl))->toThrow(InvalidArgumentException::class);
})->with([['',1],['test',0],['test',-1]]);


it('separates catalogue identities even when namespace and domain contain separators', function () {
    $cache = memoryPsrCache();
    $source = new class implements MessageLoaderInterface {
        public int $calls = 0;
        public function load(Locale $locale, string $domain): ?array {
            return ['id'=>(string) ++$this->calls];
        }
    };
    $a = new Psr16MessageLoader($source, $cache, 'tenant');
    $b = new Psr16MessageLoader($source, $cache, 'tenant:en');
    $en = new Locale('en');
    $fr = new Locale('fr');

    expect($a->load($en,'fr:messages'))->toBe(['id'=>'1'])
        ->and($b->load($fr,'messages'))->toBe(['id'=>'2'])
        ->and($a->load($fr,'fr:messages'))->toBe(['id'=>'3'])
        ->and($a->load($en,'other'))->toBe(['id'=>'4'])
        ->and($a->load($en,'fr:messages'))->toBe(['id'=>'1'])
        ->and($b->load($fr,'messages'))->toBe(['id'=>'2']);
    expect($a->invalidate($en,'fr:messages'))->toBeTrue();
    expect($b->load($fr,'messages'))->toBe(['id'=>'2'])
        ->and($a->load($en,'fr:messages'))->toBe(['id'=>'5']);
});

it('passes the documented default ttl or a caller-supplied ttl to its cache backend', function (?int $ttl, bool $useDefault) {
    $source = $this->createStub(MessageLoaderInterface::class);
    $source->method('load')->willReturn(['a'=>'A']);
    $cache = $this->createMock(CacheInterface::class);
    $cache->method('get')->willReturn(null);
    $cache->expects($this->once())->method('set')->with($this->isString(), ['a'=>'A'], $ttl)->willReturn(true);
    $loader = $useDefault ? new Psr16MessageLoader($source,$cache,'test') : new Psr16MessageLoader($source,$cache,'test',$ttl);

    expect($loader->load(new Locale('en'),'messages'))->toBe(['a'=>'A']);
})->with([[3600,true],[1,false],[null,false]]);


it('owns a snapshot of a cache hit even if the backend returns referenced entries', function () {
    $value = 'cached';
    $source = $this->createMock(MessageLoaderInterface::class);
    $source->expects($this->never())->method('load');
    $cache = $this->createMock(CacheInterface::class);
    $cache->expects($this->never())->method('set');
    $cache->method('get')->willReturnCallback(static function () use (&$value): array {
        return ['id'=>&$value, 0=>'zero', '01'=>'leading zero', 'empty'=>''];
    });

    $loader = new Psr16MessageLoader($source,$cache,'test');
    $locale = new Locale('en');
    $snapshot = $loader->load($locale,'messages');
    $value = 'changed';

    expect($snapshot)->toBe(['id'=>'cached', 0=>'zero','01'=>'leading zero','empty'=>''])
        ->and($loader->load($locale,'messages'))->toBe(['id'=>'changed',0=>'zero','01'=>'leading zero','empty'=>'']);

    $snapshot['id'] = 'client';
    expect($value)->toBe('changed');
});

it('reloads a complete resource rather than retaining any valid prefix of a corrupt cache entry', function (mixed $invalid) {
    $source = $this->createMock(MessageLoaderInterface::class);
    $source->expects($this->once())->method('load')->willReturn(['before'=>'fresh','after'=>'','0'=>'zero']);
    $cache = $this->createMock(CacheInterface::class);
    $cache->method('get')->willReturn(['before'=>'stale','bad'=>$invalid,'after'=>'stale']);
    $cache->expects($this->once())->method('set')->with($this->isString(),['before'=>'fresh','after'=>'','0'=>'zero'],3600)->willReturn(true);

    $loader = new Psr16MessageLoader($source,$cache,'test');
    expect($loader->load(new Locale('en'),'messages'))->toBe(['before'=>'fresh','after'=>'','0'=>'zero']);
})->with([[null],[false],[42],[['nested'=>'value']],[new stdClass()]]);

it('does not persist any data when reloading a corrupt cache entry fails', function () {
    $cause = new CatalogueException('Source unavailable');
    $source = $this->createStub(MessageLoaderInterface::class);
    $source->method('load')->willThrowException($cause);
    $cache = $this->createMock(CacheInterface::class);
    $cache->method('get')->willReturn(['before'=>'stale','bad'=>42]);
    $cache->expects($this->never())->method('set');
    $loader = new Psr16MessageLoader($source,$cache,'test');

    try {
        $loader->load(new Locale('en'),'messages');
        test()->fail('Expected the source failure');
    } catch (CatalogueException $error) {
        expect($error)->toBe($cause);
    }
});

it('reports an unsuccessful persistent invalidation without deleting unrelated keys or reloading', function () {
    $source = $this->createMock(MessageLoaderInterface::class);
    $source->expects($this->never())->method('load');
    $cache = $this->createMock(CacheInterface::class);
    $cache->expects($this->once())->method('delete')->with($this->isString())->willReturn(false);
    $cache->expects($this->never())->method('clear');
    $loader = new Psr16MessageLoader($source,$cache,'test');

    expect($loader->invalidate(new Locale('en'),'messages'))->toBeFalse();
});


it('does not consume entries from a different cache key protocol', function () {
    $cache = memoryPsrCache();
    $foreignKey = hash('sha256', serialize(['tenant','en','messages']));
    $cache->set($foreignKey,['id'=>'Foreign data']);
    $source = $this->createMock(MessageLoaderInterface::class);
    $source->expects($this->once())->method('load')->willReturn(['id'=>'Correct data']);
    $loader = new Psr16MessageLoader($source,$cache,'tenant');
    $locale = new Locale('en');

    expect($loader->load($locale,'messages'))->toBe(['id'=>'Correct data'])
        ->and($loader->load($locale,'messages'))->toBe(['id'=>'Correct data'])
        ->and($loader->invalidate($locale,'messages'))->toBeTrue()
        ->and($cache->get($foreignKey))->toBe(['id'=>'Foreign data']);
});
