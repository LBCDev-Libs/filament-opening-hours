<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Infolists\Components;

use Filament\Infolists\Components\TextEntry;
use Illuminate\Database\Eloquent\Model;

class OpeningHoursSummaryEntry extends TextEntry
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-opening-hours::messages.heading'))
            ->state(static fn (Model $record): string => $record->openingHoursSummary().' · '.__(
                'filament-opening-hours::messages.'.($record->isOpenNow() ? 'open' : 'closed')
            ));
    }
}
