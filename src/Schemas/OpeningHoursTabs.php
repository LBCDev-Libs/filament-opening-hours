<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Schemas;

use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use LBCDev\FilamentOpeningHours\Forms\Components\OpeningCalendarField;
use LBCDev\FilamentOpeningHours\Forms\Components\OpeningExceptionsField;
use LBCDev\FilamentOpeningHours\Forms\Components\OpeningPeriodsField;
use LBCDev\FilamentOpeningHours\Forms\Components\WeeklyScheduleField;

/**
 * Pestañas del editor (semana, excepciones, temporadas y calendario) para incrustarlas en una sección propia.
 */
final class OpeningHoursTabs
{
    public static function make(bool $calendar = true, bool $periods = true): Tabs
    {
        $tabs = [
            Tab::make(__('filament-opening-hours::messages.tabs.week'))->schema([WeeklyScheduleField::make('weekly_schedule')]),
            Tab::make(__('filament-opening-hours::messages.tabs.exceptions'))->schema([OpeningExceptionsField::make('opening_exceptions')]),
        ];

        if ($periods) {
            $tabs[] = Tab::make(__('filament-opening-hours::messages.periods'))->schema([OpeningPeriodsField::make('opening_periods')]);
        }

        if ($calendar) {
            $tabs[] = Tab::make(__('filament-opening-hours::messages.calendar'))->schema([OpeningCalendarField::make('opening_calendar')]);
        }

        return Tabs::make(__('filament-opening-hours::messages.heading'))->tabs($tabs)->columnSpanFull();
    }
}
