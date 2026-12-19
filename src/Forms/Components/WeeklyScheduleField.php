<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Forms\Components;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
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

    public function embedded(): static
    {
        return $this->afterStateHydrated(null)
            ->saveRelationshipsUsing(null)
            ->default((new WeeklySchedule)->toArray())
            ->columnSpanFull();
    }

    public static function parseWeek(mixed $state): WeeklySchedule
    {
        if (! is_array($state) || count($state) !== 7) {
            throw new InvalidScheduleException('invalid_schedule', 'Expected seven days.');
        }

        return WeeklySchedule::fromArray(array_map(DayEditor::forSchedule(...), $state));
    }

    private function day(int $iso): Group
    {
        $actions = [];
        foreach (['weekdays' => range(1, 5), 'weekend' => [6, 7], 'all' => range(1, 7)] as $group => $days) {
            $actions[] = Action::make("copy_{$iso}_{$group}")
                ->label(__("filament-opening-hours::messages.copy.{$group}"))
                ->action(fn () => $this->copyDay($iso, $days));
        }

        $day = __("filament-opening-hours::messages.days.{$iso}");

        return Group::make()
            ->statePath((string) $iso)
            ->schema(Schema::make()->inline()->extraAttributes(['style' => 'gap: .5rem'])->components([
                Text::make(__("filament-opening-hours::messages.short_days.{$iso}"))
                    ->extraAttributes(['style' => 'display: inline-block; width: 2.5rem', 'title' => $day]),
                ...DayEditor::fields(),
                ActionGroup::make($actions)
                    ->label(__('filament-opening-hours::messages.copy_day', ['day' => $day]))
                    ->icon(Heroicon::EllipsisVertical)
                    ->iconButton(),
            ]));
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
