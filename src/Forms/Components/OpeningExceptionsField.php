<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Forms\Components;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class OpeningExceptionsField extends Repeater
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-opening-hours::messages.exceptions'))
            ->view('filament-opening-hours::compact-repeater', ['inlineItems' => false])
            ->dehydrated(false)
            ->live(onBlur: true)
            ->defaultItems(0)
            ->reorderable(false)
            ->addActionLabel(__('filament-opening-hours::messages.add_exception'))
            ->schema([
                DatePicker::make('date')
                    ->label(__('filament-opening-hours::messages.date'))
                    ->hiddenLabel()
                    ->native()
                    ->required(),
                DatePicker::make('end_date')
                    ->label(__('filament-opening-hours::messages.until'))
                    ->hiddenLabel()
                    ->prefix(__('filament-opening-hours::messages.until'))
                    ->native(),
                ...DayEditor::fields(),
                TextInput::make('reason')
                    ->label(__('filament-opening-hours::messages.reason'))
                    ->hiddenLabel()
                    ->placeholder(__('filament-opening-hours::messages.reason'))
                    ->string(),
            ])
            ->rules(['present', 'array'])
            ->rule(DayEditor::rule(static fn (mixed $rows): Schedule => new Schedule(new WeeklySchedule, self::parseRows($rows))))
            ->afterStateHydrated(static function (self $component, ?Model $record): void {
                $component->state(self::recordRows($record));
            })
            ->saveRelationshipsUsing(static function (Model $record, array $state): void {
                $exceptions = self::parseRows($state);
                $record->getConnection()->transaction(static function () use ($record, $exceptions): void {
                    $keep = [];
                    foreach ($exceptions as $exception) {
                        $keep[$exception->date][$exception->endDate ?? ''] = true;
                    }

                    foreach ($record->openingHourExceptions()->get(['date', 'end_date']) as $row) {
                        if (! isset($keep[$row->date][$row->end_date ?? ''])) {
                            $record->removeOpeningException($row->date, $row->end_date);
                        }
                    }

                    foreach ($exceptions as $exception) {
                        $record->addOpeningException($exception);
                    }
                });
            });
    }

    public static function recordRows(?Model $record): array
    {
        $rows = [];
        if ($record?->exists && method_exists($record, 'openingHourExceptions')) {
            $record->loadMissing('openingHourExceptions');
            foreach ($record->openingHourExceptions->sortBy('date') as $row) {
                $rows[(string) Str::uuid()] = DayEditor::forEditor([
                    'date' => $row->date,
                    'end_date' => $row->end_date,
                    'type' => $row->day_type,
                    'ranges' => $row->ranges ?? [],
                    'reason' => $row->reason,
                ]);
            }
        }

        return $rows;
    }

    /** @return list<ScheduleException> */
    public static function parseRows(mixed $rows): array
    {
        if (! is_array($rows)) {
            throw new InvalidScheduleException('invalid_schedule', 'Expected a list.');
        }

        $exceptions = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw new InvalidScheduleException('invalid_exception', 'Expected an exception.');
            }

            if (! is_string($row['date'] ?? null) || (isset($row['end_date']) && ! is_string($row['end_date']))) {
                throw new InvalidScheduleException('invalid_date', 'Expected a date.');
            }

            $reason = $row['reason'] ?? null;
            if ($reason !== null && ! is_string($reason)) {
                throw new InvalidScheduleException('invalid_reason', 'Invalid reason.');
            }

            $exceptions[] = ScheduleException::fromArray([
                ...DayEditor::forSchedule($row),
                'date' => $row['date'],
                'end_date' => ($row['end_date'] ?? '') === '' ? null : $row['end_date'],
                'reason' => filled($reason) ? $reason : null,
            ]);
        }

        return $exceptions;
    }
}
