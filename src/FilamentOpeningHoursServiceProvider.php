<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours;

use Illuminate\Support\ServiceProvider;

class FilamentOpeningHoursServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadTranslationsFrom($root.'/lang', 'filament-opening-hours');
        $this->loadViewsFrom($root.'/resources/views', 'filament-opening-hours');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                $root.'/lang' => lang_path('vendor/filament-opening-hours'),
            ], 'filament-opening-hours-translations');
        }
    }
}
