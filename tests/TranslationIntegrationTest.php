<?php

declare(strict_types=1);

use Componenta\I18n\{
    AcceptLanguageNegotiator,
    ArrayMessageCatalogue,
    CatalogueCompiler,
    CompositeMessageLoader,
    IcuMessageFormatter,
    JsonMessageLoader,
    LoaderMessageCatalogue,
    Locale,
    LocaleFallback,
    MemoizingMessageLoader,
    MessageCatalogueInterface,
    PhpMessageLoader,
    SimpleMessageFormatter,
    StrictMissingTranslationHandler,
    TranslationNotFoundException,
    Translator
};

it('preserves translation behavior across file loading, catalogue overlays, cache and compilation', function () {
    $root = sys_get_temp_dir() . '/i18n-integration-' . bin2hex(random_bytes(12));
    mkdir($root . '/fr', 0700, true);
    mkdir($root . '/en', 0700, true);

    try {
        file_put_contents($root . '/fr/account.json', '{"profile":{"greeting":"Bonjour {name}","empty":""}}');
        file_put_contents($root . '/fr/account.php', '<?php return ["profile"=>["greeting"=>"Wrong priority", "settings"=>"Paramètres"]];');
        file_put_contents($root . '/en/account.json', '{"profile":{"greeting":"Hello {name}","empty":"Not empty","password":"Password"}}');
        file_put_contents($root . '/fr/messages.json', '{"profile":{"greeting":"Other domain"}}');

        $en = new Locale('en');
        $fr = new Locale('fr');
        $frCa = new Locale('fr-CA');
        $negotiator = new AcceptLanguageNegotiator($en, $frCa);
        $requested = $negotiator->negotiate('fr-CA, en;q=0.8');
        expect($requested?->tag)->toBe('fr-CA');

        $files = new CompositeMessageLoader(new JsonMessageLoader($root), new PhpMessageLoader($root));
        $cache = new MemoizingMessageLoader($files, 4);
        $compiler = new CatalogueCompiler($files);
        $snapshot = $compiler->compile([$frCa,$en,$fr], ['messages','account']);
        $formatter = new SimpleMessageFormatter();
        $fallback = new LocaleFallback($en);
        $missing = new StrictMissingTranslationHandler();

        $live = new Translator(new LoaderMessageCatalogue($cache), $formatter, $en, $fallback, $missing);
        $compiled = new Translator(new ArrayMessageCatalogue($snapshot), $formatter, $en, $fallback, $missing);
        foreach ([$live,$compiled] as $translator) {
            expect($translator->translate('profile.greeting',['name'=>'Ada'],$requested,'account'))->toBe('Bonjour Ada')
                ->and($translator->translate('profile.empty',[],$requested,'account'))->toBe('')
                ->and($translator->translate('profile.settings',[],$requested,'account'))->toBe('Paramètres')
                ->and($translator->translate('profile.password',[],$requested,'account'))->toBe('Password')
                ->and($translator->translate('profile.greeting',[],$requested,'messages'))->toBe('Other domain')
                ->and($translator->translate('profile.greeting',['name'=>'Grace'],domain:'account'))->toBe('Hello Grace');
            try {
                $translator->translate('absent', [], $requested, 'account');
                test()->fail('Expected a missing translation exception');
            } catch (TranslationNotFoundException $error) {
                expect($error->id)->toBe('absent')
                    ->and($error->locale->tag)->toBe('fr-CA')
                    ->and($error->domain)->toBe('account');
            }
        }

        file_put_contents($root . '/fr/account.json', '{"profile":{"greeting":"Salut {name}","empty":""}}');
        expect($live->translate('profile.greeting',['name'=>'Ada'],$requested,'account'))->toBe('Bonjour Ada');
        $cache->invalidate($fr,'account');
        expect($live->translate('profile.greeting',['name'=>'Ada'],$requested,'account'))->toBe('Salut Ada')
            ->and($compiled->translate('profile.greeting',['name'=>'Ada'],$requested,'account'))->toBe('Bonjour Ada');
    } finally {
        foreach ([$root . '/fr/account.json',$root . '/fr/account.php',$root . '/fr/messages.json',$root . '/en/account.json'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($root . '/fr');
        rmdir($root . '/en');
        rmdir($root);
    }
});

it('uses the language of a fallback catalogue for ICU plural selection', function () {
    $locale = new Locale('en-US');
    $requested = new Locale('ru-RU');
    $catalogue = new ArrayMessageCatalogue([
        'en-US'=>['messages'=>['items'=>'{n, plural, one{one} other{other}}']],
        'ru'=>['messages'=>['local'=>'{n, plural, one{one} few{few} many{many} other{other}}']],
    ]);
    $translator = new Translator($catalogue, new IcuMessageFormatter(), $locale, new LocaleFallback($locale));

    expect($translator->translate('items',['n'=>2],$requested))->toBe('other')
        ->and($translator->translate('local',['n'=>2],$requested))->toBe('few')
        ->and($translator->translate('items',['n'=>1]))->toBe('one');
})->skip(!extension_loaded('intl'), 'Requires native ICU');

it('keeps concurrent translation requests independent on a shared translator', function () {
    $catalogue = new class implements MessageCatalogueInterface {
        private bool $pause = true;

        public function find(string $id, Locale $locale, string $domain): ?string
        {
            if ($this->pause && $locale->tag === 'fr-CA') {
                $this->pause = false;
                Fiber::suspend();
            }
            return match ([$locale->tag,$id,$domain]) {
                ['fr','greeting','account'] => 'Bonjour {name}',
                ['en','greeting','messages'] => 'Hello {name}',
                default => null,
            };
        }
    };
    $en = new Locale('en');
    $translator = new Translator($catalogue, new SimpleMessageFormatter(), $en, new LocaleFallback($en));
    $pending = new Fiber(fn()=>$translator->translate('greeting',['name'=>'Ada'],new Locale('fr-CA'),'account'));
    $pending->start();
    expect($pending->isSuspended())->toBeTrue();

    expect($translator->translate('greeting',['name'=>'Grace']))->toBe('Hello Grace');
    $pending->resume();

    expect($pending->getReturn())->toBe('Bonjour Ada')
        ->and($translator->translate('greeting',['name'=>'Lin']))->toBe('Hello Lin');
});
