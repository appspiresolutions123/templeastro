<?php

use App\Models\Booking;
use App\Models\City;
use App\Models\FamilyDate;
use App\Models\Festival;
use App\Models\FestivalOccurrence;
use App\Models\PanchangamDay;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

test('the dashboard shows today’s Panchangam for the devotee’s city, this week’s festival, the next booking and family dates', function () {
    $city = City::factory()->create(['is_panchangam_supported' => true]);
    $today = now('Asia/Kolkata');
    PanchangamDay::factory()->for($city)->on($today->toDateString())->create();
    $user = User::factory()->create(['city_id' => $city->id]);
    $festival = Festival::factory()->create(['name' => 'Karthika Somavaram']);
    FestivalOccurrence::factory()->for($festival)->on($today->copy()->addDays(3)->toDateString())->create();
    $booking = Booking::factory()->create(['user_id' => $user->id]);
    FamilyDate::factory()->create(['user_id' => $user->id, 'label' => 'Amma’s birthday', 'month' => $today->month, 'day' => $today->day]);

    $this->actingAs($user)->get('/en/account')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('account/Dashboard')
            ->missing('todayPanel')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('todayPanel.panchangam.city.slug', $city->slug)
                ->where('todayPanel.panchangam.available', true)
                ->where('todayPanel.panchangam.tithi', 'Tritiya')
                ->where('todayPanel.panchangam.href', "/en/panchangam/{$city->slug}/{$today->toDateString()}")
                ->where('todayPanel.festivals.0.name', 'Karthika Somavaram')
                ->where('todayPanel.next_booking.id', $booking->id)
                ->where('todayPanel.family.0.label', 'Amma’s birthday')));
});

test('a city without Panchangam falls back to a supported city', function () {
    $supported = City::factory()->create(['is_panchangam_supported' => true, 'sort' => 1]);
    $user = User::factory()->create(['city_id' => City::factory()->create(['is_panchangam_supported' => false])->id]);

    $this->actingAs($user)->get('/en/account')
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('todayPanel.panchangam.city.slug', $supported->slug)
            ->where('todayPanel.panchangam.available', false)
            ->where('todayPanel.next_booking', null)));
});
