<?php

declare(strict_types=1);

namespace Componenta\I18n;

/** Merge all available resources; earlier sources override later ones per key. */
final readonly class CompositeMessageLoader implements MessageLoaderInterface
{
    /** @var list<MessageLoaderInterface> */
    private array $loaders;

    public function __construct(MessageLoaderInterface ...$loaders)
    {
        $this->loaders = array_values($loaders);
    }

    public function load(Locale $locale, string $domain): ?array
    {
        $result = null;
        foreach ($this->loaders as $loader) {
            $messages = $loader->load($locale, $domain);
            if ($messages !== null) {
                $result ??= [];
                foreach ($messages as $id => $message) {
                    if (!array_key_exists($id, $result)) {
                        $result[$id] = $message;
                    }
                }
            }
        }
        return $result;
    }
}
