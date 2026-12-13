<?php

use App\Models\AstavidhyaPariksha;

it('reads legacy single radio values as a one-item checkbox list', function () {
    $pariksha = (new AstavidhyaPariksha)->setRawAttributes([
        'Nadi' => 'vat',
        'Mutra' => 'alpa',
        'AartavRegular' => 'moderate',
    ]);

    expect($pariksha->Nadi)->toBe(['vat'])
        ->and($pariksha->Mutra)->toBe(['alpa'])
        ->and($pariksha->AartavRegular)->toBe(['moderate']);
});

it('reads empty legacy values as an empty list', function (?string $raw) {
    $pariksha = (new AstavidhyaPariksha)->setRawAttributes(['Nadi' => $raw]);

    expect($pariksha->Nadi)->toBe([]);
})->with([
    'null' => [null],
    'empty string' => [''],
]);

it('stores multiple checkbox selections as json and reads them back', function () {
    $pariksha = new AstavidhyaPariksha;
    $pariksha->Nadi = ['vat', 'kaf'];
    $pariksha->Kshudha = ['mand'];

    expect($pariksha->getAttributes()['Nadi'])->toBe('["vat","kaf"]')
        ->and($pariksha->Nadi)->toBe(['vat', 'kaf'])
        ->and($pariksha->Kshudha)->toBe(['mand']);
});

it('stores an empty selection as null', function () {
    $pariksha = new AstavidhyaPariksha;
    $pariksha->Nadi = [];

    expect($pariksha->getAttributes()['Nadi'])->toBeNull();
});

it('keeps json output short enough for the existing string columns', function () {
    $pariksha = new AstavidhyaPariksha;
    $pariksha->Nadi = array_keys(AstavidhyaPariksha::NADI);

    expect(strlen($pariksha->getAttributes()['Nadi']))->toBeLessThan(255);
});

it('renders checkbox values as gujarati labels', function () {
    expect(AstavidhyaPariksha::labelsFor(['samyak', 'alpa'], AstavidhyaPariksha::NINDRA))->toBe('સમ્યક, અલ્પ')
        ->and(AstavidhyaPariksha::labelsFor([], AstavidhyaPariksha::NINDRA))->toBe('');
});
