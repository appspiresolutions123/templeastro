<?php

use Illuminate\Support\Facades\Validator;

test('validation messages read in Telugu for Telugu visitors', function () {
    app()->setLocale('te');

    $errors = Validator::make(
        ['email' => 'not-an-email', 'language' => 'zz', 'name' => ''],
        ['email' => 'email', 'language' => 'in:en,te', 'name' => 'required'],
    )->errors();

    expect($errors->first('email'))->toBe('సరైన ఈమెయిల్ చిరునామా ఇవ్వండి.')
        ->and($errors->first('language'))->toBe('ఎంచుకున్న భాష చెల్లదు.')
        ->and($errors->first('name'))->toBe('పేరు తప్పనిసరి.');
});
