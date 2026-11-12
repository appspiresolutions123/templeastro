<?php

namespace App\Enums;

enum HoldStatus: string
{
    case Active = 'active';
    case Committed = 'committed';
    case Released = 'released';
}
