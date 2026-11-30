<?php

declare(strict_types=1);

namespace Componenta\I18n\Benchmarks;

use Componenta\I18n\{JsonMessageLoader, Locale};
use PhpBench\Attributes as Bench;

#[Bench\BeforeMethods('setUp')]
#[Bench\AfterMethods('tearDown')]
#[Bench\Revs(1)]
#[Bench\Iterations(5)]
final class CatalogueBench
{
    private string $root;
    private JsonMessageLoader $loader;
    private Locale $locale;

    public function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/i18n-bench-' . bin2hex(random_bytes(12));
        mkdir($this->root . '/en', 0700, true);
        $messages = [];
        for ($group = 0; $group < 100; ++$group) {
            $entries = [];
            for ($id = 0; $id < 100; ++$id) {
                $entries['key' . $id] = 'Translated value ' . $id;
            }
            $messages['group' . $group] = $entries;
        }
        file_put_contents($this->root . '/en/messages.json', json_encode($messages, JSON_THROW_ON_ERROR));
        $this->loader = new JsonMessageLoader($this->root);
        $this->locale = new Locale('en');
    }

    public function benchLargeJsonResource(): void
    {
        $this->loader->load($this->locale, 'messages');
    }

    public function tearDown(): void
    {
        unlink($this->root . '/en/messages.json');
        rmdir($this->root . '/en');
        rmdir($this->root);
    }
}
