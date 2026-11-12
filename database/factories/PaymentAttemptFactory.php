<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\PaymentAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PaymentAttempt>
 */
class PaymentAttemptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'gateway' => 'sandbox',
            'gateway_order_id' => 'order_'.Str::lower(Str::random(14)),
            'idempotency_key' => (string) Str::ulid(),
            'amount_minor' => 350000,
            'currency' => 'INR',
            'status' => PaymentStatus::Pending,
            'expires_at' => now()->addMinutes(10),
        ];
    }

    /**
     * Captured attempt.
     */
    public function captured(): static
    {
        return $this->state(fn () => ['status' => PaymentStatus::Captured, 'captured_at' => now(), 'gateway_payment_id' => 'pay_'.Str::lower(Str::random(10))]);
    }
}
