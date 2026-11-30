<?php

declare(strict_types=1);

namespace Componenta\I18n\Internal;

use Componenta\I18n\CatalogueException;

/**
 * Resolve a native pathname until it is stable. In particular, Windows can
 * return only a partially resolved directory link on an individual call.
 *
 * @internal
 */
final class StablePathResolver
{
    private const int MAX_REFINEMENTS = 64;

    /**
     * A false first result is an unresolved path; after any successful
     * resolution, losing the path or failing to converge is an error.
     * The resolver must return normalized paths suitable for exact comparison.
     *
     * @param \Closure(string): (string|false) $canonicalize
     * @throws CatalogueException
     */
    public static function resolve(string $path, \Closure $canonicalize): string|false
    {
        $resolved = $canonicalize($path);
        if ($resolved === false) {
            return false;
        }

        for ($i = 0; $i < self::MAX_REFINEMENTS; ++$i) {
            $next = $canonicalize($resolved);
            if ($next === false) {
                throw new CatalogueException('Cannot fully resolve catalogue filesystem path.');
            }
            if ($next === $resolved) {
                return $next;
            }
            $resolved = $next;
        }

        throw new CatalogueException('Catalogue filesystem path resolution did not converge.');
    }
}
