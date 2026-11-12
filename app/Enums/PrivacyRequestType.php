<?php

namespace App\Enums;

enum PrivacyRequestType: string
{
    case Export = 'export';
    case Deletion = 'deletion';
    case ConsentWithdrawal = 'consent_withdrawal';
}
