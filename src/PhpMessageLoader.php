<?php

declare(strict_types=1);

namespace Componenta\I18n;

use Componenta\I18n\Internal\CataloguePath;
use Componenta\I18n\Internal\MessageMap;

/** Loads executable PHP resources. Only use trusted, deployment-controlled files. */
final readonly class PhpMessageLoader implements MessageLoaderInterface
{
    private CataloguePath $path;

    public function __construct(string $directory)
    {
        $this->path = new CataloguePath($directory);
    }

    public function load(Locale $locale, string $domain): ?array
    {
        $file = $this->path->resolve($locale, $domain, 'php');
        if ($file === null) {
            return null;
        }
        try {
            $data = (static fn(string $file): mixed => require $file)($file);
        } catch (\Throwable $error) {
            throw new CatalogueException('PHP catalogue failed to load.', previous: $error);
        }
        if (!is_array($data)) {
            throw new CatalogueException('PHP catalogue must return an array.');
        }
        return MessageMap::flatten($data);
    }
}
