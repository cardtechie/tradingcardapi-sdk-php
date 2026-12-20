<?php

declare(strict_types=1);

use CardTechie\TradingCardApiSdk\Exceptions\ResourceExistsException;
use CardTechie\TradingCardApiSdk\Models\Player as PlayerModel;
use CardTechie\TradingCardApiSdk\Resources\Player;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Mockery as m;

beforeEach(function () {
    $this->app['config']->set('tradingcardapi', [
        'url' => 'https://api.example.com',
        'ssl_verify' => true,
        'client_id' => 'test-client-id',
        'client_secret' => 'test-client-secret',
    ]);

    cache()->flush();
});

afterEach(function () {
    m::close();
});

it('can be instantiated with client', function () {
    $client = m::mock(Client::class);
    $player = new Player($client);

    expect($player)->toBeInstanceOf(Player::class);
});

it('can get all players as a raw collection', function () {
    $client = m::mock(Client::class);

    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    $playersResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            ['id' => '1', 'type' => 'players', 'attributes' => ['name' => 'Player One']],
            ['id' => '2', 'type' => 'players', 'attributes' => ['name' => 'Player Two']],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('GET', '/v1/players?', m::type('array'))
        ->once()
        ->andReturn($playersResponse);

    $player = new Player($client);
    $result = $player->all();

    expect($result)->toBeInstanceOf(Collection::class);
    expect($result)->toHaveCount(2);
});

it('keeps deprecated getList delegating to all', function () {
    $client = m::mock(Client::class);

    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    $playersResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            ['id' => '1', 'type' => 'players', 'attributes' => ['name' => 'Player One']],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('GET', '/v1/players?', m::type('array'))
        ->once()
        ->andReturn($playersResponse);

    $player = new Player($client);
    $result = $player->getList();

    expect($result)->toBeInstanceOf(Collection::class);
    expect($result)->toHaveCount(1);
});

it('can get list of players', function () {
    $client = m::mock(Client::class);

    // Mock the OAuth token request
    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    // Mock the players list request
    $playersResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            [
                'id' => '1',
                'type' => 'players',
                'attributes' => [
                    'name' => 'Player One',
                    'position' => 'Forward',
                ],
            ],
            [
                'id' => '2',
                'type' => 'players',
                'attributes' => [
                    'name' => 'Player Two',
                    'position' => 'Guard',
                ],
            ],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('GET', '/v1/players?', m::type('array'))
        ->once()
        ->andReturn($playersResponse);

    $player = new Player($client);
    $result = $player->getList();

    expect($result)->toBeInstanceOf(Collection::class);
    expect($result)->toHaveCount(2);
});

it('can create a player', function () {
    $client = m::mock(Client::class);

    // Mock the OAuth token request
    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    // Mock the player creation request
    $playerResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            'id' => '123',
            'type' => 'players',
            'attributes' => [
                'name' => 'New Player',
                'position' => 'Center',
            ],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('POST', '/v1/players', m::type('array'))
        ->once()
        ->andReturn($playerResponse);

    $player = new Player($client);
    $result = $player->create(['name' => 'New Player', 'position' => 'Center']);

    expect($result)->toBeInstanceOf(PlayerModel::class);
});

it('can get a player by id', function () {
    $client = m::mock(Client::class);

    // Mock the OAuth token request
    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    // Mock the player get request
    $playerResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            'id' => '123',
            'type' => 'players',
            'attributes' => [
                'first_name' => 'John',
                'last_name' => 'Doe',
            ],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('GET', '/v1/players/123', m::type('array'))
        ->once()
        ->andReturn($playerResponse);

    $player = new Player($client);
    $result = $player->get('123');

    expect($result)->toBeInstanceOf(PlayerModel::class);
    expect($result->id)->toBe('123');
});

