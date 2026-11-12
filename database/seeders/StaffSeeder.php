<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class StaffSeeder extends Seeder
{
    /**
     * One demo account per role. Password for all: "password" (local only).
     */
    public function run(): void
    {
        $staff = [
            ['Aditi Rao', 'superadmin@templeastro.test', [Role::SuperAdmin]],
            ['Karthik Menon', 'admin@templeastro.test', [Role::Admin]],
            ['Lakshmi Prasanna', 'operator@templeastro.test', [Role::BookingOperator]],
            ['Ravi Teja', 'operator2@templeastro.test', [Role::BookingOperator]],
            ['Sneha Reddy', 'support@templeastro.test', [Role::SupportAgent]],
            ['Harsha Vardhan', 'editor@templeastro.test', [Role::ContentEditor]],
            ['Dr. Padmavathi Iyer', 'reviewer@templeastro.test', [Role::ContentReviewer]],
            ['Suresh Kumar', 'finance@templeastro.test', [Role::FinanceApprover]],
        ];

        $approver = null;

        foreach ($staff as [$name, $email, $roles]) {
            $user = User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => Hash::make('password'),
                'preferred_locale' => 'en',
            ]);
            $user->forceFill(['is_staff' => true, 'status' => 'active', 'email_verified_at' => now()])->save();

            foreach ($roles as $role) {
                $user->roleGrants()->firstOrCreate(['role' => $role], [
                    'status' => 'active',
                    'granted_by' => $approver?->id,
                    'approved_by' => $approver?->id,
                    'approved_at' => now(),
                    'reason' => 'Initial launch team',
                ]);
            }

            $approver ??= $user;
        }
    }
}
