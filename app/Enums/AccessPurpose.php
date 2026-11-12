<?php

namespace App\Enums;

/**
 * Why a staff member is opening personal data (REQ 05: staff access is logged with purpose).
 */
enum AccessPurpose: string
{
    case SupportCase = 'support_case';
    case PrivacyRequest = 'privacy_request';
    case PaymentIssue = 'payment_issue';
    case FraudReview = 'fraud_review';

    /**
     * Human readable label, also written to the audit log.
     */
    public function label(): string
    {
        return match ($this) {
            self::SupportCase => 'Support case',
            self::PrivacyRequest => 'Privacy request',
            self::PaymentIssue => 'Payment issue',
            self::FraudReview => 'Fraud or safety review',
        };
    }

    /**
     * Options for staff selects.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $purpose) => ['value' => $purpose->value, 'label' => $purpose->label()], self::cases());
    }
}
