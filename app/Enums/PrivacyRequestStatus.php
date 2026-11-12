<?php

namespace App\Enums;

enum PrivacyRequestStatus: string
{
    case Requested = 'requested';
    case Verifying = 'verifying';
    case Processing = 'processing';
    case Completed = 'completed';
    case Rejected = 'rejected';
}
