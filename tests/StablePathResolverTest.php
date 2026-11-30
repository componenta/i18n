<?php

declare(strict_types=1);

use Componenta\I18n\CatalogueException;
use Componenta\I18n\Internal\StablePathResolver;

it('distinguishes an initially missing path from a path lost during resolution', function () {
    expect(StablePathResolver::resolve('/absent', static fn(string $path): false => false))->toBeFalse();

    $canonicalize = static fn(string $path): string|false => match ($path) {
        '/root/alias' => '/root/target',
        default => false,
    };

    expect(fn()=>StablePathResolver::resolve('/root/alias', $canonicalize))
        ->toThrow(CatalogueException::class, 'Cannot fully resolve');
});

it('returns only the stable canonical path even across multiple aliases', function () {
    $canonicalize = static fn(string $path): string|false => match ($path) {
        '/root/alias' => '/root/current',
        '/root/current' => '/outside/target',
        '/outside/target' => '/outside/target',
        default => false,
    };

    expect(StablePathResolver::resolve('/root/alias', $canonicalize))->toBe('/outside/target')
        ->and(StablePathResolver::resolve('/outside/target', $canonicalize))->toBe('/outside/target');
});

it('fails closed when a native resolver never reaches a stable path', function () {
    $canonicalize = static fn(string $path): string => $path === '/a' ? '/b' : '/a';

    expect(fn()=>StablePathResolver::resolve('/a', $canonicalize))
        ->toThrow(CatalogueException::class, 'did not converge');
});

it('bounds the number of refinements of an unresolved chain', function (int $last, bool $converges) {
    $canonicalize = static function (string $path) use ($last): string {
        $number = (int) substr($path, strlen('/path/'));
        // A chain of distinct native path names, ending at an ordinary file.
        return '/path/' . min($number + 1, $last);
    };

    if ($converges) {
        expect(StablePathResolver::resolve('/path/0', $canonicalize))->toBe('/path/' . $last);
    } else {
        expect(fn()=>StablePathResolver::resolve('/path/0', $canonicalize))
            ->toThrow(CatalogueException::class, 'did not converge');
    }
})->with([
    'stable on final allowed refinement' => [64,true],
    'one extra refinement required' => [65,false],
]);
