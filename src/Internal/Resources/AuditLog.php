<?php

declare(strict_types=1);

namespace CardTechie\TradingCardApiSdk\Internal\Resources;

use CardTechie\TradingCardApiSdk\Models\AuditLog as AuditLogModel;
use CardTechie\TradingCardApiSdk\Resources\Traits\ApiRequest;
use CardTechie\TradingCardApiSdk\Response;
use GuzzleHttp\Client;
use Illuminate\Pagination\LengthAwarePaginator;
use Psr\SimpleCache\InvalidArgumentException;

/**
 * Class AuditLog
 */
class AuditLog
{
    use ApiRequest;

    /**
     * AuditLog constructor.
     */
    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /**
     * Retrieve a paginated list of audit logs with optional filters
     *
     * Filter parameters (auditable_type, auditable_id, agent_id, event_type, start_date,
     * end_date) are sent as nested `filter[<field>]` query keys, which is where the API
     * reads them. Pagination parameters (per_page, page) stay flat. A pre-nested `filter`
     * array is also accepted and merged with any flat filter keys.
     *
     * @param  array<string, mixed>  $params  Filter parameters: auditable_type, auditable_id, agent_id, event_type, start_date, end_date, per_page, page
     * @return LengthAwarePaginator<int, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function getAuditLogs(array $params = []): LengthAwarePaginator
    {
        $defaultParams = [
            'per_page' => 50,
            'page' => 1,
        ];
        $params = array_merge($defaultParams, $params);
        $pageName = $this->extractPageName($params);

        $query = $this->nestFilters($params);

        $url = sprintf('/internal/audit-logs?%s', http_build_query($query));
        $response = $this->makeRequest($url);

        // Handle missing meta information gracefully
        $totalPages = isset($response->meta->pagination->total) ? $response->meta->pagination->total : count($response->data);
        $perPage = isset($response->meta->pagination->per_page) ? $response->meta->pagination->per_page : ($params['per_page'] ?? 50);
        $page = isset($response->meta->pagination->current_page) ? $response->meta->pagination->current_page : ($params['page'] ?? 1);
        $options = [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'pageName' => $pageName,
        ];
        $parsedResponse = Response::parse(json_encode($response));

        return new LengthAwarePaginator($parsedResponse, $totalPages, $perPage, $page, $options);
    }

    /**
     * Move every non-pagination key under a `filter` array, as the API expects.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function nestFilters(array $params): array
    {
        $query = [];
        $filter = isset($params['filter']) && is_array($params['filter']) ? $params['filter'] : [];
        unset($params['filter']);

        foreach ($params as $key => $value) {
            if ($key === 'per_page' || $key === 'page') {
                $query[$key] = $value;
            } else {
                $filter[$key] = $value;
            }
        }

        if ($filter !== []) {
            $query['filter'] = $filter;
        }

        return $query;
    }

    /**
     * Create a new audit event
     *
     * @param  array<string, mixed>  $attributes  Audit event attributes
     *
     * @throws InvalidArgumentException
     */
    public function createAuditEvent(array $attributes = []): AuditLogModel
    {
        $request = [
            'json' => [
                'data' => [
                    // Must match AuditLogRequest's `in:audit_logs` rule in tradingcardapi-api.
                    'type' => 'audit_logs',
                ],
            ],
        ];

        if (count($attributes)) {
            $request['json']['data']['attributes'] = $attributes;
        }

        $response = $this->makeRequest('/internal/audit-logs', 'POST', $request);
        $formattedResponse = new Response(json_encode($response));

        return $formattedResponse->mainObject;
    }
}
