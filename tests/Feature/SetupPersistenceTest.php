<?php

use Devdojo\Billing\Livewire\Setup\Appearance;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

/**
 * The config-writer persists to a real config file under base_path('config').
 * We stage a writable copy of style.php there and clean it up afterwards.
 */
beforeEach(function () {
    $this->configDir = base_path('config/devdojo/billing');
    File::ensureDirectoryExists($this->configDir);
    File::copy(__DIR__.'/../../config/devdojo/billing/style.php', $this->configDir.'/style.php');
});

afterEach(function () {
    File::deleteDirectory(base_path('config/devdojo'));
});

test('the appearance setup component persists the accent color to the config file', function () {
    expect(config('devdojo.billing.style.color'))->toBe('blue');

    Livewire::test(Appearance::class)
        ->assertSet('color', 'blue')
        ->set('color', 'purple');

    // Written through to the config file by devdojo/config-writer.
    expect(File::get($this->configDir.'/style.php'))->toContain("'purple'");
    expect(config('devdojo.billing.style.color'))->toBe('purple');
});

test('the appearance component exposes the available colors', function () {
    Livewire::test(Appearance::class)
        ->assertSet('logo_height', '36')
        ->assertSee('Accent color');
});
