<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Forms\Components;

use DateTimeImmutable;
use DateTimeZone;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LBCDev\ScheduleCore\Exceptions\InvalidScheduleException;
use LBCDev\ScheduleCore\Schedule;
use LBCDev\ScheduleCore\ValueObjects\TimeRange;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;

class OpeningCalendarField extends Field
{
    protected string $view = 'filament-opening-hours::calendar';

    private string $weekField = 'weekly_schedule';

    private string $exceptionsField = 'opening_exceptions';

    private string $periodsField = 'opening_periods';

    public function fields(string $week = 'weekly_schedule', string $exceptions = 'opening_exceptions', string $periods = 'opening_periods'): static
    {
        $this->weekField = $week;
        $this->exceptionsField = $exceptions;
        $this->periodsField = $periods;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-opening-hours::messages.calendar'))
            ->dehydrated(false)
            ->registerActions([
                Action::make('editDay')
                    ->disabled(static fn (self $component): bool => ! $component->canEditDays())
                    ->modalHeading(static fn (array $arguments): string => __('filament-opening-hours::messages.edit_day', ['date' => $arguments['date'] ?? '']))
                    ->modalSubmitActionLabel(__('filament-opening-hours::messages.apply'))
                    ->schema([
                        DatePicker::make('end_date')->label(__('filament-opening-hours::messages.until'))->native(),
                        ...DayEditor::fields(),
                        TextInput::make('reason')->label(__('filament-opening-hours::messages.reason'))->string(),
                    ])
                    ->fillForm(static function (self $component, array $arguments): array {
                        $rows = ($component->makeGetUtility())($component->exceptionsField);
                        $key = self::matchingKey($rows, $arguments);

                        return $key === null
                            ? ['type' => 'closed', 'ranges' => [], 'end_date' => $arguments['end_date'] ?? null]
                            : $rows[$key];
                    })
                    ->extraModalFooterActions(static function (Action $action, self $component, array $arguments): array {
                        $rows = ($component->makeGetUtility())($component->exceptionsField);
                        if (self::matchingKey($rows, $arguments) === null) {
                            return [];
                        }

                        return [
                            $action->makeModalSubmitAction('removeException', ['remove' => true])
                                ->label(__('filament-opening-hours::messages.remove_exception'))->color('danger'),
                        ];
                    })
                    ->action(static function (self $component, array $data, array $arguments, Schema $schema): void {
                        $component->applyException($arguments, $data, $schema);
                    }),
            ]);
    }

    public function canEditDays(): bool
    {
        $root = $this->getRootContainer();
        if (! method_exists($root, 'getComponentByStatePath')) {
            return ! $this->isDisabled() && is_array(($this->makeGetUtility())($this->exceptionsField));
        }

        $field = $root->getComponentByStatePath(
            $this->resolveRelativeStatePath($this->exceptionsField),
            withAbsoluteStatePath: true,
        );

        return ! $this->isDisabled() && $field instanceof OpeningExceptionsField && ! $field->isDisabled()
            && is_array($field->getState());
    }

    private static function matchingKey(array $rows, array $arguments): int|string|null
    {
        $date = $arguments['date'] ?? null;
        foreach ($rows as $key => $row) {
            if (($row['date'] ?? null) === $date && (($row['end_date'] ?? null) ?: $date) === ($arguments['end_date'] ?? $date)) {
                return $key;
            }
        }

        return null;
    }

    private function applyException(array $arguments, array $data, Schema $schema): void
    {
        $rows = ($this->makeGetUtility())($this->exceptionsField);
        $key = self::matchingKey($rows, $arguments);

        if ($arguments['remove'] ?? false) {
            if ($key === null) {
                return;
            }

            unset($rows[$key]);
        } else {
            $rows[$key ?? (string) Str::uuid()] = [
                'date' => $arguments['date'] ?? null,
                'end_date' => $data['end_date'] ?? null,
                'type' => $data['type'],
                'ranges' => $data['ranges'] ?? [],
                'reason' => $data['reason'] ?? null,
            ];

            try {
                new Schedule(new WeeklySchedule, OpeningExceptionsField::parseRows($rows));
            } catch (InvalidScheduleException $error) {
                throw ValidationException::withMessages([
                    $schema->getStatePath().'.end_date' => __('filament-opening-hours::messages.errors.'.$error->getErrorCode()),
                ]);
            }
        }

        ($this->makeSetUtility())($this->exceptionsField, $rows);
    }

    private function owner(): ?Model
    {
        $record = $this->getRecord();

        return $record instanceof Model && $record->exists && method_exists($record, 'openingHoursTimezone') ? $record : null;
    }

    public function todayDate(): string
    {
        return now($this->owner()?->openingHoursTimezone() ?? config('opening-hours.timezone'))->toDateString();
    }

    private function previewSchedule(): Schedule
    {
        $get = $this->makeGetUtility();
        $record = $this->owner();
        $week = $get($this->weekField);
        $periods = $get($this->periodsField);

        return new Schedule(
            $week === null ? ($record?->weeklySchedule() ?? new WeeklySchedule) : WeeklyScheduleField::parseWeek($week),
            OpeningExceptionsField::parseRows($get($this->exceptionsField) ?? OpeningExceptionsField::recordRows($record)),
            $record?->openingHoursTimezone() ?? config('opening-hours.timezone') ?? config('app.timezone'),
            $periods === null ? ($record?->openingPeriods() ?? []) : OpeningPeriodsField::parseRows($periods),
        );
    }

    /** @return array<int, array<string, array{category: string, title: string, weekday: int}>> */
    public function calendarDays(int $year): array
    {
        $schedule = $this->previewSchedule();
        $months = [];
        $first = new DateTimeImmutable(sprintf('%04d-01-01', $year), new DateTimeZone('UTC'));
        $count = $first->format('L') === '1' ? 366 : 365;

        for ($i = 0, $day = $first; $i < $count; $i++, $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $resolved = $schedule->resolveDate($date);
            $hours = $resolved['schedule'];
            $category = match ($resolved['source']) {
                'exception' => $hours->isClosed() ? 'holiday' : 'special',
                'period' => 'period',
                'weekly' => $hours->isClosed() ? 'closed' : 'regular',
            };
            $label = __('filament-opening-hours::messages.legend.'.$category);
            $name = $resolved['name'];
            if (filled($name)) {
                $label .= ' '.$name;
            }

            $times = $hours->type->value === 'custom'
                ? implode(', ', array_map(static fn (TimeRange $range): string => $range->start().'–'.$range->end(), $hours->ranges()))
                : __('filament-opening-hours::messages.types.'.$hours->type->value);

            $months[(int) $day->format('n')][$date] = [
                'category' => $category,
                'title' => $label.': '.$times,
                'weekday' => (int) $day->format('N'),
            ];
        }

        return $months;
    }
}
