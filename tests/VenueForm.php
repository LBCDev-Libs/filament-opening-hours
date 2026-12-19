<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Tests;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use LBCDev\FilamentOpeningHours\Infolists\Components\OpeningHoursSummaryEntry;
use LBCDev\FilamentOpeningHours\Schemas\OpeningHoursSection;
use Livewire\Component;

class VenueForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public ?Venue $venue = null;

    public ?bool $collapsed = null;

    public bool $calendar = true;

    public bool $periods = true;

    public array $data = [];

    public array $attributesToSave = [];

    public function mount(?Venue $venue = null, ?bool $collapsed = null, bool $calendar = true, bool $periods = true): void
    {
        $this->calendar = $calendar;
        $this->periods = $periods;
        $this->collapsed = $collapsed;
        $this->venue = $venue?->exists ? $venue : null;
        $this->form->fill($venue?->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->model($this->venue ?? Venue::class)
            ->statePath('data')
            ->components([OpeningHoursSection::make(collapsed: $this->collapsed, calendar: $this->calendar, periods: $this->periods)]);
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->model($this->venue)->components([
            OpeningHoursSummaryEntry::make('summary'),
        ]);
    }

    public function save(): void
    {
        $this->attributesToSave = $this->form->getState();

        if (! $this->venue) {
            $this->venue = Venue::create($this->attributesToSave);
            $this->form->model($this->venue)->saveRelationships();
        }
    }

    public function render(): string
    {
        return '<div>{{ $this->form }} @if ($venue) {{ $this->infolist }} @endif</div>';
    }
}
