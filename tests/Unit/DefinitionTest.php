<?php

use App\Modules\Settings\Definition;

test('values are kept exactly and shown in plain form', function (string $type, mixed $typed, mixed $kept, string $shown) {
    $d = new Definition('k', 'g', 'l', 'h', $type, 0);
    expect($d->store($typed))->toBe($kept)->and($d->show($kept))->toBe($shown);
})->with([
    ['money', '25000', 2500000, 'R25,000'],
    ['money', '19.99', 1999, 'R19.99'],
    ['money', '0.29', 29, 'R0.29'],
    ['percent', '12.5', 12.5, '12.5%'],
    ['percent', '10', 10.0, '10%'],
    ['days', '1', 1, '1 day'],
    ['months', '12', 12, '12 months'],
    ['text', '  Hello ', 'Hello', 'Hello'],
]);
