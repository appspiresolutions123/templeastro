<?php

namespace App\Enums;

enum QuoteStatus: string
{
    case Issued = 'issued';
    case Accepted = 'accepted';
    case Superseded = 'superseded';
    case Expired = 'expired';
    case Declined = 'declined';
}
