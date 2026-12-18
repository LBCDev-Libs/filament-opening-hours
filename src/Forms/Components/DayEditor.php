<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Forms\Components;

use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;

/** @internal */
final class DayEditor
{
    public static function fields(): array
    {
        return [
            ToggleButtons::make('type')
                ->label(__('filament-opening-hours::messages.type'))
                ->options(__('filament-opening-hours::messages.types'))
                ->default('closed')
                ->required()
                ->inline()
                ->live()
                ->afterStateUpdated(static function (Set $set, ?string $state): void {
                    if ($state !== 'custom') {
                        $set('ranges', []);
                    }
                }),
            Repeater::make('ranges')
                ->label(__('filament-opening-hours::messages.ranges'))
                ->visible(static fn (Get $get): bool => $get('type') === 'custom')
                ->defaultItems(0)
                ->reorderable(false)
                ->addActionLabel(__('filament-opening-hours::messages.add_range'))
                ->columns(2)
                ->schema([
                    TimePicker::make('0')
                        ->label(__('filament-opening-hours::messages.from'))
                        ->native()->seconds(false)->format('H:i')->required(),
                    TimePicker::make('1')
                        ->label(__('filament-opening-hours::messages.until'))
                        ->helperText(__('filament-opening-hours::messages.midnight'))
                        ->native()->seconds(false)->format('H:i')->required(),
                ]),
        ];
    }

    public static function forEditor(array $day): array
    {
        foreach ($day['ranges'] as $key => $pair) {
            if ($pair[1] === '24:00') {
                $day['ranges'][$key][1] = '00:00';
            }
        }

        return $day;
    }

    public static function forSchedule(mixed $day): array
    {
        if (! is_array($day) || ! is_array($day['ranges'] ?? [])) {
            throw new InvalidScheduleException('invalid_schedule', 'Invalid day.');
        }

        // Filament keys repeater items by UUID. The core expects a list of pairs.
        $ranges = [];
        foreach ($day['ranges'] ?? [] as $pair) {
            if (! is_array($pair) || count($pair) !== 2 || ! isset($pair[0], $pair[1])) {
                throw new InvalidScheduleException('invalid_range', 'Invalid pair.');
            }

            $ranges[] = [$pair[0], $pair[1] === '00:00' ? '24:00' : $pair[1]];
        }

        return ['type' => $day['type'] ?? null, 'ranges' => $ranges];
    }

    public static function rule(Closure $parse): Closure
    {
        return static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($parse): void {
            try {
                $parse($value);
            } catch (InvalidScheduleException $error) {
                $fail(__('filament-opening-hours::messages.errors.'.$error->getErrorCode()));
            }
        };
    }
}
