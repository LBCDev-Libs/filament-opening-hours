<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Schemas;

use Filament\Schemas\Components\Section;
use LBCDev\FilamentOpeningHours\Forms\Components\OpeningExceptionsField;
use LBCDev\FilamentOpeningHours\Forms\Components\WeeklyScheduleField;

final class OpeningHoursSection
{
    public static function make(): Section
    {
        return Section::make(__('filament-opening-hours::messages.heading'))
            ->collapsible()
            ->columnSpanFull()
            ->schema([
                WeeklyScheduleField::make('weekly_schedule'),
                OpeningExceptionsField::make('opening_exceptions'),
            ]);
    }
}