it('can list players with pagination', function () {
    $client = m::mock(Client::class);

    // Mock the OAuth token request
    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    // Mock the players list request with pagination
    $playersResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            [
                'id' => '1',
                'type' => 'players',
                'attributes' => [
                    'first_name' => 'Player',
                    'last_name' => 'One',
                ],
            ],
            [
                'id' => '2',
                'type' => 'players',
                'attributes' => [
                    'first_name' => 'Player',
                    'last_name' => 'Two',
                ],
            ],
        ],
        'meta' => [
            'pagination' => [
                'total' => 100,
                'per_page' => 50,
                'current_page' => 1,
            ],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('GET', '/v1/players?limit=50&page=1', m::type('array'))
        ->once()
        ->andReturn($playersResponse);

    $player = new Player($client);
    $result = $player->list();

    expect($result)->toBeInstanceOf(LengthAwarePaginator::class);
    expect($result->total())->toBe(100);
    expect($result->perPage())->toBe(50);
    expect($result->currentPage())->toBe(1);
    // The paginator-only `pageName` option is stripped before the URL is built,
    // so its default has to survive on the paginator rather than in $params.
    expect($result->getPageName())->toBe('page');
});

it('keeps a caller-supplied pageName out of the request URL but still hands it to the paginator', function () {
    $client = m::mock(Client::class);

    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    $playersResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            [
                'id' => '1',
                'type' => 'players',
                'attributes' => [
                    'first_name' => 'Player',
                    'last_name' => 'One',
                ],
            ],
        ],
        'meta' => [
            'pagination' => [
                'total' => 1,
                'per_page' => 50,
                'current_page' => 1,
            ],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    // Capture the outbound URL rather than pinning it, so the assertions below
    // can state both halves of the contract explicitly.
    $requestedUrl = null;
    $client->shouldReceive('request')
        ->with('GET', m::on(function ($url) use (&$requestedUrl) {
            $requestedUrl = $url;

            return true;
        }), m::type('array'))
        ->once()
        ->andReturn($playersResponse);

    $player = new Player($client);
    $result = $player->list(['pageName' => 'sets_page']);

    // The paginator-only option never reaches the wire...
    expect($requestedUrl)->toBe('/v1/players?limit=50&page=1');
    expect($requestedUrl)->not->toContain('pageName');

    // ...but it is still honoured by the paginator, so the strip cannot
    // silently regress into dropping the option altogether.
    expect($result)->toBeInstanceOf(LengthAwarePaginator::class);
    expect($result->getPageName())->toBe('sets_page');
});

it('falls back to the default page name when a non-string pageName is supplied', function () {
    $client = m::mock(Client::class);

    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    $playersResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            [
                'id' => '1',
                'type' => 'players',
                'attributes' => [
                    'first_name' => 'Player',
                    'last_name' => 'One',
                ],
            ],
        ],
        'meta' => [
            'pagination' => [
                'total' => 1,
                'per_page' => 50,
                'current_page' => 1,
            ],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('GET', '/v1/players?limit=50&page=1', m::type('array'))
        ->once()
        ->andReturn($playersResponse);

    $player = new Player($client);
    // A non-string value cannot be a valid paginator page name; it is dropped
    // from the URL like any other pageName and the default is used instead of
    // handing the paginator a bad type.
    $result = $player->list(['pageName' => 123]);

    expect($result->getPageName())->toBe('page');
});

it('can update a player', function () {
    $client = m::mock(Client::class);

    // Mock the OAuth token request
    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    // Mock the player update request
    $playerResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            'id' => '123',
            'type' => 'players',
            'attributes' => [
                'first_name' => 'John',
                'last_name' => 'Smith',
            ],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('PATCH', '/v1/players/123', m::type('array'))
        ->once()
        ->andReturn($playerResponse);

    $player = new Player($client);
    $result = $player->update('123', ['last_name' => 'Smith']);

    expect($result)->toBeInstanceOf(PlayerModel::class);
    expect($result->id)->toBe('123');
});

it('can delete a player', function () {
    $client = m::mock(Client::class);

    // Mock the OAuth token request
    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    // Mock the player delete request
    $deleteResponse = new GuzzleResponse(204, [], '');

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('DELETE', '/v1/players/123', m::type('array'))
        ->once()
        ->andReturn($deleteResponse);

    $player = new Player($client);
    $result = $player->delete('123');

    expect($result)->toBeNull();
});

