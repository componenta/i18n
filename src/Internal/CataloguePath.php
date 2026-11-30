<?php

declare(strict_types=1);

namespace Componenta\I18n\Internal;

use Componenta\I18n\{CatalogueException, Locale};

/** @internal */
final readonly class CataloguePath
{
    private string $root;

    public function __construct(string $directory)
    {
        $root = realpath($directory);
        if ($root === false || !is_dir($root)) {
            throw new CatalogueException('Catalogue root must be an existing directory.');
        }
        $this->root = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    }

    public function resolve(Locale $locale, string $domain, string $extension): ?string
    {
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,127}\z/D', $domain) !== 1
            || str_contains($domain, '..')) {
            throw new CatalogueException('Invalid file catalogue domain.');
        }

        $directory = $this->root . $locale->tag;
        $file = $directory . DIRECTORY_SEPARATOR . $domain . '.' . $extension;
        // Check the parent too: a symlink to an external directory is not a miss.
        $parent = realpath($directory);
        if ($parent === false) {
            if (is_link($directory) || file_exists($directory)) {
                throw new CatalogueException('Invalid catalogue locale directory.');
            }
            return null;
        }
        if (!$this->inside($parent) || !is_dir($parent) || !is_readable($parent)) {
            throw new CatalogueException('Catalogue locale directory is inaccessible or outside the root.');
        }
        $resolved = realpath($file);
        if ($resolved === false) {
            if (is_link($file) || file_exists($file)) {
                throw new CatalogueException('Invalid catalogue file.');
            }
            return null;
        }
        if (!$this->inside($resolved) || !is_file($resolved) || !is_readable($resolved)) {
            throw new CatalogueException('Catalogue file is inaccessible or outside the root.');
        }
        return $resolved;
    }

    private function inside(string $path): bool
    {
        return str_starts_with($path, $this->root);
    }
}
