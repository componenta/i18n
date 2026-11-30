<?php

declare(strict_types=1);

use Componenta\I18n\{
    Locale,
    LocaleFallback,
    LocaleFallbackInterface,
    MessageCatalogueInterface,
    SimpleMessageFormatter,
    Translator
};

it('visits each parent of a long tag without retaining every expanded prefix', function () {
    $parts = 3000;
    $locale = new Locale('en-x' . str_repeat('-abcdefgh', $parts));
    $catalogue = new class implements MessageCatalogueInterface {
        public int $calls = 0;
        public int $peak = 0;

        public function find(string $id, Locale $locale, string $domain): ?string
        {
            ++$this->calls;
            $this->peak = max($this->peak, memory_get_usage(false));

            return $locale->tag === 'en' ? 'Base message' : null;
        }
    };
    $translator = new Translator($catalogue, new SimpleMessageFormatter(), $locale);
    $before = memory_get_usage(false);

    expect($translator->translate('id'))->toBe('Base message')
        ->and($catalogue->calls)->toBe($parts + 1);

    // All full prefixes alone would retain over 38 MiB. Keep the bound
    // deliberately loose for PHP versions, allocators and test instrumentation.
    expect($catalogue->peak - $before)->toBeLessThan(20 * 1024 * 1024);
});

it('keeps exact deduplication and fallback order across long sibling chains', function () {
    $root = 'en-x' . str_repeat('-abcdefgh', 40);
    $requested = new Locale($root . '-first');
    $sibling = new Locale($root . '-other');
    $fallback = new LocaleFallback($sibling, new Locale($root), new Locale('fr'));

    $expected = [];
    for ($i = 40; $i > 0; --$i) {
        $expected[] = 'en-x' . str_repeat('-abcdefgh', $i);
    }
    $expected[] = 'en';
    $expected[] = $sibling->tag;
    $expected[] = 'fr';

    expect(array_map(strval(...), iterator_to_array($fallback->resolve($requested), false)))->toBe($expected);
});

it('does not confuse long non-adjacent tags emitted by a custom fallback', function () {
    $root = 'en-x' . str_repeat('-abcdefgh', 40);
    $first = new Locale($root . '-first');
    $parent = new Locale($root);
    $other = new Locale($root . '-other');
    $fallback = new class($first, $parent, $other) implements LocaleFallbackInterface {
        public function __construct(private Locale $first, private Locale $parent, private Locale $other) {}

        public function resolve(Locale $locale): iterable
        {
            yield $this->parent;
            yield $this->other;
            yield $this->first;
            yield new Locale('fr');
            yield new Locale(strtoupper($this->other->tag));
            yield $this->parent;
            yield new Locale('de');
        }
    };
    $catalogue = new class implements MessageCatalogueInterface {
        public array $visited = [];

        public function find(string $id, Locale $locale, string $domain): ?string
        {
            $this->visited[] = $locale->tag;
            return $locale->tag === 'de' ? 'Found' : null;
        }
    };
    $translator = new Translator($catalogue, new SimpleMessageFormatter(), $first, $fallback);

    expect($translator->translate('id'))->toBe('Found')
        ->and($catalogue->visited)->toBe([$first->tag, $parent->tag, $other->tag, 'fr', 'de']);
});


it('preserves previously visited short tags when a custom fallback first emits a long tag', function () {
    $requested = new Locale('en');
    $long = new Locale('en-x' . str_repeat('-abcdefgh', 40));
    $fallback = new class($long) implements LocaleFallbackInterface {
        public function __construct(private readonly Locale $long) {}
        public function resolve(Locale $locale): iterable
        {
            yield new Locale('fr');
            yield $this->long;
            yield new Locale('en');
            yield new Locale('fr');
            yield $this->long;
            yield new Locale('de');
        }
    };
    $catalogue = new class implements MessageCatalogueInterface {
        public array $visited = [];
        public function find(string $id, Locale $locale, string $domain): ?string
        {
            $this->visited[] = $locale->tag;
            return $locale->tag === 'de' ? 'Found' : null;
        }
    };

    $translator = new Translator($catalogue, new SimpleMessageFormatter(), $requested, $fallback);

    expect($translator->translate('id'))->toBe('Found')
        ->and($catalogue->visited)->toBe(['en', 'fr', $long->tag, 'de']);
});
