<?php

use App\Enums\CodeRedoublement;
use App\Support\ValeursCanevas;

it('reads the dates written in the canevas', function (string $valeur, ?string $attendue): void {
    expect(ValeursCanevas::date($valeur))->toBe($attendue);
})->with([
    'jour/mois/année' => ['30/05/2008', '2008-05-30'],
    'mois abrégé, année sur 2 chiffres' => ['25 fev-09', '2009-02-25'],
    'mois abrégé avec point' => ['6-avr.-15', '2015-04-06'],
    'mois en toutes lettres' => ['17 juin 2016', '2016-06-17'],
    'mois accentué' => ['3 févr. 2011', '2011-02-03'],
    'ISO' => ['2016-06-17', '2016-06-17'],
    'numéro de série Excel' => ['42538', '2016-06-17'],
    'année sur 2 chiffres' => ['25/02/09', '2009-02-25'],
    'année passée du siècle dernier' => ['12/03/98', '1998-03-12'],
    'texte' => ['n/a', null],
    'erreur Excel' => ['#N/A', null],
    'jour impossible' => ['32/01/2010', null],
]);

it('reads the scholarship rate as a percentage', function (string $valeur, ?int $attendu): void {
    expect(ValeursCanevas::taux($valeur))->toBe($attendu);
})->with([
    ['0', 0], ['0.25', 25], ['0,25', 25], ['1', 100], ['25 %', 25], ['25', 25], ['abc', null], ['150', null],
]);

it('reads the repeat code', function (string $valeur, ?CodeRedoublement $attendu): void {
    expect(ValeursCanevas::codeRedoublement($valeur))->toBe($attendu);
})->with([
    ['N', CodeRedoublement::Nouveau], ['N (Nouveau)', CodeRedoublement::Nouveau], ['R (Redoublant)', CodeRedoublement::Redoublant],
    ['r', CodeRedoublement::Redoublant], ['T+', CodeRedoublement::Triplant], ['T+ (Triplant ou plus)', CodeRedoublement::Triplant], ['x', null],
]);
