<?php

namespace App\Enums;

enum PricingType: string
{
    case Fixed = 'fixed';
    case Quote = 'quote';
}
