<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Forms\Components;

use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Fieldset;
use Illuminate\Database\Eloquent\Model;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class WeeklyScheduleField extends Field
{
    protected string $view = 'filament-opening-hours::weekly';

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-opening-hours::messages.week'))
            ->dehydrated(false)
            ->required()
            ->rule(DayEditor::rule(self::parseWeek(...)))
            ->schema(static fn (self $component): array => array_map($component->day(...), range(1, 7)))
            ->afterStateHydrated(static function (self $component, ?Model $record): void {
                $week = $record?->exists && method_exists($record, 'weeklySchedule')
                    ? $record->weeklySchedule()
                    : new WeeklySchedule;

                $component->state(array_map(DayEditor::forEditor(...), $week->toArray()));
            })
            ->saveRelationshipsUsing(static function (Model $record, array $state): void {
                $record->setWeeklySchedule(self::parseWeek($state));
            });
    }

    private static function parseWeek(mixed $state): WeeklySchedule
    {
        if (! is_array($state) || count($state) !== 7) {
            throw new InvalidScheduleException('invalid_schedule', 'Expected seven days.');
        }

        return WeeklySchedule::fromArray(array_map(DayEditor::forSchedule(...), $state));
    }

    private function day(int $iso): Fieldset
    {
        $actions = [];
        foreach (['weekdays' => range(1, 5), 'weekend' => [6, 7], 'all' => range(1, 7)] as $group => $days) {
            $actions[] = Action::make("copy_{$iso}_{$group}")
                ->label(__("filament-opening-hours::messages.copy.{$group}"))
                ->link()
                ->action(fn () => $this->copyDay($iso, $days));
        }

        return Fieldset::make(__("filament-opening-hours::messages.days.{$iso}"))
            ->statePath((string) $iso)
            ->columns(1)
            ->schema([
                ...DayEditor::fields(),
                Actions::make($actions),
            ]);
    }

    private function copyDay(int $from, array $days): void
    {
        $week = $this->getState();
        foreach ($days as $day) {
            $week[$day] = $week[$from];
        }

        $this->state($week);
    }
}
