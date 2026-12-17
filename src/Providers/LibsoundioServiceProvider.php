<?php

namespace Jovian\Media\Libsoundio\Providers;

use Surface\Media\SoundOutputManager;
use Voyager\NutsAndBolts\ServiceProvider;
use Jovian\Media\Libsoundio\Media\LibsoundioOutput;

class LibsoundioServiceProvider extends ServiceProvider
{
    /**
     * Adds this library's output to topside's manager, for config.media.output to name.
     */
    public function register(): void
    {
        $this->mergeConfigFrom($this->config(), 'soundio');

        $this->callAfterResolving(
            SoundOutputManager::class,
            fn(SoundOutputManager $outputs) => $outputs->extend(
                'libsoundio',
                fn() => new LibsoundioOutput($this->app['config']['soundio.backend']),
            ),
        );
    }

    public function boot(): void
    {
        $this->publishes([$this->config() => $this->app->configPath('soundio.php')], 'surface-config');
    }

    private function config(): string
    {
        return dirname(__DIR__, 2).'/config/soundio.php';
    }
}
