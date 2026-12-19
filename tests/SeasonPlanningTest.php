<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Tests;

use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use LBCDev\FilamentOpeningHours\Forms\Components\OpeningCalendarField;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\Period;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use Livewire\Livewire;

class SeasonPlanningTest extends TestCase
{
    public function test_tabs_can_be_omitted_independently_without_changing_the_summary(): void
    {
        $venue = Venue::create();
        $venue->setWeeklySchedule(new WeeklySchedule([1 => DaySchedule::allDay()]));

        foreach ([true, false] as $calendar) {
            foreach ([true, false] as $periods) {
                $form = Livewire::test(VenueForm::class, compact('venue', 'calendar', 'periods'));
                $section = $form->instance()->form->getComponents()[0];
                $this->assertTrue($section->isCollapsed());
                $this->assertSame($venue->openingHoursSummary(), $section->getDescription());
                $tabs = $section->getChildSchema()->getComponents()[0];
                $this->assertInstanceOf(Tabs::class, $tabs);
                $this->assertSame([
                    'Semana', 'Excepciones',
                    ...($periods ? ['Temporadas'] : []),
                    ...($calendar ? ['Calendario'] : []),
                ], array_map(static fn (Tab $tab): string => $tab->getLabel(), $tabs->getChildSchema()->getComponents()));
            }
        }
    }

    public function test_range_and_single_day_sharing_a_start_are_saved_and_removed_independently(): void
    {
        $venue = Venue::create();
        $range = new ScheduleException('2025-01-02', DaySchedule::closed(), 'Vacaciones', '2025-01-09');
        $single = new ScheduleException($range->date, DaySchedule::allDay());
        Livewire::test(VenueForm::class, ['venue' => $venue])
            ->set('data.opening_exceptions', [$range->toArray(), $single->toArray()])
            ->call('save')->assertHasNoErrors();

        $form = Livewire::test(VenueForm::class, ['venue' => $venue->fresh()]);
        $rows = $form->get('data.opening_exceptions');
        $this->assertCount(2, $rows);
        $key = array_search($range->toArray(), $rows);
        $this->assertNotFalse($key);
        $form->set("data.opening_exceptions.{$key}.end_date", '2025-01-05')->call('save')->assertHasNoErrors();
        $this->assertSame(2, $venue->openingHourExceptions()->count());
        $this->assertSame('2025-01-05', $venue->openingHourExceptions()->whereNotNull('end_date')->sole()->end_date);
        $form->set('data.opening_exceptions', [$single->toArray()])->call('save')->assertHasNoErrors();
        $this->assertNull($venue->openingHourExceptions()->sole()->end_date);
    }

    public function test_seasons_round_trip_with_independent_weeks_and_overnight_hours(): void
    {
        $winter = Period::yearly('Invierno', '12-15', '01-10', new WeeklySchedule([5 => DaySchedule::custom(['22:00-02:00'])]));
        $fair = Period::between('Feria', '2025-01-01', '2025-01-03', new WeeklySchedule([1 => DaySchedule::custom(['08:00-24:00'])]));
        Livewire::test(VenueForm::class)
            ->set('data.opening_periods', [$winter->toArray(), $fair->toArray()])
            ->call('save')->assertHasNoErrors()->assertSet('attributesToSave', []);

        $venue = Venue::sole();
        $this->assertEquals([$winter, $fair], $venue->openingPeriods());
        $form = Livewire::test(VenueForm::class, ['venue' => $venue]);
        [$annual, $fixed] = array_values($form->get('data.opening_periods'));
        $this->assertSame($winter->toArray(), $annual);
        $this->assertSame('00:00', $fixed['weekly'][1]['ranges'][0][1]);
        $form->call('save')->assertHasNoErrors();
        $this->assertEquals([$winter, $fair], $venue->fresh()->openingPeriods());
        $this->assertTrue($venue->fresh()->weeklySchedule()->isEmpty());
        $form->set('data.opening_periods', [])->call('save')->assertHasNoErrors();
        $this->assertSame([], $venue->fresh()->openingPeriods());
    }

    public function test_new_season_can_copy_the_unsaved_week_without_linking_it(): void
    {
        $form = Livewire::test(VenueForm::class)
            ->set('data.weekly_schedule.1.type', 'all_day')
            ->call('mountAction', 'add', [], ['schemaComponent' => 'form.opening_periods']);
        $key = array_key_first($form->get('data.opening_periods'));
        $path = "opening_periods.{$key}.weekly";
        $form->assertSet("data.{$path}.1.type", 'closed')
            ->call('mountAction', 'copyWeek', [], ['schemaComponent' => "form.{$path}"])
            ->assertSet("data.{$path}.1.type", 'all_day')
            ->set("data.{$path}.1.type", 'closed')
            ->assertSet('data.weekly_schedule.1.type', 'all_day');
    }

