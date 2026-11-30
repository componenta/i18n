<?php

declare(strict_types=1);

use Componenta\I18n\{ArrayMessageCatalogue, CatalogueCompiler, CatalogueException, Locale, MessageLoaderInterface, SimpleMessageFormatter, Translator};

it('materializes selected resources in canonical order without changing translations', function () {
    $source = new class implements MessageLoaderInterface {
        public string $value = 'A';
        public function load(Locale $locale, string $domain): ?array {
            return match ([$locale->tag, $domain]) {
                ['en','messages'] => ['z'=>'Z','a'=>&$this->value],
                ['fr','messages'] => ['a'=>'Un'],
                ['fr','empty'] => [],
                default => null,
            };
        }
    };
    $domains = (static function (): iterable { yield 'messages'; yield 'empty'; yield 'messages'; })();
    $compiled = (new CatalogueCompiler($source))->compile([new Locale('fr'), new Locale('en'), new Locale('EN')], $domains);
    $source->value = 'modified';

    expect($compiled)->toBe([
        'en'=>['messages'=>['a'=>'A','z'=>'Z']],
        'fr'=>['empty'=>[],'messages'=>['a'=>'Un']],
    ]);
    $translator = new Translator(new ArrayMessageCatalogue($compiled), new SimpleMessageFormatter(), new Locale('en'));
    expect($translator->translate('a'))->toBe('A')
        ->and($translator->translate('a', locale: new Locale('fr')))->toBe('Un');
});

it('does not treat a failed catalogue as an absent one during compilation', function () {
    $loader = new class implements MessageLoaderInterface {
        public function load(Locale $locale, string $domain): ?array {
            if ($domain === 'broken') { throw new CatalogueException('Invalid resource'); }
            return ['a'=>'A'];
        }
    };
    expect(fn()=>(new CatalogueCompiler($loader))->compile([new Locale('en')], ['a','broken']))->toThrow(CatalogueException::class);
});
