<?php

namespace App\Enums;

enum BirthTimeCertainty: string
{
    case Known = 'known';
    case Approximate = 'approximate';
    case Unknown = 'unknown';
}
