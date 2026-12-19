<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Schemas;

use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Model;
use LBCDev\FilamentOpeningHours\Forms\Components\OpeningExceptionsField;
use LBCDev\FilamentOpeningHours\Forms\Components\WeeklyScheduleField;

final class OpeningHoursSection
{
    public static function make(?bool $collapsed = null): Section
    {
        $hasHours = static fn (?Model $record): bool => $record?->exists && $record->hasOpeningHours();

        return Section::make(__('filament-opening-hours::messages.heading'))
            ->collapsible()
            ->collapsed($collapsed ?? $hasHours)
            ->description(static fn (?Model $record): ?string => $hasHours($record) ? $record->openingHoursSummary() : null)
            ->columnSpanFull()
            ->schema([
                WeeklyScheduleField::make('weekly_schedule'),
                OpeningExceptionsField::make('opening_exceptions'),
            ]);
    }
}
