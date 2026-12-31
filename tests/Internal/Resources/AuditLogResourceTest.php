<?php

declare(strict_types=1);

use CardTechie\TradingCardApiSdk\Exceptions\AuthenticationException;
use CardTechie\TradingCardApiSdk\Exceptions\ResourceNotFoundException;
use CardTechie\TradingCardApiSdk\Exceptions\ServerException;
use CardTechie\TradingCardApiSdk\Exceptions\ValidationException;
use CardTechie\TradingCardApiSdk\Internal\Resources\AuditLog;
use CardTechie\TradingCardApiSdk\Models\AuditLog as AuditLogModel;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Psr\Http\Message\RequestInterface;

beforeEach(function () {
    $this->app['config']->set('tradingcardapi', [
        'url' => 'https://api.example.com',
        'ssl_verify' => true,
        'client_id' => 'test-client-id',
        'client_secret' => 'test-client-secret',
    ]);

    cache()->put(tokenCacheKey(), 'test-token', 60);

    $this->mockHandler = new MockHandler;
    $handlerStack = HandlerStack::create($this->mockHandler);
    $this->client = new Client(['handler' => $handlerStack]);
    $this->auditLogResource = new AuditLog($this->client);
});

it('can be instantiated with client', function () {
    expect($this->auditLogResource)->toBeInstanceOf(AuditLog::class);
});

