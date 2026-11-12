<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\User;
use Illuminate\Database\Seeder;

class DevoteeSeeder extends Seeder
{
    /**
     * Demo devotee accounts (sign in with the email OTP flow).
     */
    public function run(): void
    {
        $hyderabad = City::where('slug', 'hyderabad')->first();

        foreach ([
            ['Ananya Sharma', 'devotee@templeastro.test', '+91 98480 12345', 'en'],
            ['Srinivas Murthy', 'srinivas@templeastro.test', '+91 99490 54321', 'te'],
            ['Meera Krishnan', 'meera@templeastro.test', '+91 90000 11122', 'en'],
        ] as [$name, $email, $phone, $locale]) {
            $user = User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'phone' => $phone,
                'preferred_locale' => $locale,
                'city_id' => $hyderabad?->id,
            ]);
            $user->forceFill(['email_verified_at' => now(), 'terms_accepted_at' => now()])->save();
        }
    }
}