    public function test_invalid_intervals_and_overlaps_are_translated_before_writing(): void
    {
        $row = ['date' => '2025-01-02', 'type' => 'closed', 'end_date' => '2025-01-05'];
        $season = Period::yearly('Frío', '12-01', '02-28', new WeeklySchedule)->toArray();
        $cases = [
            ['opening_exceptions', [$row, $row], 'duplicate_date'],
            ['opening_exceptions', [$row, [...$row, 'date' => '2025-01-03', 'end_date' => '2025-01-06']], 'overlapping_exceptions'],
            ['opening_exceptions', [[...$row, 'end_date' => '2025-01-01']], 'invalid_date_range'],
            ['opening_exceptions', [[...$row, 'end_date' => '2026-01-03']], 'invalid_date_range'],
            ['opening_exceptions', [[...$row, 'end_date' => '2025-02-30']], 'invalid_date'],
            ['opening_periods', [$season, [...$season, 'start' => '01-01']], 'overlapping_periods'],
            ['opening_periods', [[...$season, 'end' => '02-30']], 'invalid_date'],
        ];

        foreach ($cases as [$field, $rows, $code]) {
            $message = __('filament-opening-hours::messages.errors.'.$code);
            $this->assertStringNotContainsString('::', $message);
            $form = Livewire::test(VenueForm::class, ['calendar' => false])
                ->set('data.'.$field, $rows)->call('save')->assertHasErrors(['data.'.$field]);
            $this->assertContains($message, $form->errors()->get('data.'.$field));
        }

        $this->assertSame(0, Venue::count());
    }

    public function test_calendar_uses_the_unsaved_form_and_core_precedence(): void
    {
        $week = new WeeklySchedule([1 => DaySchedule::allDay()]);
        $form = Livewire::test(VenueForm::class)
            ->set('data.weekly_schedule', $week->toArray())
            ->set('data.opening_periods', [
                Period::yearly('Anual', '01-01', '01-10', $week)->toArray(),
                Period::between('Feria', '2025-01-02', '2025-01-08', $week)->toArray(),
            ])
            ->set('data.opening_exceptions', [
                (new ScheduleException('2025-01-03', DaySchedule::closed(), 'Obras', '2025-01-07'))->toArray(),
                (new ScheduleException('2025-01-04', DaySchedule::allDay(), 'Guardia'))->toArray(),
            ]);

        $calendar = $form->instance()->form->getComponent('opening_calendar');
        $this->assertInstanceOf(OpeningCalendarField::class, $calendar);
        $months = $calendar->calendarDays(2025);
        $this->assertCount(12, $months);
        $this->assertCount(29, $calendar->calendarDays(2024)[2]);
        $days = $months[1];
        $this->assertStringContainsString('Anual', $days['2025-01-01']['title']);
        $this->assertSame('period', $days['2025-01-02']['category']);
        $this->assertStringContainsString('Feria', $days['2025-01-02']['title']);
        $this->assertSame('holiday', $days['2025-01-07']['category']);
        $this->assertSame('special', $days['2025-01-04']['category']);
        $this->assertSame('closed', $days['2025-01-12']['category']);
        $this->assertSame('regular', $days['2025-01-13']['category']);
        $this->assertSame(1, $days['2025-01-13']['weekday']);
    }

    public function test_calendar_action_only_changes_form_state(): void
    {
        $venue = Venue::create();
        $context = ['schemaComponent' => 'form.opening_calendar'];
        $range = ['date' => '2025-01-01', 'end_date' => '2025-01-04'];
        $form = Livewire::test(VenueForm::class, ['venue' => $venue])
            ->call('mountAction', 'editDay', $range, $context)
            ->assertSet('mountedActions.0.data.end_date', $range['end_date'])
            ->set('mountedActions.0.data.reason', 'Obras')
            ->call('callMountedAction')->assertHasNoErrors();

        $key = array_key_first($form->get('data.opening_exceptions'));
        $form->assertSet("data.opening_exceptions.{$key}.reason", 'Obras')
            ->call('mountAction', 'editDay', $range, $context)
            ->assertSet('mountedActions.0.data.reason', 'Obras')
            ->set('mountedActions.0.data.type', 'all_day')
            ->call('callMountedAction')->assertHasNoErrors()
            ->assertSet("data.opening_exceptions.{$key}.type", 'all_day');
        $this->assertCount(1, $form->get('data.opening_exceptions'));
        $this->assertSame(0, $venue->openingHourExceptions()->count());

        $form->call('mountAction', 'editDay', ['date' => $range['date']], $context)
            ->call('callMountedAction')->assertHasNoErrors()
            ->call('mountAction', 'editDay', $range, $context)
            ->call('callMountedAction', ['remove' => true])->assertHasNoErrors();
        $this->assertCount(1, $form->get('data.opening_exceptions'));
        $form->call('save')->assertHasNoErrors();
        $this->assertNull($venue->openingHourExceptions()->sole()->end_date);
    }
}
