@php
    $today = $field->todayDate();
    $current = (int) substr($today, 0, 4);
    $year = max(1, min(9999, (int) ($getState() ?: $current)));
    $editable = $field->canEditDays();
    $colors = ['regular' => '#bbf7d0', 'closed' => '#e5e7eb', 'holiday' => '#fca5a5', 'special' => '#fcd34d', 'period' => '#93c5fd'];
    try {
        $months = $field->calendarDays($year);
    } catch (\LBCDev\ScheduleCore\Exceptions\InvalidScheduleException $error) {
        $months = [];
        $message = __('filament-opening-hours::messages.errors.'.$error->getErrorCode());
    }
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            start: null, finish: null,
            edit(first, last) {
                this.start = this.finish = null
                const [date, end] = [first, last].sort()
                $wire.mountAction('editDay', {date, end_date: date === end ? null : end}, {schemaComponent: @js($field->getKey())})
            }
        }"
        x-on:mouseup.window="start = finish = null"
        x-on:blur.window="start = finish = null"
        style="display:grid; gap:1rem"
    >
        <div style="display:flex; align-items:center; gap:1rem">
            <button type="button" aria-label="{{ __('filament-opening-hours::messages.previous') }}"
                wire:click="$set('{{ $getStatePath() }}', {{ $year - 1 }})" @disabled($year === 1)>◀</button>
            <strong aria-live="polite">{{ $year }}</strong>
            <button type="button" aria-label="{{ __('filament-opening-hours::messages.next') }}"
                wire:click="$set('{{ $getStatePath() }}', {{ $year + 1 }})" @disabled($year === 9999)>▶</button>
            <button type="button" wire:click="$set('{{ $getStatePath() }}', {{ $current }})">{{ __('filament-opening-hours::messages.today') }}</button>
        </div>

        @if (empty($months))
            <p role="status">{{ __('filament-opening-hours::messages.incomplete') }} {{ $message }}</p>
        @else
            <div style="display:flex; flex-wrap:wrap; gap:.75rem; font-size:.875rem">
                @foreach ($colors as $category => $color)
                    <span><span aria-hidden="true" style="color:{{ $color }}">■</span> {{ __('filament-opening-hours::messages.legend.'.$category) }}</span>
                @endforeach
            </div>
            @if ($editable)
                <p>{{ __('filament-opening-hours::messages.select_days') }}</p>
            @endif
            <div
                wire:key="{{ $getStatePath() }}.{{ $year }}"
                @if ($editable)
                    x-on:mousedown="if ($event.button === 0 && $event.target.dataset.date) start = finish = $event.target.dataset.date"
                    x-on:mouseover="if (start && $event.target.dataset.date) finish = $event.target.dataset.date"
                    x-on:mouseup="if (start && $event.target.dataset.date && start !== $event.target.dataset.date) edit(start, $event.target.dataset.date)"
                    x-on:click="if ($event.target.dataset.date) edit($event.target.dataset.date, $event.target.dataset.date)"
                @endif
                style="display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,15rem),1fr)); gap:1.25rem; user-select:none">
                @foreach ($months as $month => $days)
                    <section>
                        <strong>{{ __('filament-opening-hours::messages.months.'.$month) }}</strong>
                        <div style="display:grid; grid-template-columns:repeat(7,minmax(0,1fr)); gap:3px; text-align:center; font-size:.8rem">
                            @foreach (__('filament-opening-hours::messages.short_days') as $day)
                                <span>{{ $day }}</span>
                            @endforeach
                            @foreach ($days as $date => $day)
                                <button
                                    type="button"
                                    title="{{ $day['title'] }}"
                                    aria-label="{{ $date }} · {{ $day['title'] }}"
                                    aria-current="{{ $date === $today ? 'date' : 'false' }}"
                                    style="grid-column:{{ $day['weekday'] }}; background:{{ $colors[$day['category']] }}; color:#111827; min-height:1.8rem; border-radius:.3rem; {{ $date === $today ? 'box-shadow:inset 0 0 0 2px #111827;font-weight:bold' : '' }}"
                                    @if ($editable)
                                        data-date="{{ $date }}"
                                        x-bind:style="start && '{{ $date }}' >= [start,finish].sort()[0] && '{{ $date }}' <= [start,finish].sort()[1] ? {outline:'2px solid #6366f1'} : {}"
                                    @else
                                        disabled
                                    @endif
                                >{{ (int) substr($date, -2) }}</button>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        @endif
    </div>
</x-dynamic-component>
