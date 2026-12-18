<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Tables\Columns;

use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

class OpenNowColumn extends TextColumn
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-opening-hours::messages.status'))
            ->badge()
            ->state(self::statusFor(...))
            ->formatStateUsing(static fn (string $state): string => __("filament-opening-hours::messages.{$state}"))
            ->color(static fn (string $state): string => match ($state) {
                'open' => 'success',
                'closed' => 'danger',
                default => 'gray',
            });
    }

    public static function statusFor(Model $record): string
    {
        if (! $record->hasOpeningHours()) {
            return 'empty';
        }

        return $record->isOpenNow() ? 'open' : 'closed';
    }
}
