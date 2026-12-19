<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Forms\Components;

use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\Period;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class OpeningPeriodsField extends Repeater
{
    private string $weekField = 'weekly_schedule';

    public function weekField(string $name): static
    {
        $this->weekField = $name;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-opening-hours::messages.periods'))
            ->dehydrated(false)
            ->live(onBlur: true)
            ->defaultItems(0)
            ->reorderable(false)
            ->collapsible()
            ->columns(4)
            ->itemLabel(static fn (array $state): ?string => $state['name'] ?? null)
            ->addActionLabel(__('filament-opening-hours::messages.add_period'))
            ->schema([
                TextInput::make('name')->label(__('filament-opening-hours::messages.name'))->required()->maxLength(255),
                ToggleButtons::make('type')
                    ->label(__('filament-opening-hours::messages.period_type'))
                    ->options(__('filament-opening-hours::messages.period_types'))
                    ->default('between')->required()->grouped()->live()
                    ->afterStateUpdated(static function (Set $set): void {
                        $set('start', null);
                        $set('end', null);
                    }),
                Group::make(static function (Get $get): array {
                    $yearly = $get('type') === 'yearly';
                    $dates = [];
                    foreach (['start' => 'from', 'end' => 'until'] as $key => $label) {
                        $field = $yearly
                            ? TextInput::make($key)->placeholder('MM-DD')->maxLength(5)
                            : DatePicker::make($key)->native();
                        $dates[] = $field->label(__("filament-opening-hours::messages.{$label}").($yearly ? ' (MM-DD)' : ''))
                            ->required()->live(onBlur: true);
                    }

                    return $dates;
                })->columns(2)->columnSpan(2),
                WeeklyScheduleField::make('weekly')->embedded()
                    ->label(__('filament-opening-hours::messages.period_week'))
                    ->hintAction(Action::make('copyWeek')
                        ->label(__('filament-opening-hours::messages.copy_week'))
                        ->visible(fn (Get $get): bool => is_array($get('../../'.$this->weekField)))
                        ->action(function (Get $get, Set $set): void {
                            $set('weekly', $get('../../'.$this->weekField));
                        })),
            ])
            ->rules(['present', 'array'])
            ->rule(DayEditor::rule(static fn (mixed $rows): Schedule => new Schedule(new WeeklySchedule, periods: self::parseRows($rows))))
            ->afterStateHydrated(static function (self $component, ?Model $record): void {
                $rows = [];
                if ($record?->exists && method_exists($record, 'openingPeriods')) {
                    foreach ($record->openingPeriods() as $period) {
                        $row = $period->toArray();
                        $row['weekly'] = array_map(DayEditor::forEditor(...), $row['weekly']);
                        $rows[(string) Str::uuid()] = $row;
                    }
                }

                $component->state($rows);
            })
            ->saveRelationshipsUsing(static function (Model $record, array $state): void {
                $record->setOpeningPeriods(self::parseRows($state));
            });
    }

    /** @return list<Period> */
    public static function parseRows(mixed $rows): array
    {
        if (! is_array($rows)) {
            throw new InvalidScheduleException('invalid_period', 'Expected a list.');
        }

        $periods = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['name'] ?? null) || blank($row['name'])
                || ! is_string($row['start'] ?? null) || ! is_string($row['end'] ?? null)) {
                throw new InvalidScheduleException('invalid_period', 'Incomplete period.');
            }

            $week = WeeklyScheduleField::parseWeek($row['weekly'] ?? null);
            $periods[] = match ($row['type'] ?? null) {
                'between' => Period::between($row['name'], $row['start'], $row['end'], $week),
                'yearly' => Period::yearly($row['name'], $row['start'], $row['end'], $week),
                default => throw new InvalidScheduleException('invalid_period', 'Unknown period type.'),
            };
        }

        return $periods;
    }
}
