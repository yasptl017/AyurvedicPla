<?php

use App\Models\RogaPariksa;

it('reads legacy single radio values as a one-item checkbox list', function () {
    $roga = (new RogaPariksa)->setRawAttributes([
        'Agni' => 'Sama',
        'Prognosis' => 'yaapya',
        'Vyadhi_avastha2' => 'Gambhira',
    ]);

    expect($roga->Agni)->toBe(['Sama'])
        ->and($roga->Prognosis)->toBe(['yaapya'])
        ->and($roga->Vyadhi_avastha2)->toBe(['Gambhira']);
});

it('leaves the yes/no checkbox fields as booleans', function () {
    $roga = (new RogaPariksa)->setRawAttributes(['Vat' => 1, 'Pit' => 0]);

    expect($roga->Vat)->toBeTrue()
        ->and($roga->Pit)->toBeFalse();
});

it('stores multiple selections as json and reads them back', function () {
    $roga = new RogaPariksa;
    $roga->Agni = ['Sama', 'Manda'];
    $roga->Prognosis = [];

    expect($roga->getAttributes()['Agni'])->toBe('["Sama","Manda"]')
        ->and($roga->Agni)->toBe(['Sama', 'Manda'])
        ->and($roga->getAttributes()['Prognosis'])->toBeNull();
});

it('prints labels case-insensitively and keeps unknown legacy values', function () {
    expect(RogaPariksa::labelsFor(['sama', 'Manda'], RogaPariksa::AGNI))->toBe('Sama, Manda')
        ->and(RogaPariksa::labelsFor(['saama'], RogaPariksa::VYADHI_STATE))->toBe('SAAMA')
        ->and(RogaPariksa::labelsFor(['Something old'], RogaPariksa::AGNI))->toBe('Something old');
});