it('can get a list of audit logs', function () {
    $this->mockHandler->append(
        new GuzzleResponse(200, [], json_encode([
            'data' => [
                [
                    'type' => 'audit_logs',
                    'id' => '1',
                    'attributes' => [
                        'auditable_type' => 'Set',
                        'auditable_id' => 'set-123',
                        'event_type' => 'created',
                        'created_at' => '2026-04-13T10:00:00Z',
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
        ]))
    );

    $result = $this->auditLogResource->getAuditLogs();

    expect($result)->toBeInstanceOf(LengthAwarePaginator::class);
});

it('uses /internal/audit-logs URL for getAuditLogs', function () {
    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(200, [], json_encode([
            'data' => [],
            'meta' => ['pagination' => ['total' => 0, 'per_page' => 50, 'current_page' => 1]],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $resource->getAuditLogs();

    $uri = (string) $capturedRequest->getUri();
    expect($uri)->toContain('/internal/audit-logs');
    expect($capturedRequest->getMethod())->toBe('GET');
});

it('can create an audit event', function () {
    $this->mockHandler->append(
        new GuzzleResponse(200, [], json_encode([
            'data' => [
                'type' => 'audit_logs',
                'id' => '1',
                'attributes' => [
                    'auditable_type' => 'Set',
                    'auditable_id' => 'set-123',
                    'event_type' => 'manual_review',
                    'description' => 'Manual review completed',
                    'created_at' => '2026-04-13T12:00:00Z',
                ],
            ],
        ]))
    );

    $attributes = [
        'auditable_type' => 'Set',
        'auditable_id' => 'set-123',
        'event_type' => 'manual_review',
        'description' => 'Manual review completed',
    ];

    $result = $this->auditLogResource->createAuditEvent($attributes);

    expect($result)->toBeInstanceOf(AuditLogModel::class);
});

it('uses /internal/audit-logs URL for createAuditEvent', function () {
    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(200, [], json_encode([
            'data' => [
                'type' => 'audit_logs',
                'id' => '99',
                'attributes' => ['event_type' => 'manual_review'],
            ],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $resource->createAuditEvent(['event_type' => 'manual_review']);

    expect($capturedRequest->getMethod())->toBe('POST');
    expect((string) $capturedRequest->getUri())->toContain('/internal/audit-logs');
});

it('returns paginator with correct total, perPage, and currentPage from meta', function () {
    $this->mockHandler->append(
        new GuzzleResponse(200, [], json_encode([
            'data' => [
                [
                    'type' => 'audit_logs',
                    'id' => '1',
                    'attributes' => ['event_type' => 'created'],
                ],
            ],
            'meta' => [
                'pagination' => [
                    'total' => 200,
                    'per_page' => 25,
                    'current_page' => 3,
                ],
            ],
        ]))
    );

    $result = $this->auditLogResource->getAuditLogs(['per_page' => 25, 'page' => 3]);

    expect($result)->toBeInstanceOf(LengthAwarePaginator::class);
    expect($result->total())->toBe(200);
    expect($result->perPage())->toBe(25);
    expect($result->currentPage())->toBe(3);
});

it('falls back to count-based totals when meta is absent', function () {
    $this->mockHandler->append(
        new GuzzleResponse(200, [], json_encode([
            'data' => [
                ['type' => 'audit_logs', 'id' => '1', 'attributes' => ['event_type' => 'created']],
                ['type' => 'audit_logs', 'id' => '2', 'attributes' => ['event_type' => 'updated']],
            ],
        ]))
    );

    $result = $this->auditLogResource->getAuditLogs();

    expect($result)->toBeInstanceOf(LengthAwarePaginator::class);
    expect($result->total())->toBe(2);
    expect($result->perPage())->toBe(50);
    expect($result->currentPage())->toBe(1);
});

it('sends default per_page and page params in the query string', function () {
    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(200, [], json_encode([
            'data' => [],
            'meta' => ['pagination' => ['total' => 0, 'per_page' => 50, 'current_page' => 1]],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $resource->getAuditLogs();

    $uri = (string) $capturedRequest->getUri();
    expect($uri)->toContain('per_page=50');
    expect($uri)->toContain('page=1');
    expect($capturedRequest->getMethod())->toBe('GET');
});

// --- filter params are forwarded ---

it('includes filter params in the query string', function () {
    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(200, [], json_encode([
            'data' => [],
            'meta' => ['pagination' => ['total' => 0, 'per_page' => 25, 'current_page' => 1]],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $resource->getAuditLogs([
        'auditable_type' => 'Set',
        'event_type' => 'created',
        'start_date' => '2026-04-01',
        'end_date' => '2026-04-13',
        'per_page' => 25,
    ]);

    parse_str($capturedRequest->getUri()->getQuery(), $query);
    expect($query['filter'])->toBe([
        'auditable_type' => 'Set',
        'event_type' => 'created',
        'start_date' => '2026-04-01',
        'end_date' => '2026-04-13',
    ]);
    expect($query['per_page'])->toBe('25');
    expect($query['page'])->toBe('1');
    expect($query)->not->toHaveKeys(['auditable_type', 'event_type', 'start_date', 'end_date']);
});

it('includes agent_id filter in the query string', function () {
    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(200, [], json_encode([
            'data' => [],
            'meta' => ['pagination' => ['total' => 0, 'per_page' => 50, 'current_page' => 1]],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $resource->getAuditLogs(['agent_id' => 'agent-uuid-1']);

    parse_str($capturedRequest->getUri()->getQuery(), $query);
    expect($query['filter']['agent_id'])->toBe('agent-uuid-1');
    expect($query)->not->toHaveKey('agent_id');
});

it('sends no filter key when no filters are passed', function () {
    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(200, [], json_encode([
            'data' => [],
            'meta' => ['pagination' => ['total' => 0, 'per_page' => 50, 'current_page' => 1]],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $resource->getAuditLogs();

    parse_str($capturedRequest->getUri()->getQuery(), $query);
    expect($query)->toBe(['per_page' => '50', 'page' => '1']);
});

it('passes a pre-nested filter array through and merges flat filter keys', function () {
    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(200, [], json_encode([
            'data' => [],
            'meta' => ['pagination' => ['total' => 0, 'per_page' => 50, 'current_page' => 1]],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $resource->getAuditLogs([
        'filter' => ['auditable_type' => 'Set'],
        'event_type' => 'created',
    ]);

    parse_str($capturedRequest->getUri()->getQuery(), $query);
    expect($query['filter'])->toBe(['auditable_type' => 'Set', 'event_type' => 'created']);
    expect($query)->not->toHaveKey('event_type');
});

it('keeps per_page and page flat alongside filters', function () {
    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(200, [], json_encode([
            'data' => [],
            'meta' => ['pagination' => ['total' => 0, 'per_page' => 10, 'current_page' => 2]],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $resource->getAuditLogs(['event_type' => 'created', 'per_page' => 10, 'page' => 2]);

    parse_str($capturedRequest->getUri()->getQuery(), $query);
    expect($query['per_page'])->toBe('10');
    expect($query['page'])->toBe('2');
    expect($query['filter'])->toBe(['event_type' => 'created']);
});

// --- createAuditEvent request shape ---

it('builds the correct JSON:API envelope for createAuditEvent with attributes', function () {
    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(200, [], json_encode([
            'data' => [
                'type' => 'audit_logs',
                'id' => '99',
                'attributes' => ['event_type' => 'manual_review'],
            ],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $resource->createAuditEvent(['event_type' => 'manual_review', 'auditable_id' => 'set-1']);

    $body = json_decode((string) $capturedRequest->getBody(), true);
    expect($body['data']['type'])->toBe('audit_logs');
    expect($body['data']['attributes'])->toBe(['event_type' => 'manual_review', 'auditable_id' => 'set-1']);
});

it('omits attributes key from JSON:API envelope when createAuditEvent is called with no attributes', function () {
    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(200, [], json_encode([
            'data' => ['type' => 'audit_logs', 'id' => '1', 'attributes' => []],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $resource->createAuditEvent();

    $body = json_decode((string) $capturedRequest->getBody(), true);
    expect($body['data']['type'])->toBe('audit_logs');
    expect($body['data'])->not->toHaveKey('attributes');
});

// --- createAuditEvent API contract (#501) ---

it('sends the audit_logs type the API AuditLogRequest accepts and parses the 201 response under strict validation', function () {
    // tradingcardapi-api's AuditLogRequest validates `data.type` as `in:audit_logs`,
    // and AuditLogController returns the created resource with type `audit_logs`.
    $this->app['config']->set('tradingcardapi.validation', [
        'enabled' => true,
        'strict_mode' => true,
        'log_validation_errors' => false,
    ]);

    $capturedRequest = null;

    $customHandler = new MockHandler([
        new GuzzleResponse(201, [], json_encode([
            'data' => [
                'type' => 'audit_logs',
                'id' => '501',
                'attributes' => [
                    'auditable_type' => 'Set',
                    'auditable_id' => 'set-123',
                    'event_type' => 'sync',
                ],
            ],
        ])),
    ]);

    $middleware = Middleware::tap(function (RequestInterface $request) use (&$capturedRequest) {
        $capturedRequest = $request;
    });

    $handlerStack = HandlerStack::create($customHandler);
    $handlerStack->push($middleware);
    $client = new Client(['handler' => $handlerStack]);
    $resource = new AuditLog($client);

    $result = $resource->createAuditEvent(['event_type' => 'sync']);

    $body = json_decode((string) $capturedRequest->getBody(), true);
    expect($body['data']['type'])->toBe('audit_logs');
    expect($result)->toBeInstanceOf(AuditLogModel::class);
    expect($result->id)->toBe('501');
});

it('throws AuthenticationException when getAuditLogs receives a 401', function () {
    $this->mockHandler->append(
        new GuzzleResponse(401, [], json_encode(['message' => 'Unauthenticated']))
    );

    expect(fn () => $this->auditLogResource->getAuditLogs())
        ->toThrow(AuthenticationException::class);
});

it('throws ResourceNotFoundException when getAuditLogs receives a 404', function () {
    $this->mockHandler->append(
        new GuzzleResponse(404, [], json_encode(['message' => 'Not found']))
    );

    expect(fn () => $this->auditLogResource->getAuditLogs())
        ->toThrow(ResourceNotFoundException::class);
});

it('throws ServerException when getAuditLogs receives a 500', function () {
    $this->mockHandler->append(
        new GuzzleResponse(500, [], json_encode(['message' => 'Internal server error']))
    );

    expect(fn () => $this->auditLogResource->getAuditLogs())
        ->toThrow(ServerException::class);
});

it('throws ValidationException when createAuditEvent receives a 422', function () {
    $this->mockHandler->append(
        new GuzzleResponse(422, [], json_encode([
            'message' => 'Validation failed',
            'errors' => [
                [
                    'title' => 'Validation Error',
                    'detail' => 'The event_type field is required',
                    'source' => ['parameter' => 'event_type'],
                ],
            ],
        ]))
    );

    expect(fn () => $this->auditLogResource->createAuditEvent(['auditable_id' => 'set-1']))
        ->toThrow(ValidationException::class);
});
