<?php

declare(strict_types=1);

use CardTechie\TradingCardApiSdk\Exceptions\ConflictException;
use CardTechie\TradingCardApiSdk\Exceptions\ResourceExistsException;

it('creates resource exists exception with default values', function () {
    $exception = new ResourceExistsException;

    expect($exception->getMessage())->toBe('Resource already exists');
    expect($exception->getCode())->toBe(409);
    expect($exception->getHttpStatusCode())->toBe(409);
    expect($exception->getApiErrorCode())->toBe(ResourceExistsException::API_CODE);
    expect($exception->getExistingId())->toBeNull();
    expect($exception->getExistingType())->toBeNull();
    expect($exception->getAboutLink())->toBeNull();
});

it('is a conflict exception', function () {
    expect(new ResourceExistsException)->toBeInstanceOf(ConflictException::class);
});

it('exposes the existing resource id, type and about link', function () {
    $exception = new ResourceExistsException(
        'A team with this name already exists',
        409,
        null,
        'RESOURCE-EXISTS',
        [['code' => 'RESOURCE-EXISTS']],
        ['http_status_code' => 409],
        'abc-123',
        'teams',
        'https://api.example.com/v1/teams/abc-123'
    );

    expect($exception->getMessage())->toBe('A team with this name already exists');
    expect($exception->getExistingId())->toBe('abc-123');
    expect($exception->getExistingType())->toBe('teams');
    expect($exception->getAboutLink())->toBe('https://api.example.com/v1/teams/abc-123');
    expect($exception->getApiErrors())->toBe([['code' => 'RESOURCE-EXISTS']]);
});

it('includes the existing resource in toArray', function () {
    $exception = new ResourceExistsException(
        existingId: '42',
        existingType: 'players',
        aboutLink: 'https://api.example.com/v1/players/42'
    );

    $array = $exception->toArray();

    expect($array['existing_id'])->toBe('42');
    expect($array['existing_type'])->toBe('players');
    expect($array['about_link'])->toBe('https://api.example.com/v1/players/42');
    expect($array['http_status_code'])->toBe(409);
});
