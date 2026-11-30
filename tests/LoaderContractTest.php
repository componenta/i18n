<?php

declare(strict_types=1);

use Componenta\I18n\{
    CatalogueCompiler, CatalogueException, CompositeMessageLoader,
    LoaderMessageCatalogue, Locale, MemoizingMessageLoader, MessageLoaderInterface,
    Psr16MessageLoader
};
use Psr\SimpleCache\CacheInterface;

it('rejects a malformed selected entry instead of treating it as absent or coercing it', function (mixed $invalid) {
    $source = new class($invalid) implements MessageLoaderInterface {
        public function __construct(private readonly mixed $invalid) {}
        public function load(Locale $locale, string $domain): ?array {
            return ['bad'=>$this->invalid, 'empty'=>'', '0'=>'zero'];
        }
    };
    $catalogue = new LoaderMessageCatalogue($source);
    $locale = new Locale('en');

    expect(fn()=>$catalogue->find('bad',$locale,'messages'))
        ->toThrow(CatalogueException::class, 'Expected a string message: bad');
    expect($catalogue->find('missing',$locale,'messages'))->toBeNull()
        ->and($catalogue->find('empty',$locale,'messages'))->toBe('')
        ->and($catalogue->find('0',$locale,'messages'))->toBe('zero');
})->with([
    'null entry'=>[null],
    'integer entry'=>[42],
    'boolean entry'=>[false],
    'nested entry'=>[['x'=>'value']],
]);

it('does not publish a malformed source snapshot and recovers when the source is corrected', function (string $mode) {
    $source = new class implements MessageLoaderInterface {
        public array $messages = ['valid'=>'first','bad'=>42];

        public function load(Locale $locale, string $domain): ?array {
            return $this->messages;
        }
    };
    $locale = new Locale('en');
    if ($mode === 'persistent') {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('get')->willReturn(null);
        // The invalid load must not write anything; only the later valid
        // resource is allowed to reach the backend.
        $cache->expects($this->once())->method('set')
            ->with($this->isString(), ['valid'=>'corrected','bad'=>'42'], 3600)
            ->willReturn(true);
        $loader = new Psr16MessageLoader($source,$cache,'test');
    } else {
        $loader = new MemoizingMessageLoader($source);
    }

    expect(fn()=>$loader->load($locale,'messages'))
        ->toThrow(CatalogueException::class,'Expected a string message: bad');

    $source->messages = ['valid'=>'corrected','bad'=>'42'];
    expect($loader->load($locale,'messages'))->toBe(['valid'=>'corrected','bad'=>'42']);
})->with(['memory','persistent']);

it('does not conceal malformed entries in an overlaid resource', function () {
    $first = $this->createStub(MessageLoaderInterface::class);
    $first->method('load')->willReturn(['title'=>'valid']);
    $second = $this->createStub(MessageLoaderInterface::class);
    $second->method('load')->willReturn(['title'=>null]);

    $loader = new CompositeMessageLoader($first,$second);

    expect(fn()=>$loader->load(new Locale('en'),'messages'))
        ->toThrow(CatalogueException::class,'Expected a string message: title');
});

it('rejects malformed source data before publishing a compiled catalogue', function () {
    $source = new class implements MessageLoaderInterface {
        public function load(Locale $locale, string $domain): ?array {
            return $domain === 'valid' ? ['title'=>'valid'] : ['bad'=>false];
        }
    };
    $compiler = new CatalogueCompiler($source);

    expect(fn()=>$compiler->compile([new Locale('en')], ['valid','wrong']))
        ->toThrow(CatalogueException::class,'Expected a string message: bad');
});

it('does not allow a stringable source entry to execute conversion code', function () {
    $value = new class implements Stringable {
        public bool $converted = false;
        public function __toString(): string {
            $this->converted = true;
            return 'unexpected';
        }
    };
    $source = $this->createStub(MessageLoaderInterface::class);
    $source->method('load')->willReturn(['bad'=>$value]);
    $cache = $this->createMock(CacheInterface::class);
    $cache->method('get')->willReturn(null);
    $cache->expects($this->never())->method('set');
    $loader = new Psr16MessageLoader($source,$cache,'test');

    expect(fn()=>$loader->load(new Locale('en'),'messages'))->toThrow(CatalogueException::class)
        ->and($value->converted)->toBeFalse();
});
