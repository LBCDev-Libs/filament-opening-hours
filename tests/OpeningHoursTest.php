<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LBCDev\FilamentOpeningHours\Tables\Columns\OpenNowColumn;
use LBCDev\ScheduleCore\ValueObjects\DaySchedule;
use LBCDev\ScheduleCore\ValueObjects\ScheduleException;
use LBCDev\ScheduleCore\ValueObjects\WeeklySchedule;
use Livewire\Livewire;

class OpeningHoursTest extends TestCase
{
    public function test_section_defaults_to_collapsed_only_with_hours_and_allows_overrides(): void
    {
        $create = Livewire::test(VenueForm::class);
        $this->assertFalse($create->instance()->form->getComponents()[0]->isCollapsed());

        $venue = Venue::create();
        $section = Livewire::test(VenueForm::class, ['venue' => $venue])->instance()->form->getComponents()[0];
        $this->assertFalse($section->isCollapsed());
        $this->assertNull($section->getDescription());

        $venue->setWeeklySchedule(new WeeklySchedule([1 => DaySchedule::allDay()]));
        $section = Livewire::test(VenueForm::class, ['venue' => $venue])->instance()->form->getComponents()[0];
        $this->assertTrue($section->isCollapsed());
        $this->assertSame($venue->openingHoursSummary(), $section->getDescription());

        $open = Livewire::test(VenueForm::class, ['venue' => $venue, 'collapsed' => false]);
        $this->assertFalse($open->instance()->form->getComponents()[0]->isCollapsed());
        $closed = Livewire::test(VenueForm::class, ['collapsed' => true]);
        $this->assertTrue($closed->instance()->form->getComponents()[0]->isCollapsed());
    }

    public function test_create_saves_relationships_after_inserting_the_owner(): void
    {
        Livewire::test(VenueForm::class)
            ->assertSee('Horario de atención')
            ->assertSet('data.weekly_schedule', (new WeeklySchedule)->toArray())
            ->set('data.weekly_schedule.1.type', 'all_day')
            ->set('data.weekly_schedule.2.type', 'custom')
            ->set('data.weekly_schedule.2.ranges', [['09:00', '13:00'], ['17:00', '00:00']])
            ->set('data.opening_exceptions', [['date' => '2025-01-08', 'type' => 'closed']])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('attributesToSave', []);

        $venue = Venue::sole();
        $this->assertSame(3, $venue->openingHours()->count());
        $this->assertEquals(DaySchedule::allDay(), $venue->weeklySchedule()->day(1));
        $this->assertEquals(DaySchedule::custom(['09:00-13:00', '17:00-24:00']), $venue->weeklySchedule()->day(2));
        $this->assertTrue($venue->weeklySchedule()->day(3)->isClosed());
        $this->assertSame('2025-01-08', $venue->openingHourExceptions()->sole()->date);
    }

    public function test_hydration_copy_action_and_replacement(): void
    {
        $venue = Venue::create();
        $venue->setWeeklySchedule(new WeeklySchedule([
            1 => DaySchedule::custom(['10:00-24:00']),
            6 => DaySchedule::allDay(),
        ]));

        Livewire::test(VenueForm::class, ['venue' => $venue])
            ->assertSet('data.weekly_schedule.1.ranges', [['10:00', '00:00']])
            ->assertSet('data.weekly_schedule.6.type', 'all_day')
            ->assertSee('Lun')
            ->assertSee('24 h')
            ->assertSee('Copiar a laborables')
            ->call('mountAction', 'copy_1_weekdays', [], ['schemaComponent' => 'form.weekly_schedule.1'])
            ->assertSet('data.weekly_schedule.5.ranges', [['10:00', '00:00']])
            ->assertSet('data.weekly_schedule.6.type', 'all_day')
            ->set('data.weekly_schedule.6.type', 'closed')
            ->call('save')
            ->assertHasNoErrors();

        $week = $venue->fresh()->weeklySchedule();
        foreach (range(1, 5) as $iso) {
            $this->assertEquals(DaySchedule::custom(['10:00-24:00']), $week->day($iso));
        }
        $this->assertTrue($week->day(6)->isClosed());
        $this->assertTrue($week->day(7)->isClosed());
    }

