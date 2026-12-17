<?php

use Surface\Media\Media;
use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Media\SoundOutputManager;
use Surface\Media\MediaServiceProvider;
use Jovian\Media\Libsoundio\Providers\LibsoundioServiceProvider;

/*
 * Everything is played through libsoundio's dummy backend, which keeps time and is not heard.
 */

it('plays what it is given, on time, and stands still while it is paused', function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([
        'media' => ['output' => 'libsoundio'],
        'soundio' => ['backend' => 'dummy'],
    ]));
    (new MediaServiceProvider($app))->register();
    (new LibsoundioServiceProvider($app))->register();
    $output = $app->make(SoundOutputManager::class)->output('libsoundio');

    $format = $output->open(48_000, 2);
    expect([$format->rate, $format->channels])->toBe([48_000, 2])
        ->and($output->room())->toBeGreaterThanOrEqual(12_000)
        ->and($output->queued())->toBe(0.0);

    // Nothing was written at address(), and memory nothing was written to is silence.
    expect($output->address())->toBeGreaterThan(0);
    $output->wrote(12_000);
    expect($output->queued())->toBeGreaterThanOrEqual(0.25);

    $began = microtime(true);
    $output->start();
    usleep(60_000);
    $output->pause();
    usleep(60_000);
    $paused = $output->queued();
    usleep(60_000);
    expect($output->queued())->toBe($paused)
        ->and($paused)->toBeGreaterThan(0.0);

    $output->start();

    while (($output->queued() > 0.0) && (microtime(true) - $began < 3.0)) {
        usleep(2_000);
    }

    expect($output->queued())->toBe(0.0)
        ->and(microtime(true) - $began)->toBeBetween(0.3, 0.8);

    $output->wrote(4_800);
    $output->clear();
    expect($output->queued())->toBe(0.0);

    $output->close();
    expect($output->room())->toBe(0);
});
