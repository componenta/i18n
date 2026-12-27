<?php
declare(strict_types=1);

use Componenta\I18n\{CatalogueException, CompositeMessageLoader, JsonMessageLoader, Locale, LoaderMessageCatalogue, MemoizingMessageLoader, MessageLoaderInterface, PhpMessageLoader};

/** Keep an unavailable symlink privilege a skip even under PHPUnit's warning handler. */
function createCatalogueTestLink(string $target, string $link): bool
{
    set_error_handler(static fn (): bool => true, E_WARNING);
    try {
        return symlink($target, $link);
    } finally {
        restore_error_handler();
    }
}

beforeEach(function () {
    $this->root = sys_get_temp_dir() . '/i18n-' . bin2hex(random_bytes(12));
    mkdir($this->root . '/en', 0700, true);
    $this->directoryLinks = [];
});
afterEach(function () {
    // Remove known directory symlinks explicitly before walking the tree.
    // is_dir() alone cannot distinguish a dangling directory link.
    clearstatcache(true);
    foreach (array_reverse($this->directoryLinks) as $link) {
        if (is_link($link)) {
            if (PHP_OS_FAMILY === 'Windows') {
                rmdir($link);
            } else {
                unlink($link);
            }
        }
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $entry) {
        $path = $entry->getPathname();
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($path);
        } else {
            unlink($path);
        }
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
        if (!createCatalogueTestLink($external, $this->root . '/en/messages.json')) {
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


it('requires an explicit accessible catalogue root', function (string $path) {
    expect(fn()=>new JsonMessageLoader($path))->toThrow(CatalogueException::class)
        ->and(fn()=>new PhpMessageLoader($path))->toThrow(CatalogueException::class);
})->with(['', "invalid\0root"]);

it('rejects a regular file as a catalogue root', function () {
    file_put_contents($this->root . '/file', 'not a directory');

    expect(fn()=>new JsonMessageLoader($this->root . '/file'))->toThrow(CatalogueException::class);
});

it('distinguishes an invalid locale directory from a missing one', function () {
    file_put_contents($this->root . '/fr', 'not a directory');
    $loader = new JsonMessageLoader($this->root);

    expect($loader->load(new Locale('de'), 'messages'))->toBeNull()
        ->and(fn()=>$loader->load(new Locale('fr'), 'messages'))->toThrow(CatalogueException::class);
});

it('rejects an overlong locale filesystem component without limiting language tags globally', function () {
    $locale = new Locale('en-x-' . implode('-', array_fill(0, 40, 'abcdefgh')));
    $loader = new JsonMessageLoader($this->root);

    expect(fn()=>$loader->load($locale, 'messages'))->toThrow(CatalogueException::class);
});

it('rejects a dangling locale directory or catalogue symlink', function () {
    $this->directoryLinks[] = $this->root . '/fr';
    // Windows requires the target to exist at creation time.
    mkdir($this->root . '/absent');
    file_put_contents($this->root . '/absent.json', '{}');
    if (!createCatalogueTestLink($this->root . '/absent', $this->root . '/fr')
        || !createCatalogueTestLink($this->root . '/absent.json', $this->root . '/en/messages.json')) {
        $this->markTestSkipped('Symlinks unavailable');
    }
    rmdir($this->root . '/absent');
    unlink($this->root . '/absent.json');
    $loader = new JsonMessageLoader($this->root);

    expect(fn()=>$loader->load(new Locale('fr'),'messages'))->toThrow(CatalogueException::class)
        ->and(fn()=>$loader->load(new Locale('en'),'messages'))->toThrow(CatalogueException::class);
});

it('rejects a locale directory symlink to an external root', function () {
    $this->directoryLinks[] = $this->root . '/fr';
    $outside = $this->root . '-outside';
    mkdir($outside);
    try {
        if (!createCatalogueTestLink($outside, $this->root . '/fr')) {
            $this->markTestSkipped('Symlinks unavailable');
        }
        expect(fn()=>(new JsonMessageLoader($this->root))->load(new Locale('fr'), 'messages'))->toThrow(CatalogueException::class);
    } finally {
        rmdir($outside);
    }
});

it('reports an executable PHP resource returning the wrong type', function () {
    file_put_contents($this->root . '/en/messages.php', '<?php return 12;');

    expect(fn()=>(new PhpMessageLoader($this->root))->load(new Locale('en'), 'messages'))->toThrow(CatalogueException::class);
});

it('retains the cause when a trusted PHP resource fails', function () {
    file_put_contents($this->root . '/en/messages.php', '<?php throw new \RuntimeException("resource failed");');

    try {
        (new PhpMessageLoader($this->root))->load(new Locale('en'), 'messages');
        test()->fail('Expected a catalogue exception');
    } catch (CatalogueException $error) {
        expect($error->getPrevious())->toBeInstanceOf(RuntimeException::class)
            ->and($error->getPrevious()->getMessage())->toBe('resource failed');
    }
});

it('rejects recursively referenced PHP dictionaries', function () {
    file_put_contents($this->root . '/en/messages.php', '<?php $messages = []; $messages["self"] = &$messages; return $messages;');

    expect(fn()=>(new PhpMessageLoader($this->root))->load(new Locale('en'), 'messages'))->toThrow(CatalogueException::class);
});

it('rejects ambiguous or empty segments in file-based message identifiers', function (string $json) {
    file_put_contents($this->root . '/en/messages.json', $json);

    expect(fn()=>(new JsonMessageLoader($this->root))->load(new Locale('en'), 'messages'))->toThrow(CatalogueException::class);
})->with(['{"":"x"}','{".name":"x"}','{"name.":"x"}','{"a..b":"x"}']);


it('clears the in-process catalogue cache without modifying its source', function () {
    $source = new class implements MessageLoaderInterface {
        public string $value = 'before';
        public function load(Locale $locale, string $domain): ?array { return ['id'=>$this->value]; }
    };
    $cache = new MemoizingMessageLoader($source, 2);
    $locale = new Locale('en');
    expect($cache->load($locale,'a'))->toBe(['id'=>'before']);
    $source->value = 'after';
    $cache->clear();

    expect($cache->load($locale,'a'))->toBe(['id'=>'after']);
});

it('rejects invalid memoization capacity', function (int $capacity) {
    expect(fn()=>new MemoizingMessageLoader($this->createStub(MessageLoaderInterface::class), $capacity))->toThrow(InvalidArgumentException::class);
})->with([0,-1]);


it('supports numeric dictionary identifiers without losing their text value', function () {
    file_put_contents($this->root . '/en/messages.json', '{"0":"Zero","group":{"1":"One","01":"Leading zero"}}');
    $catalogue = new LoaderMessageCatalogue(new JsonMessageLoader($this->root));
    $locale = new Locale('en');

    expect($catalogue->find('0',$locale,'messages'))->toBe('Zero')
        ->and($catalogue->find('group.1',$locale,'messages'))->toBe('One')
        ->and($catalogue->find('group.01',$locale,'messages'))->toBe('Leading zero');
});

it('accepts sixty-four nested catalogue levels but rejects deeper resources', function (int $depth, bool $valid) {
    $json = str_repeat('{"x":', $depth) . '{"value":"ok"}' . str_repeat('}', $depth);
    file_put_contents($this->root . '/en/messages.json', $json);
    $loader = new JsonMessageLoader($this->root);
    $locale = new Locale('en');

    if ($valid) {
        expect($loader->load($locale,'messages'))->toBe([str_repeat('x.', $depth).'value'=>'ok']);
    } else {
        expect(fn()=>$loader->load($locale,'messages'))->toThrow(CatalogueException::class);
    }
})->with([[64,true],[65,false]]);

it('isolates memoized locale and domain combinations with overlapping string prefixes', function () {
    $source = new class implements MessageLoaderInterface {
        public function load(Locale $locale, string $domain): ?array { return ['id'=>$locale->tag . '|' . $domain]; }
    };
    $cache = new MemoizingMessageLoader($source, 4);

    expect($cache->load(new Locale('en'),'US'))->toBe(['id'=>'en|US'])
        ->and($cache->load(new Locale('en-US'),''))->toBe(['id'=>'en-US|'])
        ->and($cache->load(new Locale('en'),'-US'))->toBe(['id'=>'en|-US'])
        ->and($cache->load(new Locale('fr'),'US'))->toBe(['id'=>'fr|US'])
        ->and($cache->load(new Locale('en'),'US'))->toBe(['id'=>'en|US']);
});

it('allows a capacity of one and evicts the old resource', function () {
    $source = new class implements MessageLoaderInterface {
        public int $calls = 0;
        public function load(Locale $locale, string $domain): ?array { return ['id'=>(string) ++$this->calls]; }
    };
    $cache = new MemoizingMessageLoader($source, 1);
    $locale = new Locale('en');

    expect($cache->load($locale,'a'))->toBe(['id'=>'1'])
        ->and($cache->load($locale,'a'))->toBe(['id'=>'1'])
        ->and($cache->load($locale,'b'))->toBe(['id'=>'2'])
        ->and($cache->load($locale,'a'))->toBe(['id'=>'3']);
});

it('honors the documented default memoization bound', function () {
    $source = new class implements MessageLoaderInterface {
        public int $calls = 0;
        public function load(Locale $locale, string $domain): ?array { return ['id'=>(string) ++$this->calls]; }
    };
    $cache = new MemoizingMessageLoader($source);
    $locale = new Locale('en');

    for ($i = 0; $i < 128; ++$i) {
        $cache->load($locale, (string) $i);
    }
    expect($cache->load($locale,'0'))->toBe(['id'=>'1']);
    $cache->load($locale,'128');
    expect($cache->load($locale,'1'))->toBe(['id'=>'130']);
});


it('rejects repeated raw JSON member names before they can be silently overwritten', function (string $json) {
    file_put_contents($this->root . '/en/messages.json', $json);
    expect(fn()=>(new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))->toThrow(CatalogueException::class, 'Duplicate JSON catalogue member');
})->with([
    'same member' => ['{"name":"first","name":"second"}'],
    'escaped equivalent member' => ['{"a":"first","\u0061":"second"}'],
    'escaped surrogate pair' => ['{"\ud83d\ude00":"first","😀":"second"}'],
    'nested member' => ['{"group":{"x":"first","x":"second"}}'],
    'previous invalid value cannot be hidden' => ['{"x":42,"x":"valid"}'],
    'duplicate numeric member' => ['{"1":"first","1":"second"}'],
    'escaped quote in member' => ['{"a\"b":"first","a\u0022b":"second"}'],
]);

it('does not confuse repeated names in distinct objects or quoted syntax with duplicate members', function () {
    $text = '{}: "key": and backslash ' . chr(92);
    $messages = ['left'=>['x'=>'One'],'right'=>['x'=>'Two'],'quoted'=>$text,'0'=>'Zero','01'=>'Leading zero'];
    file_put_contents($this->root . '/en/messages.json', json_encode($messages, JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
    expect((new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))->toBe([
        'left.x'=>'One','right.x'=>'Two','quoted'=>$text,0=>'Zero','01'=>'Leading zero',
    ]);
});


it('does not republish an old catalogue after its in-flight load was invalidated', function (bool $clearAll) {
    $source = new class implements MessageLoaderInterface {
        public string $value = 'old';
        public bool $pause = true;

        public function load(Locale $locale, string $domain): ?array {
            $value = $this->value;
            if ($this->pause) {
                $this->pause = false;
                Fiber::suspend();
            }
            return ['id'=>$value];
        }
    };
    $cache = new MemoizingMessageLoader($source, 4);
    $locale = new Locale('en');
    $pending = new Fiber(fn()=>$cache->load($locale,'messages'));
    $pending->start();
    expect($pending->isSuspended())->toBeTrue();

    $source->value = 'new';
    if ($clearAll) {
        $cache->clear();
    } else {
        $cache->invalidate($locale,'messages');
    }
    expect($cache->load($locale,'messages'))->toBe(['id'=>'new']);

    $pending->resume();
    expect($pending->getReturn())->toBe(['id'=>'old'])
        ->and($cache->load($locale,'messages'))->toBe(['id'=>'new']);
})->with([true,false]);

it('keeps an invalidated in-flight miss from hiding a newly available catalogue', function () {
    $source = new class implements MessageLoaderInterface {
        public ?array $messages = null;
        public bool $pause = true;

        public function load(Locale $locale, string $domain): ?array {
            $messages = $this->messages;
            if ($this->pause) {
                $this->pause = false;
                Fiber::suspend();
            }
            return $messages;
        }
    };
    $cache = new MemoizingMessageLoader($source);
    $locale = new Locale('en');
    $pending = new Fiber(fn()=>$cache->load($locale,'messages'));
    $pending->start();

    $source->messages = ['id'=>'available'];
    $cache->invalidate($locale,'messages');
    $pending->resume();

    expect($pending->getReturn())->toBeNull()
        ->and($cache->load($locale,'messages'))->toBe(['id'=>'available']);
});

it('does not overwrite a published snapshot with another overlapping source result', function () {
    $source = new class implements MessageLoaderInterface {
        public int $calls = 0;
        public function load(Locale $locale, string $domain): ?array {
            $call = ++$this->calls;
            if ($call === 1) {
                Fiber::suspend();
            }
            return ['id'=>(string)$call];
        }
    };
    $cache = new MemoizingMessageLoader($source);
    $locale = new Locale('en');
    $pending = new Fiber(fn()=>$cache->load($locale,'messages'));
    $pending->start();

    expect($cache->load($locale,'messages'))->toBe(['id'=>'2']);
    $pending->resume();

    expect($pending->getReturn())->toBe(['id'=>'1'])
        ->and($cache->load($locale,'messages'))->toBe(['id'=>'2']);
});


it('detects duplicates in the correct object scope after leaving a nested object', function (string $json, string $member) {
    file_put_contents($this->root . '/en/messages.json', $json);
    expect(fn()=>(new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))
        ->toThrow(CatalogueException::class, 'Duplicate JSON catalogue member: ' . $member);
})->with([
    ['{"name":"before","group":{"name":"inner"},"name":"after"}','name'],
    ['{"group":{"x":"before","deep":{"x":"inner"},"x":"after"}}','x'],
    ['{"a"  : "before", "a" : "after"}','a'],
    ["{\n\"a\"\t:\r\n\"before\", \"\\u0061\"\t:\n\"after\"}\n",'a'],
    ['{"left":{"x":"first"},"right":{"x":"one","x":"two"}}','x'],
]);

it('allows identical names in distinct object scopes and trailing whitespace', function () {
    $json = " \t{\n\"x\" : \"outer\", \"group\" : {\"x\" : \"inner\"}, \"other\" : {\"x\" : \"another\"}}\r\n";
    file_put_contents($this->root . '/en/messages.json',$json);
    expect((new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))->toBe([
        'x'=>'outer','group.x'=>'inner','other.x'=>'another',
    ]);
});

it('identifies a conflicting flattened path in catalogue diagnostics', function () {
    file_put_contents($this->root . '/en/messages.json', '{"profile.name":"first","profile":{"name":"second"}}');
    expect(fn()=>(new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))
        ->toThrow(CatalogueException::class,'Duplicate flattened message identifier: profile.name');
});

it('keeps memoization distinct even if a domain contains language-like delimiters', function () {
    $source = new class implements MessageLoaderInterface {
        public function load(Locale $locale, string $domain): ?array { return ['id'=>$locale->tag . '|' . $domain]; }
    };
    $cache = new MemoizingMessageLoader($source);
    expect($cache->load(new Locale('en'),'foo:fr'))->toBe(['id'=>'en|foo:fr'])
        ->and($cache->load(new Locale('fr'),'foo:en'))->toBe(['id'=>'fr|foo:en'])
        ->and($cache->load(new Locale('en'),'foo:fr'))->toBe(['id'=>'en|foo:fr']);
});


it('retains unrelated published entries when a resource is invalidated', function () {
    $source = new class implements MessageLoaderInterface {
        public string $value = 'before';
        public function load(Locale $locale,string $domain):?array { return ['id'=>$this->value]; }
    };
    $cache = new MemoizingMessageLoader($source,2);
    $locale = new Locale('en');
    expect($cache->load($locale,'one'))->toBe(['id'=>'before'])
        ->and($cache->load($locale,'two'))->toBe(['id'=>'before']);
    $source->value = 'after';
    $cache->invalidate($locale,'one');
    expect($cache->load($locale,'one'))->toBe(['id'=>'after'])
        ->and($cache->load($locale,'two'))->toBe(['id'=>'before']);
});


it('allows an outer member name to be reused after a nested object has ended', function () {
    // An outer key appearing for the first time after a nested object must not
    // be compared against that object's already completed set of members.
    $json = '{"group":{"same":"inner"},"same":"outer","other":{"same":"another"}}';
    file_put_contents($this->root . '/en/messages.json',$json);

    expect((new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))->toBe([
        'group.same'=>'inner','same'=>'outer','other.same'=>'another',
    ]);
});

it('allows subsequent independent nested objects even when member names overlap', function () {
    $json = '{"first":{"x":"one","y":"two"},"second":{"x":"three","y":"four"},"x":"root"}';
    file_put_contents($this->root . '/en/messages.json',$json);

    expect((new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))->toBe([
        'first.x'=>'one','first.y'=>'two','second.x'=>'three','second.y'=>'four','x'=>'root',
    ]);
});


it('does not republish an old overlapping load after the newer snapshot is evicted', function () {
    $source = new class implements MessageLoaderInterface {
        public int $calls = 0;

        public function load(Locale $locale, string $domain): ?array {
            $call = ++$this->calls;
            if ($call === 1) {
                Fiber::suspend();
            }
            return ['id'=>(string)$call];
        }
    };
    $cache = new MemoizingMessageLoader($source, 1);
    $locale = new Locale('en');
    $pending = new Fiber(fn()=>$cache->load($locale,'messages'));
    $pending->start();

    expect($cache->load($locale,'messages'))->toBe(['id'=>'2'])
        ->and($cache->load($locale,'other'))->toBe(['id'=>'3']);
    $pending->resume();

    expect($pending->getReturn())->toBe(['id'=>'1'])
        ->and($cache->load($locale,'other'))->toBe(['id'=>'3'])
        ->and($cache->load($locale,'messages'))->toBe(['id'=>'4']);
});

it('does not cancel another pending load when a concurrent source call fails', function () {
    $source = new class implements MessageLoaderInterface {
        public int $calls = 0;

        public function load(Locale $locale, string $domain): ?array {
            $call = ++$this->calls;
            if ($call === 1) {
                Fiber::suspend();
            }
            if ($call === 2) {
                throw new CatalogueException('Transient source failure');
            }
            return ['id'=>(string)$call];
        }
    };
    $cache = new MemoizingMessageLoader($source);
    $locale = new Locale('en');
    $pending = new Fiber(fn()=>$cache->load($locale,'messages'));
    $pending->start();

    expect(fn()=>$cache->load($locale,'messages'))->toThrow(CatalogueException::class);
    $pending->resume();

    expect($pending->getReturn())->toBe(['id'=>'1'])
        ->and($cache->load($locale,'messages'))->toBe(['id'=>'1']);
});

it('allows a fresh load after all pending calls fail', function () {
    $source = new class implements MessageLoaderInterface {
        public int $calls = 0;

        public function load(Locale $locale, string $domain): ?array {
            $call = ++$this->calls;
            if ($call === 1) {
                Fiber::suspend();
            }
            if ($call <= 2) {
                throw new CatalogueException('Transient failure');
            }
            return ['id'=>(string)$call];
        }
    };
    $cache = new MemoizingMessageLoader($source);
    $locale = new Locale('en');
    $pending = new Fiber(fn()=>$cache->load($locale,'messages'));
    $pending->start();
    expect(fn()=>$cache->load($locale,'messages'))->toThrow(CatalogueException::class);
    expect(fn()=>$pending->resume())->toThrow(CatalogueException::class);

    expect($cache->load($locale,'messages'))->toBe(['id'=>'3'])
        ->and($cache->load($locale,'messages'))->toBe(['id'=>'3']);
});

it('does not confuse a cloned cache with pending source calls owned by its original', function () {
    $source = new class implements MessageLoaderInterface {
        public int $calls = 0;

        public function load(Locale $locale, string $domain): ?array {
            $call = ++$this->calls;
            if ($call === 1) {
                Fiber::suspend();
            }
            return ['id'=>(string)$call];
        }
    };
    $original = new MemoizingMessageLoader($source);
    $locale = new Locale('en');
    $pending = new Fiber(fn()=>$original->load($locale,'messages'));
    $pending->start();
    $copy = clone $original;

    expect($copy->load($locale,'messages'))->toBe(['id'=>'2']);
    $pending->resume();

    expect($original->load($locale,'messages'))->toBe(['id'=>'1'])
        ->and($copy->load($locale,'messages'))->toBe(['id'=>'2']);
});


it('does not retain bookkeeping for distinct failed catalogue loads', function () {
    $source = new class implements MessageLoaderInterface {
        public function load(Locale $locale, string $domain): ?array {
            throw new CatalogueException('Unavailable resource');
        }
    };
    $cache = new MemoizingMessageLoader($source, 2);
    $locale = new Locale('en');
    $prefix = str_repeat('resource-', 128);

    try {
        $cache->load($locale, $prefix.'warmup');
        test()->fail('Expected source failure');
    } catch (CatalogueException) {
        // Warm up exception allocation before measuring retained memory.
    }

    gc_collect_cycles();
    $before = memory_get_usage(false);
    for ($i=0; $i<4096; ++$i) {
        try {
            $cache->load($locale, $prefix.$i);
            test()->fail('Expected source failure');
        } catch (CatalogueException) {
        }
    }
    gc_collect_cycles();

    // A leaked group for every failure would retain more than 4 MiB
    // of distinct keys alone, excluding its token and bookkeeping.
    expect(memory_get_usage(false)-$before)->toBeLessThan(2*1024*1024);
});


it('resolves deployment symlink changes made by another process between uncached reads', function () {
    if (!function_exists('proc_open') || !function_exists('symlink')) {
        $this->markTestSkipped('Requires subprocesses and symbolic links');
    }

    $root = $this->root;
    $this->directoryLinks[] = $root . '/current';
    $this->directoryLinks[] = $root . '/fr';
    $outside = $root . '-outside';
    mkdir($root . '/v1');
    mkdir($root . '/v2');
    mkdir($outside);
    file_put_contents($root . '/v1/messages.json', '{"value":"first"}');
    file_put_contents($root . '/v2/messages.json', '{"value":"second"}');
    file_put_contents($outside . '/messages.json', '{"value":"outside"}');

    try {
        if (!createCatalogueTestLink($root . '/v1', $root . '/current')
            || !createCatalogueTestLink($root . '/current', $root . '/fr')) {
            $this->markTestSkipped('Symlinks unavailable');
        }
        $replace = static function (string $link, string $target): void {
            // A different process changes the link without flushing this
            // process's PHP realpath cache.
            $process = proc_open(
                [PHP_BINARY, '-r', 'exit((PHP_OS_FAMILY === "Windows" ? rmdir($argv[1]) : unlink($argv[1])) && symlink($argv[2], $argv[1]) ? 0 : 1);', $link, $target],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
            );
            if (!is_resource($process)) {
                test()->fail('Unable to start deployment subprocess');
            }
            fclose($pipes[0]);
            $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            expect(proc_close($process))->toBe(0, $output);
        };

        $loader = new JsonMessageLoader($root);
        $locale = new Locale('fr');
        try {
            $initial = $loader->load($locale, 'messages');
        } catch (CatalogueException $error) {
            // Include native paths on failure to distinguish alias expansion
            // from an actual containment or readability failure.
            throw new RuntimeException(sprintf(
                'Native paths: root=%s; locale=%s; target=%s; resource=%s',
                var_export(realpath($root), true),
                var_export(realpath($root . '/fr'), true),
                var_export(realpath($root . '/current'), true),
                var_export(realpath($root . '/fr/messages.json'), true),
            ), previous: $error);
        }
        expect($initial)->toBe(['value'=>'first']);

        $replace($root . '/current', $root . '/v2');
        expect($loader->load($locale, 'messages'))->toBe(['value'=>'second']);

        $replace($root . '/current', $outside);
        expect(fn()=>$loader->load($locale, 'messages'))->toThrow(CatalogueException::class);
    } finally {
        clearstatcache(true);
        unlink($outside . '/messages.json');
        rmdir($outside);
    }
});


it('distinguishes restricted filesystem paths from missing resources and restores the error handler', function () {
    if (!function_exists('proc_open') || !function_exists('symlink')) {
        $this->markTestSkipped('Requires subprocesses and symbolic links');
    }
    $outside = $this->root . '-restricted';
    mkdir($outside);
    file_put_contents($outside . '/messages.json', '{"id":"outside"}');

    try {
        if (!createCatalogueTestLink($outside . '/messages.json', $this->root . '/en/messages.json')) {
            $this->markTestSkipped('Symlinks unavailable');
        }

        // open_basedir can only be tightened at runtime, so isolate it in a child.
        $code = <<<'PHP'
require $argv[1];
ini_set('open_basedir', dirname($argv[1], 2) . PATH_SEPARATOR . $argv[2]);

$previous = static function (int $severity, string $message): never {
    throw new \LogicException($message);
};
set_error_handler($previous);
try {
    $loader = new \Componenta\I18n\JsonMessageLoader($argv[2]);
    $locale = new \Componenta\I18n\Locale('en');

    if ($loader->load($locale, 'absent') !== null) {
        throw new \RuntimeException('A missing resource must return null');
    }
    foreach ([
        static fn() => $loader->load($locale, 'messages'),
        static fn() => new \Componenta\I18n\JsonMessageLoader($argv[3]),
    ] as $load) {
        try {
            $load();
            throw new \RuntimeException('A restricted path must fail');
        } catch (\Componenta\I18n\CatalogueException $error) {
            if (!$error->getPrevious() instanceof \ErrorException
                || !str_contains($error->getPrevious()->getMessage(), 'open_basedir')) {
                throw new \RuntimeException('Expected the native restriction warning as the cause', previous: $error);
            }
        }
    }
    // Verify the original handler is restored after both successful and failed inspections.
    try {
        trigger_error('handler probe', E_USER_WARNING);
        throw new \RuntimeException('The application handler was not restored');
    } catch (\LogicException $error) {
        if ($error->getMessage() !== 'handler probe') {
            throw $error;
        }
    }
    echo 'ok';
} finally {
    restore_error_handler();
}
PHP;
        $process = proc_open(
            [PHP_BINARY, '-r', $code, dirname(__DIR__) . '/vendor/autoload.php', $this->root, $outside],
            [0=>['pipe','r'], 1=>['pipe','w'], 2=>['pipe','w']],
            $pipes,
        );
        if (!is_resource($process)) {
            test()->fail('Unable to start restricted filesystem subprocess');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        expect(proc_close($process))->toBe(0, $stderr)
            ->and($stdout)->toBe('ok');
    } finally {
        unlink($outside . '/messages.json');
        rmdir($outside);
    }
});


it('invalidates only the selected resource when distinct catalogue loads overlap', function (bool $clearAll) {
    $source = new class implements MessageLoaderInterface {
        public array $calls = [];

        public function load(Locale $locale, string $domain): ?array
        {
            $call = ($this->calls[$domain] ?? 0) + 1;
            $this->calls[$domain] = $call;
            if ($call === 1) {
                Fiber::suspend();
            }
            return ['id'=>(string)$call];
        }
    };
    $cache = new MemoizingMessageLoader($source);
    $locale = new Locale('en');
    $first = new Fiber(fn()=>$cache->load($locale,'first'));
    $second = new Fiber(fn()=>$cache->load($locale,'second'));
    $first->start();
    $second->start();

    if ($clearAll) {
        $cache->clear();
    } else {
        $cache->invalidate($locale,'first');
    }

    $first->resume();
    $second->resume();

    expect($first->getReturn())->toBe(['id'=>'1'])
        ->and($second->getReturn())->toBe(['id'=>'1'])
        ->and($cache->load($locale,'first'))->toBe(['id'=>'2'])
        ->and($cache->load($locale,'second'))->toBe(['id'=>$clearAll ? '2' : '1'])
        ->and($source->calls)->toBe(['first'=>2,'second'=>$clearAll ? 2 : 1]);
})->with([false,true]);

it('isolates overlapping loads of the same domain in different locales', function () {
    $source = new class implements MessageLoaderInterface {
        public array $calls = [];

        public function load(Locale $locale, string $domain): ?array
        {
            $call = ($this->calls[$locale->tag] ?? 0) + 1;
            $this->calls[$locale->tag] = $call;
            if ($call === 1) {
                Fiber::suspend();
            }
            return ['id'=>$locale->tag . '-' . $call];
        }
    };
    $cache = new MemoizingMessageLoader($source);
    $en = new Locale('en');
    $fr = new Locale('fr');
    $first = new Fiber(fn()=>$cache->load($en,'messages'));
    $second = new Fiber(fn()=>$cache->load($fr,'messages'));
    $first->start();
    $second->start();
    $cache->invalidate($en,'messages');

    $first->resume();
    $second->resume();

    expect($cache->load($en,'messages'))->toBe(['id'=>'en-2'])
        ->and($cache->load($fr,'messages'))->toBe(['id'=>'fr-1'])
        ->and($source->calls)->toBe(['en'=>2,'fr'=>1]);
});


it('keeps locale and domain boundaries unambiguous when their concatenations would coincide', function () {
    $source = new class implements MessageLoaderInterface {
        public function load(Locale $locale, string $domain): ?array {
            return ['id'=>$locale->tag . '/' . $domain];
        }
    };
    $cache = new MemoizingMessageLoader($source);
    $english = new Locale('en');
    $bengali = new Locale('ben');

    // "web" + "en" and "we" + "ben" are both "weben".
    expect($cache->load($english,'web'))->toBe(['id'=>'en/web'])
        ->and($cache->load($bengali,'we'))->toBe(['id'=>'ben/we'])
        ->and($cache->load($english,'web'))->toBe(['id'=>'en/web']);

    $cache->invalidate($english,'web');
    expect($cache->load($bengali,'we'))->toBe(['id'=>'ben/we']);
});


it('reports a removed catalogue root as a failure and resumes loading when restored', function () {
    $directory = $this->root . '/catalogues';
    mkdir($directory . '/en', 0700, true);
    file_put_contents($directory . '/en/messages.json', '{"id":"Before"}');
    file_put_contents($directory . '/en/messages.php', '<?php return ["id" => "Before"];');
    $locale = new Locale('en');
    $json = new JsonMessageLoader($directory);
    $php = new PhpMessageLoader($directory);

    expect($json->load($locale, 'messages'))->toBe(['id'=>'Before'])
        ->and($php->load($locale, 'messages'))->toBe(['id'=>'Before']);

    unlink($directory . '/en/messages.json');
    unlink($directory . '/en/messages.php');
    rmdir($directory . '/en');
    rmdir($directory);

    expect(fn()=>$json->load($locale, 'messages'))->toThrow(CatalogueException::class, 'Catalogue root is no longer accessible.')
        ->and(fn()=>$php->load($locale, 'messages'))->toThrow(CatalogueException::class, 'Catalogue root is no longer accessible.');

    mkdir($directory . '/en', 0700, true);
    file_put_contents($directory . '/en/messages.json', '{"id":"After"}');
    file_put_contents($directory . '/en/messages.php', '<?php return ["id" => "After"];');

    expect($json->load($locale, 'messages'))->toBe(['id'=>'After'])
        ->and($php->load($locale, 'messages'))->toBe(['id'=>'After'])
        ->and($json->load($locale, 'missing'))->toBeNull()
        ->and($php->load($locale, 'missing'))->toBeNull();
});


it('preserves the separate map grammar of PHP and JSON resources', function () {
    $locale = new Locale('en');
    file_put_contents($this->root . '/en/messages.json', '{"nested":{"0":"Zero","01":"Leading","-0":"Negative zero","-1":"Negative","empty":""},"emptyMap":{}}');
    file_put_contents($this->root . '/en/messages.php', '<?php return ["nested"=>[0=>"Zero","01"=>"Leading","-0"=>"Negative zero",-1=>"Negative","empty"=>""],"emptyMap"=>[]];');
    $expected = [
        'nested.0'=>'Zero', 'nested.01'=>'Leading', 'nested.-0'=>'Negative zero',
        'nested.-1'=>'Negative', 'nested.empty'=>'',
    ];

    expect((new JsonMessageLoader($this->root))->load($locale,'messages'))->toBe($expected)
        ->and((new PhpMessageLoader($this->root))->load($locale,'messages'))->toBe($expected);
});

it('rejects JSON arrays even when they are empty or nested in valid maps', function (string $contents) {
    file_put_contents($this->root . '/en/messages.json', $contents);
    expect(fn()=>(new JsonMessageLoader($this->root))->load(new Locale('en'),'messages'))
        ->toThrow(CatalogueException::class,'JSON catalogue arrays are not supported');
})->with([
    ['{"empty":[]}'],
    ['{"group":{"nested":[{"id":"message"}]}}'],
    ['{"0":["zero","one"]}'],
]);

it('does not interpret PHP object values as nested JSON maps or convert them', function () {
    file_put_contents($this->root . '/en/messages.php', '<?php return ["group" => (object)["id"=>"value"]];');
    expect(fn()=>(new PhpMessageLoader($this->root))->load(new Locale('en'),'messages'))
        ->toThrow(CatalogueException::class,'Catalogue messages must be strings or nested maps.');
});


it('continues reading PHP siblings after nested resources and preserves their order', function () {
    file_put_contents($this->root . '/en/messages.php', '<?php return ["first"=>["a"=>"A"], "middle"=>"M", "second"=>["b"=>"B"], "last"=>"L"];');
    expect((new PhpMessageLoader($this->root))->load(new Locale('en'),'messages'))->toBe([
        'first.a'=>'A', 'middle'=>'M', 'second.b'=>'B', 'last'=>'L',
    ]);
});

it('enforces the same depth boundary for executable PHP maps', function (int $depth, bool $valid) {
    $map = ['id'=>'value'];
    for ($i=0; $i<$depth; ++$i) {
        $map = ['group'=>$map];
    }
    file_put_contents($this->root . '/en/messages.php', '<?php return ' . var_export($map,true) . ';');
    $loader = new PhpMessageLoader($this->root);
    $locale = new Locale('en');
    if ($valid) {
        expect($loader->load($locale,'messages'))->toBe([str_repeat('group.',$depth).'id'=>'value']);
    } else {
        expect(fn()=>$loader->load($locale,'messages'))->toThrow(CatalogueException::class,'Catalogue nesting limit exceeded.');
    }
})->with([[64,true],[65,false]]);

it('distinguishes excessive catalogue nesting from excessive native JSON depth', function () {
    $path = $this->root . '/en/messages.json';
    $loader = new JsonMessageLoader($this->root);
    $locale = new Locale('en');

    file_put_contents($path, str_repeat('{"group":', 64) . '{"id":"value"}' . str_repeat('}', 64));
    expect($loader->load($locale, 'messages'))->toBe([str_repeat('group.', 64) . 'id' => 'value']);

    file_put_contents($path, str_repeat('{"group":', 126) . '{"id":"value"}' . str_repeat('}', 126));
    expect(fn () => $loader->load($locale, 'messages'))
        ->toThrow(CatalogueException::class, 'Catalogue nesting limit exceeded.');

    file_put_contents($path, str_repeat('{"group":', 127) . '{"id":"value"}' . str_repeat('}', 127));
    expect(fn () => $loader->load($locale, 'messages'))
        ->toThrow(CatalogueException::class, 'Invalid JSON catalogue.');
});