it('can list deleted players', function () {
    $client = m::mock(Client::class);

    // Mock the OAuth token request
    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    // Mock the deleted players list request
    $deletedPlayersResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            [
                'id' => '1',
                'type' => 'players',
                'attributes' => [
                    'first_name' => 'Deleted',
                    'last_name' => 'Player',
                ],
            ],
        ],
        'meta' => [
            'pagination' => [
                'total' => 1,
                'per_page' => 50,
                'current_page' => 1,
            ],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('GET', m::on(function ($url) {
            return parse_url($url, PHP_URL_PATH) === '/v1/players'
                && str_contains(rawurldecode($url), 'filter[status]=deleted');
        }), m::type('array'))
        ->once()
        ->andReturn($deletedPlayersResponse);

    $player = new Player($client);
    $result = $player->listDeleted();

    expect($result)->toBeInstanceOf(LengthAwarePaginator::class);
    expect($result->total())->toBe(1);
});

it('can get a deleted player by id', function () {
    $client = m::mock(Client::class);

    // Mock the OAuth token request
    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    // Mock the deleted player get request
    $deletedPlayerResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            'id' => '123',
            'type' => 'players',
            'attributes' => [
                'first_name' => 'Deleted',
                'last_name' => 'Player',
            ],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('GET', '/v1/players/123', m::on(function ($options) {
            return is_array($options)
                && ($options['query']['include_trashed'] ?? null) === 'true';
        }))
        ->once()
        ->andReturn($deletedPlayerResponse);

    $player = new Player($client);
    $result = $player->deleted('123');

    expect($result)->toBeInstanceOf(PlayerModel::class);
    expect($result->id)->toBe('123');
});

it('can create a player with relationships', function () {
    $client = m::mock(Client::class);

    // Mock the OAuth token request
    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    // Mock the player creation request with relationships
    $playerResponse = new GuzzleResponse(200, [], json_encode([
        'data' => [
            'id' => '123',
            'type' => 'players',
            'attributes' => [
                'first_name' => 'New',
                'last_name' => 'Player',
            ],
            'relationships' => [
                'parent' => [
                    'data' => [
                        'type' => 'players',
                        'id' => '456',
                    ],
                ],
            ],
        ],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('POST', '/v1/players', m::type('array'))
        ->once()
        ->andReturn($playerResponse);

    $player = new Player($client);
    $result = $player->create(
        ['first_name' => 'New', 'last_name' => 'Player'],
        ['parent' => ['data' => ['type' => 'players', 'id' => '456']]]
    );

    expect($result)->toBeInstanceOf(PlayerModel::class);
    expect($result->id)->toBe('123');
});

it('throws a resource exists exception with the existing id on a duplicate create', function () {
    $client = m::mock(Client::class);

    $tokenResponse = new GuzzleResponse(200, [], json_encode([
        'access_token' => 'test-token',
        'token_type' => 'Bearer',
    ]));

    $conflictResponse = new GuzzleResponse(409, ['Content-Type' => 'application/vnd.api+json'], json_encode([
        'errors' => [[
            'status' => '409',
            'code' => 'RESOURCE-EXISTS',
            'title' => 'Resource already exists',
            'detail' => 'A player with this name already exists.',
            'meta' => ['existing_id' => 'player-456', 'existing_type' => 'players'],
            'links' => ['about' => 'https://api.example.com/v1/players/player-456'],
        ]],
    ]));

    $client->shouldReceive('request')
        ->with('POST', '/oauth/token', m::type('array'))
        ->once()
        ->andReturn($tokenResponse);

    $client->shouldReceive('request')
        ->with('POST', '/v1/players', m::type('array'))
        ->once()
        ->andThrow(new ClientException(
            '409 Conflict',
            new GuzzleRequest('POST', '/v1/players'),
            $conflictResponse
        ));

    $player = new Player($client);

    try {
        $player->create(['name' => 'Duplicate Player']);
        $this->fail('Expected a ResourceExistsException');
    } catch (ResourceExistsException $e) {
        expect($e->getExistingId())->toBe('player-456');
        expect($e->getExistingType())->toBe('players');
        expect($e->getAboutLink())->toBe('https://api.example.com/v1/players/player-456');
    }
});
