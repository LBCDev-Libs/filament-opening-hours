<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours;

use Filament\Contracts\Plugin;
use Filament\Panel;

class FilamentOpeningHoursPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'filament-opening-hours';
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}
}
