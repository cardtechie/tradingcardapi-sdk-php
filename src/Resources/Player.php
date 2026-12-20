<?php

declare(strict_types=1);

namespace CardTechie\TradingCardApiSdk\Resources;

use CardTechie\TradingCardApiSdk\Exceptions\ResourceExistsException;
use CardTechie\TradingCardApiSdk\Models\Player as PlayerModel;
use CardTechie\TradingCardApiSdk\Resources\Traits\ApiRequest;
use CardTechie\TradingCardApiSdk\Response;
use GuzzleHttp\Client;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Psr\SimpleCache\InvalidArgumentException;

/**
 * Class Player
 */
class Player
{
    use ApiRequest;

    /**
     * Player constructor.
     */
    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Retrieve a raw collection of players
     *
     * @param  array<string, mixed>  $params  Query parameters
     * @return Collection<int, mixed> The players collection
     *
     * @throws InvalidArgumentException
     */
    public function all(array $params = []): Collection
    {
        $query = http_build_query($params);
        $url = sprintf('/v1/players?%s', $query);
        $response = $this->makeRequest($url);

        return Response::parse(json_encode($response) ?: '{}');
    }

    /**
     * Retrieve a list of players
     *
     * @deprecated use all()
     *
     * @param  array<string, mixed>  $params  Query parameters
     * @return Collection<int, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function getList(array $params = []): Collection
    {
        return $this->all($params);
    }

    /**
     * Create a player
     *
     * @param  array<string, mixed>  $attributes  Player attributes
     * @param  array<string, mixed>  $relationships  Player relationships
     * @return PlayerModel The created player
     *
     * @throws InvalidArgumentException
     * @throws ResourceExistsException When the player already exists; getExistingId() returns the existing record's id
     */
    public function create(array $attributes = [], array $relationships = []): PlayerModel
    {
        $request = [
            'json' => [
                'data' => [
                    'type' => 'players',
                ],
            ],
        ];

        if (count($attributes)) {
            $request['json']['data']['attributes'] = $attributes;
        }

        if (count($relationships)) {
            $request['json']['data']['relationships'] = $relationships;
        }

        $response = $this->makeRequest('/v1/players', 'POST', $request);
        $formattedResponse = new Response(json_encode($response) ?: '{}');

        return $formattedResponse->mainObject;
    }

    /**
     * Retrieve a player by ID
     *
     * @param  string  $id  Player ID
     * @param  array<string, mixed>  $params  Additional parameters (e.g., include relationships)
     * @return PlayerModel The player
     *
     * @throws InvalidArgumentException
     */
    public function get(string $id, array $params = []): PlayerModel
    {
        $url = sprintf('/v1/players/%s', $id);
        $response = $this->makeRequest($url, 'GET', ['query' => $params]);
        $formattedResponse = new Response(json_encode($response) ?: '{}');

        return $formattedResponse->mainObject;
    }

    /**
     * List players with pagination
     *
     * @param  array<string, mixed>  $params  Query parameters (limit, page, sort, filters, etc.)
     * @return LengthAwarePaginator<int, mixed> Paginated player results
     *
     * @throws InvalidArgumentException
     */
    public function list(array $params = []): LengthAwarePaginator
    {
        $defaultParams = [
            'limit' => 50,
            'page' => 1,
        ];
        $params = array_merge($defaultParams, $params);
        $pageName = $this->extractPageName($params);

        $url = sprintf('/v1/players?%s', http_build_query($params));
        $response = $this->makeRequest($url);

        // Handle missing meta information gracefully
        $totalPages = isset($response->meta->pagination->total) ? $response->meta->pagination->total : count($response->data);
        $perPage = isset($response->meta->pagination->per_page) ? $response->meta->pagination->per_page : ($params['limit'] ?? 50);
        $page = isset($response->meta->pagination->current_page) ? $response->meta->pagination->current_page : ($params['page'] ?? 1);
        $options = [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'pageName' => $pageName,
        ];
        $parsedResponse = Response::parse(json_encode($response) ?: '{}');

        return new LengthAwarePaginator($parsedResponse, $totalPages, $perPage, $page, $options);
    }

    /**
     * Update a player
     *
     * @param  string  $id  Player ID
     * @param  array<string, mixed>  $attributes  Player attributes to update
     * @param  array<string, mixed>  $relationships  Player relationships to update
     * @return PlayerModel The updated player
     *
     * @throws InvalidArgumentException
     */
    public function update(string $id, array $attributes = [], array $relationships = []): PlayerModel
    {
        $url = sprintf('/v1/players/%s', $id);
        $request = [
            'json' => [
                'data' => [
                    'type' => 'players',
                    'id' => $id,
                ],
            ],
        ];

        if (count($attributes)) {
            $request['json']['data']['attributes'] = $attributes;
        }

        if (count($relationships)) {
            $request['json']['data']['relationships'] = $relationships;
        }

        $response = $this->makeRequest($url, 'PATCH', $request);
        $formattedResponse = new Response(json_encode($response) ?: '{}');

        return $formattedResponse->mainObject;
    }

    /**
     * Delete a player
     *
     * @param  string  $id  Player ID
     *
     * @throws InvalidArgumentException
     */
    public function delete(string $id): void
    {
        $url = sprintf('/v1/players/%s', $id);
        $this->makeRequest($url, 'DELETE');
    }

    /**
     * List deleted players
     *
     * @return LengthAwarePaginator<int, mixed> Paginated deleted player results
     *
     * @throws InvalidArgumentException
     */
    public function listDeleted(): LengthAwarePaginator
    {
        $url = sprintf('/v1/players?%s', http_build_query(['filter' => ['status' => 'deleted']]));
        $response = $this->makeRequest($url);

        $totalPages = $response->meta->pagination->total ?? count($response->data);
        $perPage = $response->meta->pagination->per_page ?? max(count($response->data), 1);
        $page = $response->meta->pagination->current_page ?? 1;
        $options = [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'pageName' => 'page',
        ];
        $parsedResponse = Response::parse(json_encode($response) ?: '{}');

        return new LengthAwarePaginator($parsedResponse, $totalPages, $perPage, $page, $options);
    }

    /**
     * Get a deleted player by ID
     *
     * @param  string  $id  Player ID
     * @return PlayerModel The deleted player
     *
     * @throws InvalidArgumentException
     */
    public function deleted(string $id): PlayerModel
    {
        $url = sprintf('/v1/players/%s', $id);
        $response = $this->makeRequest($url, 'GET', ['query' => ['include_trashed' => 'true']]);
        $formattedResponse = new Response(json_encode($response) ?: '{}');

        return $formattedResponse->mainObject;
    }
}
