<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Forms\Components;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;

class OpeningExceptionsField extends Repeater
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-opening-hours::messages.exceptions'))
            ->view('filament-opening-hours::compact-repeater', ['inlineItems' => false])
            ->dehydrated(false)
            ->defaultItems(0)
            ->reorderable(false)
            ->addActionLabel(__('filament-opening-hours::messages.add_exception'))
            ->schema([
                DatePicker::make('date')
                    ->label(__('filament-opening-hours::messages.date'))
                    ->hiddenLabel()
                    ->native()
                    ->required(),
                ...DayEditor::fields(),
                TextInput::make('reason')
                    ->label(__('filament-opening-hours::messages.reason'))
                    ->hiddenLabel()
                    ->placeholder(__('filament-opening-hours::messages.reason'))
                    ->string(),
            ])
            ->rules(['present', 'array'])
            ->rule(DayEditor::rule(self::parseRows(...)))
            ->afterStateHydrated(static function (self $component, ?Model $record): void {
                $rows = [];
                if ($record?->exists && method_exists($record, 'openingHourExceptions')) {
                    $record->loadMissing('openingHourExceptions');
                    foreach ($record->openingHourExceptions->sortBy('date') as $row) {
                        $rows[(string) Str::uuid()] = DayEditor::forEditor([
                            'date' => $row->date,
                            'type' => $row->day_type,
                            'ranges' => $row->ranges ?? [],
                            'reason' => $row->reason,
                        ]);
                    }
                }

                $component->state($rows);
            })
            ->saveRelationshipsUsing(static function (Model $record, array $state): void {
                $exceptions = self::parseRows($state);
                $record->getConnection()->transaction(static function () use ($record, $exceptions): void {
                    foreach ($record->openingHourExceptions()->pluck('date') as $date) {
                        if (! isset($exceptions[$date])) {
                            $record->removeOpeningException($date);
                        }
                    }

                    foreach ($exceptions as $exception) {
                        $record->addOpeningException($exception);
                    }
                });
            });
    }

    private static function parseRows(mixed $rows): array
    {
        if (! is_array($rows)) {
            throw new InvalidScheduleException('invalid_schedule', 'Expected a list.');
        }

        $exceptions = [];
        foreach ($rows as $row) {
            $date = $row['date'] ?? null;
            if (! is_string($date)) {
                throw new InvalidScheduleException('invalid_date', 'Expected a date.');
            }

            if (isset($exceptions[$date])) {
                throw new InvalidScheduleException('duplicate_date', 'Duplicate date.');
            }

            $reason = $row['reason'] ?? null;
            if ($reason !== null && ! is_string($reason)) {
                throw new InvalidScheduleException('invalid_reason', 'Invalid reason.');
            }

            $exceptions[$date] = new ScheduleException(
                $date,
                DaySchedule::fromArray(DayEditor::forSchedule($row)),
                filled($reason) ? $reason : null,
            );
        }

        return $exceptions;
    }
}
