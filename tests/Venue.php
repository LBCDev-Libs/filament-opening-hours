<?php

declare(strict_types=1);

namespace LBCDev\FilamentOpeningHours\Tests;

use Illuminate\Database\Eloquent\Model;
use LBCDev\OpeningHours\Concerns\HasOpeningHours;

class Venue extends Model
{
    use HasOpeningHours;
}