    public function test_native_repeater_keys_are_normalized_and_switching_type_clears_ranges(): void
    {
        $form = Livewire::test(VenueForm::class)
            ->set('data.weekly_schedule.1.type', 'custom')
            ->call('mountAction', 'add', [], ['schemaComponent' => 'form.weekly_schedule.1.ranges']);

        $key = array_key_first($form->get('data.weekly_schedule.1.ranges'));
        $this->assertTrue(Str::isUuid($key));
        $form->set("data.weekly_schedule.1.ranges.{$key}.0", '08:00')
            ->set("data.weekly_schedule.1.ranges.{$key}.1", '12:00')
            ->call('mountAction', 'copy_1_weekdays', [], ['schemaComponent' => 'form.weekly_schedule.1'])
            ->set('data.weekly_schedule.1.type', 'closed')
            ->assertSet('data.weekly_schedule.1.ranges', [])
            ->call('save')
            ->assertHasNoErrors();

        $week = Venue::sole()->weeklySchedule();
        $this->assertTrue($week->day(1)->isClosed());
        $this->assertEquals(DaySchedule::custom(['08:00-12:00']), $week->day(2));
    }

    public function test_deleting_a_range_keeps_the_other_item_key(): void
    {
        $context = ['schemaComponent' => 'form.weekly_schedule.1.ranges'];
        $form = Livewire::test(VenueForm::class)
            ->set('data.weekly_schedule.1.type', 'custom')
            ->call('mountAction', 'add', [], $context)
            ->call('mountAction', 'add', [], $context);

        [$first, $second] = array_keys($form->get('data.weekly_schedule.1.ranges'));
        $form->call('mountAction', 'delete', ['item' => $first], $context);

        $this->assertSame([$second], array_keys($form->get('data.weekly_schedule.1.ranges')));
    }

    public function test_overlap_is_translated_and_prevents_writes(): void
    {
        $venue = Venue::create();
        $venue->setWeeklySchedule(new WeeklySchedule([1 => DaySchedule::allDay()]));

        Livewire::test(VenueForm::class, ['venue' => $venue])
            ->set('data.weekly_schedule.1.type', 'custom')
            ->set('data.weekly_schedule.1.ranges', [['08:00', '12:00'], ['11:00', '13:00']])
            ->call('save')
            ->assertHasErrors(['data.weekly_schedule'])
            ->assertSee('Las franjas horarias se solapan.');

        $this->assertEquals(DaySchedule::allDay(), $venue->fresh()->weeklySchedule()->day(1));
    }

    public function test_exception_updates_and_deletions_are_scoped_to_the_owner(): void
    {
        $venue = Venue::create();
        $other = Venue::create();
        $holiday = new ScheduleException('2025-01-06', DaySchedule::closed(), 'Festivo');
        $venue->addOpeningException($holiday);
        $other->addOpeningException($holiday);
        $venue->addOpeningException(new ScheduleException('2025-01-07', DaySchedule::allDay()));

        $form = Livewire::test(VenueForm::class, ['venue' => $venue]);
        $rows = array_values($form->get('data.opening_exceptions'));
        $this->assertSame('Festivo', $rows[0]['reason']);
        $this->assertSame('all_day', $rows[1]['type']);

        $form->set('data.opening_exceptions', [[
            'date' => '2025-01-06',
            'type' => 'custom',
            'ranges' => [['10:00', '12:00']],
            'reason' => 'Guardia',
        ]])->call('save')->assertHasNoErrors();

        $row = $venue->openingHourExceptions()->sole();
        $this->assertSame('Guardia', $row->reason);
        $this->assertSame([['10:00', '12:00']], $row->ranges);

        $form->set('data.opening_exceptions', [])->call('save')->assertHasNoErrors();
        $this->assertSame(0, $venue->openingHourExceptions()->count());
        $this->assertSame('Festivo', $other->openingHourExceptions()->sole()->reason);
    }

    public function test_duplicate_dates_prevent_creation(): void
    {
        $row = ['date' => '2025-01-06', 'type' => 'closed'];
        Livewire::test(VenueForm::class)
            ->set('data.opening_exceptions', [$row, $row])
            ->call('save')
            ->assertHasErrors(['data.opening_exceptions']);

        $this->assertSame(0, Venue::count());
    }

    public function test_summary_and_badge_follow_the_clock(): void
    {
        $venue = Venue::create();
        $this->assertSame('empty', OpenNowColumn::statusFor($venue));
        $venue->setWeeklySchedule(new WeeklySchedule([1 => DaySchedule::custom(['09:00-13:00'])]));
        $this->assertSame('open', OpenNowColumn::statusFor($venue));
        Livewire::test(VenueForm::class, ['venue' => $venue])
            ->assertSee($venue->openingHoursSummary().' · Abierto ahora');

        Carbon::setTestNow(Carbon::parse('2025-01-06 13:00:00 UTC'));
        app()->setLocale('en');
        $this->assertSame('closed', OpenNowColumn::statusFor($venue));
        Livewire::test(VenueForm::class, ['venue' => $venue])
            ->assertSee($venue->openingHoursSummary().' · Closed');
    }
}
