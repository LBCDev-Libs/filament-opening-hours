<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Forms\Components;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;

/** @internal */
final class DayEditor
{
    public static function fields(): array
    {
        $type = ToggleButtons::make('type')
            ->label(__('filament-opening-hours::messages.type'))
            ->hiddenLabel()
            ->options(__('filament-opening-hours::messages.types'))
            ->default('closed')
            ->required()
            ->inline()
            ->grouped()
            ->live()
            ->afterStateUpdated(static function (Set $set, ?string $state): void {
                if ($state !== 'custom') {
                    $set('ranges', []);
                }
            });

        if (method_exists($type, 'size')) {
            $type->size(Size::Small);
        }

        return [
            $type,
            Repeater::make('ranges')
                ->view('filament-opening-hours::compact-repeater', ['inlineItems' => true])
                ->label(__('filament-opening-hours::messages.ranges'))
                ->hiddenLabel()
                ->grow()
                ->live(onBlur: true)
                ->visible(static fn (Get $get): bool => $get('type') === 'custom')
                ->defaultItems(0)
                ->reorderable(false)
                ->addActionLabel(__('filament-opening-hours::messages.add_range'))
                ->addAction(static fn (Action $action): Action => $action->link()->icon(Heroicon::Plus))
                ->deleteAction(static fn (Action $action): Action => $action->icon(Heroicon::XMark))
                ->schema([
                    TimePicker::make('0')
                        ->label(__('filament-opening-hours::messages.from'))
                        ->hiddenLabel()
                        ->live(onBlur: true)->native()->seconds(false)->format('H:i')->required(),
                    TimePicker::make('1')
                        ->label(__('filament-opening-hours::messages.until'))
                        ->hiddenLabel()
                        ->prefix('–')
                        ->extraInputAttributes(['title' => __('filament-opening-hours::messages.midnight')])
                        ->live(onBlur: true)->native()->seconds(false)->format('H:i')->required(),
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
