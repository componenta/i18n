<?php
declare(strict_types=1);

use Componenta\I18n\{CatalogueException, CompositeMessageLoader, JsonMessageLoader, Locale, LoaderMessageCatalogue, MemoizingMessageLoader, MessageLoaderInterface, PhpMessageLoader};

beforeEach(function () {
    $this->root = sys_get_temp_dir() . '/i18n-' . bin2hex(random_bytes(12));
    mkdir($this->root . '/en', 0700, true);
});
afterEach(function () {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) {
        if ($entry->isDir() && !$entry->isLink()) { rmdir($entry->getPathname()); }
        else { unlink($entry->getPathname()); }
    }
    rmdir($this->root);
});

it('loads and overlays individual JSON and trusted PHP keys', function () {
    file_put_contents($this->root . '/en/messages.json', '{"a":"","profile":{"name":"Name"}}');
    file_put_contents($this->root . '/en/messages.php', "<?php return ['a'=>'fallback','b'=>'B'];");
    $loader = new CompositeMessageLoader(new JsonMessageLoader($this->root), new PhpMessageLoader($this->root));
    $catalogue = new LoaderMessageCatalogue($loader);
    $locale = new Locale('en');
    expect($catalogue->find('a',$locale,'messages'))->toBe('')
        ->and($catalogue->find('profile.name',$locale,'messages'))->toBe('Name')
        ->and($catalogue->find('b',$locale,'messages'))->toBe('B')
        ->and($loader->load($locale,'missing'))->toBeNull();
});

it('rejects malformed catalogues and distinguishes an empty resource', function (string $json) {
    file_put_contents($this->root . '/en/messages.json', $json);
    expect(fn()=>(new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))->toThrow(CatalogueException::class);
})->with(['[1]','{"x":3}','{"x":["value"]}','{"a.b":"A","a":{"b":"B"}}','{','null']);

it('preserves an empty object', function () {
    file_put_contents($this->root . '/en/messages.json', '{}');
    expect((new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))->toBe([]);
});

it('rejects traversal before file access', function (string $domain) {
    expect(fn()=>(new PhpMessageLoader($this->root))->load(new Locale('en'),$domain))->toThrow(CatalogueException::class);
})->with(['../secret','a/../../secret','/etc/passwd','a\\b','a..b',"a\0b"]);

it('rejects symlinks pointing outside the root', function () {
    $external = tempnam(sys_get_temp_dir(), 'i18n-external');
    try {
        file_put_contents($external,'{"a":"outside"}');
        if (!symlink($external,$this->root . '/en/messages.json')) {
            $this->markTestSkipped('Symlinks unavailable');
        }
        expect(fn()=>(new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))->toThrow(CatalogueException::class);
    } finally { unlink($external); }
});

it('memoizes misses, bounds the cache and invalidates one resource', function () {
    $loader = new class implements MessageLoaderInterface {
        public int $calls = 0;
        public function load(Locale $locale, string $domain): ?array {
            ++$this->calls;
            return $domain === 'missing' ? null : ['key'=>$domain];
        }
    };
    $cache = new MemoizingMessageLoader($loader, 2);
    $locale = new Locale('en');
    expect($cache->load($locale,'missing'))->toBeNull();
    $cache->load($locale,'missing');
    expect($loader->calls)->toBe(1);
    $cache->load($locale,'a'); $cache->load($locale,'missing'); $cache->load($locale,'b');
    expect($loader->calls)->toBe(3);
    $cache->load($locale,'a');
    expect($loader->calls)->toBe(4);
    $cache->invalidate($locale,'a'); $cache->load($locale,'a');
    expect($loader->calls)->toBe(5);
});


it('owns its cached snapshot even when a source supplies PHP reference entries', function () {
    $source = new class implements MessageLoaderInterface {
        public string $value = 'original';
        public function load(Locale $locale, string $domain): ?array {
            return ['id' => &$this->value];
        }
    };
    $cache = new MemoizingMessageLoader($source);
    $locale = new Locale('en');

    $first = $cache->load($locale, 'messages');
    $source->value = 'modified';
    expect($cache->load($locale, 'messages'))->toBe(['id'=>'original']);

    $first['id'] = 'external';
    expect($cache->load($locale, 'messages'))->toBe(['id'=>'original'])
        ->and($source->value)->toBe('modified');
});

it('composes independent catalogue snapshots', function () {
    $source = new class implements MessageLoaderInterface {
        public string $value = 'original';
        public function load(Locale $locale, string $domain): ?array {
            return ['id' => &$this->value];
        }
    };
    $result = (new CompositeMessageLoader($source))->load(new Locale('en'), 'messages');
    $source->value = 'modified';

    expect($result)->toBe(['id'=>'original']);
    $result['id'] = 'external';
    expect($source->value)->toBe('modified');
});
