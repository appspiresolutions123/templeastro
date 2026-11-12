<?php

namespace Database\Seeders;

use App\Models\City;
use Illuminate\Database\Seeder;

class CitySeeder extends Seeder
{
    /**
     * Launch cities. Paid services only in staffed service zones (REQ 02). Every city has
     * coordinates, so the calculated demo Panchangam covers all of them.
     */
    public function run(): void
    {
        $cities = [
            ['Hyderabad', 'Telangana', 17.385044, 78.486671, ['500', '501', '502'], true, true, 'హైదరాబాద్', ['Secunderabad', 'Bhagyanagar']],
            ['Vijayawada', 'Andhra Pradesh', 16.506174, 80.648015, ['520', '521'], true, true, 'విజయవాడ', ['Bezawada']],
            ['Visakhapatnam', 'Andhra Pradesh', 17.686816, 83.218482, ['530', '531'], true, true, 'విశాఖపట్నం', ['Vizag', 'Vaizag']],
            ['Tirupati', 'Andhra Pradesh', 13.628756, 79.419179, ['517'], false, true, 'తిరుపతి', ['Tirumala']],
            ['Warangal', 'Telangana', 17.968901, 79.594054, ['506'], false, true, 'వరంగల్', ['Orugallu', 'Hanamkonda']],
            ['Bengaluru', 'Karnataka', 12.971599, 77.594566, ['560'], false, true, 'బెంగళూరు', ['Bangalore']],
            ['Srisailam', 'Andhra Pradesh', 16.072900, 78.868400, [], false, true, 'శ్రీశైలం', []],
            ['Bhadrachalam', 'Telangana', 17.668800, 80.893600, [], false, true, 'భద్రాచలం', []],
            ['Chennai', 'Tamil Nadu', 13.082680, 80.270718, [], false, true, 'చెన్నై', ['Madras']],
            ['Tiruvannamalai', 'Tamil Nadu', 12.225300, 79.074700, [], false, true, 'తిరువణ్ణామలై', ['Arunachalam']],
            ['Nandyal', 'Andhra Pradesh', 15.477994, 78.483605, [], false, true, 'నంద్యాల', []],
            ['Varanasi', 'Uttar Pradesh', 25.317645, 82.973914, [], false, true, 'వారణాసి', ['Kashi', 'Benares']],
            ['Prayagraj', 'Uttar Pradesh', 25.435801, 81.846311, [], false, true, 'ప్రయాగ్‌రాజ్', ['Allahabad']],
        ];

        $teluguStates = [
            'Telangana' => 'తెలంగాణ',
            'Andhra Pradesh' => 'ఆంధ్రప్రదేశ్',
            'Karnataka' => 'కర్ణాటక',
            'Tamil Nadu' => 'తమిళనాడు',
            'Uttar Pradesh' => 'ఉత్తరప్రదేశ్',
        ];

        foreach ($cities as $i => [$name, $state, $lat, $lng, $prefixes, $zone, $panchangam, $te, $aliases]) {
            City::updateOrCreate(['slug' => str($name)->slug()->toString()], [
                'name' => $name,
                'state' => $state,
                'state_slug' => str($state)->slug()->toString(),
                'aliases' => $aliases,
                'latitude' => $lat,
                'longitude' => $lng,
                'timezone' => 'Asia/Kolkata',
                'postcode_prefixes' => $prefixes,
                'is_service_zone' => $zone,
                'is_panchangam_supported' => $panchangam,
                'supported_locales' => ['en', 'te'],
                'translations' => ['te' => ['name' => $te, 'state' => $teluguStates[$state], 'approved' => true]],
                'sort' => $i,
            ]);
        }
    }
}
