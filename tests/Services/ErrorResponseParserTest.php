<?php

declare(strict_types=1);

use CardTechie\TradingCardApiSdk\Exceptions\AuthenticationException;
use CardTechie\TradingCardApiSdk\Exceptions\AuthorizationException;
use CardTechie\TradingCardApiSdk\Exceptions\CardNotFoundException;
use CardTechie\TradingCardApiSdk\Exceptions\ConflictException;
use CardTechie\TradingCardApiSdk\Exceptions\NetworkException;
use CardTechie\TradingCardApiSdk\Exceptions\RateLimitException;
use CardTechie\TradingCardApiSdk\Exceptions\ResourceExistsException;
use CardTechie\TradingCardApiSdk\Exceptions\ResourceNotFoundException;
use CardTechie\TradingCardApiSdk\Exceptions\ServerException;
use CardTechie\TradingCardApiSdk\Exceptions\TradingCardApiException;
use CardTechie\TradingCardApiSdk\Exceptions\ValidationException;
use CardTechie\TradingCardApiSdk\Services\ErrorResponseParser;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ServerException as GuzzleServerException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;

beforeEach(function () {
    $this->parser = new ErrorResponseParser;
});

it('parses Guzzle connect exception as network exception', function () {
    $request = new Request('GET', 'https://api.example.com');
    $guzzleException = new ConnectException('Connection timed out', $request);

    $exception = $this->parser->parseGuzzleException($guzzleException);

    expect($exception)->toBeInstanceOf(NetworkException::class);
    expect($exception->getMessage())->toContain('Connection timed out');
});

it('parses 401 response as authentication exception', function () {
    $response = new Response(401, [], json_encode([
        'error' => 'invalid_credentials',
        'message' => 'Invalid API credentials',
    ]));
    $request = new Request('GET', '/api/test');
    $guzzleException = new ClientException('401 Unauthorized', $request, $response);

    $exception = $this->parser->parseGuzzleException($guzzleException);

    expect($exception)->toBeInstanceOf(AuthenticationException::class);
    expect($exception->getMessage())->toBe('Invalid API credentials');
    expect($exception->getHttpStatusCode())->toBe(401);
});

it('parses 403 response as authorization exception', function () {
    $response = new Response(403, [], json_encode([
        'message' => 'Access forbidden',
    ]));
    $request = new Request('GET', '/api/protected');
    $guzzleException = new ClientException('403 Forbidden', $request, $response);

    $exception = $this->parser->parseGuzzleException($guzzleException);

    expect($exception)->toBeInstanceOf(AuthorizationException::class);
    expect($exception->getMessage())->toBe('Access forbidden');
    expect($exception->getHttpStatusCode())->toBe(403);
});

it('parses 409 response as conflict exception', function () {
    $response = new Response(409, [], json_encode([
        'message' => 'Resource already exists',
    ]));
    $request = new Request('POST', '/api/cards');
    $guzzleException = new ClientException('409 Conflict', $request, $response);

    $exception = $this->parser->parseGuzzleException($guzzleException);

    expect($exception)->toBeInstanceOf(ConflictException::class);
    expect($exception->getMessage())->toBe('Resource already exists');
    expect($exception->getHttpStatusCode())->toBe(409);
});

it('parses 404 response as resource not found exception', function () {
    $response = new Response(404, [], json_encode([
        'message' => 'Card not found',
    ]));
    $request = new Request('GET', '/api/cards/123');
    $guzzleException = new ClientException('404 Not Found', $request, $response);

    $exception = $this->parser->parseGuzzleException($guzzleException);

    expect($exception)->toBeInstanceOf(ResourceNotFoundException::class);
    expect($exception->getMessage())->toBe('Card not found');
    expect($exception->getHttpStatusCode())->toBe(404);
});

it('parses 422 response as validation exception', function () {
    $response = new Response(422, [], json_encode([
        'message' => 'Validation failed',
        'errors' => [
            [
                'title' => 'Validation Error',
                'detail' => 'Name is required',
                'source' => ['parameter' => 'name'],
            ],
        ],
    ]));
    $request = new Request('POST', '/api/cards');
    $guzzleException = new ClientException('422 Unprocessable Entity', $request, $response);

    $exception = $this->parser->parseGuzzleException($guzzleException);

    expect($exception)->toBeInstanceOf(ValidationException::class);
    expect($exception->getMessage())->toBe('Validation failed');
    expect($exception->getHttpStatusCode())->toBe(422);
    expect($exception->hasFieldError('name'))->toBeTrue();
});

it('parses 429 response as rate limit exception', function () {
    $response = new Response(429, [
        'X-RateLimit-Limit' => '1000',
        'X-RateLimit-Remaining' => '0',
        'Retry-After' => '300',
    ], json_encode([
        'message' => 'Rate limit exceeded',
    ]));
    $request = new Request('GET', '/api/cards');
    $guzzleException = new ClientException('429 Too Many Requests', $request, $response);

    $exception = $this->parser->parseGuzzleException($guzzleException);

    expect($exception)->toBeInstanceOf(RateLimitException::class);
    expect($exception->getMessage())->toBe('Rate limit exceeded');
    expect($exception->getHttpStatusCode())->toBe(429);
    expect($exception->getRateLimit())->toBe(1000);
    expect($exception->getRetryAfter())->toBe(300);
});

it('parses 500 response as server exception', function () {
    $response = new Response(500, [], json_encode([
        'message' => 'Internal server error',
    ]));
    $request = new Request('GET', '/api/cards');
    $guzzleException = new GuzzleServerException('500 Internal Server Error', $request, $response);

    $exception = $this->parser->parseGuzzleException($guzzleException);

    expect($exception)->toBeInstanceOf(ServerException::class);
    expect($exception->getMessage())->toBe('Internal server error');
    expect($exception->getHttpStatusCode())->toBe(500);
});

it('extracts JSON:API format errors', function () {
    $responseData = [
        'errors' => [
            [
                'title' => 'Validation Error',
                'detail' => 'Name is required',
                'source' => ['parameter' => 'name'],
            ],
            [
                'title' => 'Validation Error',
                'detail' => 'Email is invalid',
                'source' => ['parameter' => 'email'],
            ],
        ],
    ];

    $response = new Response(422, [], json_encode($responseData));

    $exception = $this->parser->parseHttpResponse($response);

    expect($exception->getApiErrors())->toHaveCount(2);
    expect($exception->getApiErrors()[0]['title'])->toBe('Validation Error');
    expect($exception->getApiErrors()[0]['detail'])->toBe('Name is required');
});

it('extracts Laravel validation format errors', function () {
    $responseData = [
        'message' => 'Validation failed',
        'errors' => [
            'name' => ['Name is required'],
            'email' => ['Email is required', 'Email is invalid'],
        ],
    ];
    // This should create: 1 error for name + 2 errors for email = 3 total

    $response = new Response(422, [], json_encode($responseData));

    $exception = $this->parser->parseHttpResponse($response);

    expect($exception->getApiErrors())->toHaveCount(3); // 1 for name + 2 for email
    expect($exception->getApiErrors()[0]['detail'])->toBe('Name is required');
    expect($exception->getApiErrors()[0]['source']['parameter'])->toBe('name');
});

it('handles empty response body gracefully', function () {
    $response = new Response(500, [], '');

    $exception = $this->parser->parseHttpResponse($response);

    expect($exception)->toBeInstanceOf(ServerException::class);
    expect($exception->getMessage())->toBe('Internal server error');
});

it('handles malformed JSON response gracefully', function () {
    $response = new Response(400, [], 'Invalid JSON {');

    $exception = $this->parser->parseHttpResponse($response);

    expect($exception)->toBeInstanceOf(TradingCardApiException::class);
    expect($exception->getContext()['parsed_response']['raw_body'])->toBe('Invalid JSON {');
});

it('creates specific resource not found exceptions', function () {
    $cardException = $this->parser->createResourceNotFoundException('card', '123');
    expect($cardException)->toBeInstanceOf(CardNotFoundException::class);
    expect($cardException->getMessage())->toContain('card');
    expect($cardException->getMessage())->toContain('123');

    $genericException = $this->parser->createResourceNotFoundException('unknown', '456');
    expect($genericException)->toBeInstanceOf(ResourceNotFoundException::class);
    expect($genericException->getMessage())->toContain('unknown');
    expect($genericException->getMessage())->toContain('456');
});

it('defaults to generic message when none provided', function () {
    $response = new Response(418, [], '{}'); // I'm a teapot

    $exception = $this->parser->parseHttpResponse($response);

    expect($exception->getMessage())->toBe('HTTP 418 error');
    expect($exception->getHttpStatusCode())->toBe(418);
});

it('handles error with error_description field', function () {
    $responseData = [
        'error' => 'invalid_grant',
        'error_description' => 'The provided authorization grant is invalid',
    ];

    $response = new Response(400, [], json_encode($responseData));
    $exception = $this->parser->parseHttpResponse($response);

    expect($exception->getApiErrors())->toHaveCount(1);
    expect($exception->getApiErrors()[0]['detail'])->toBe('The provided authorization grant is invalid');
    expect($exception->getMessage())->toBe('The provided authorization grant is invalid');
});

it('handles simple error string', function () {
    $responseData = ['error' => 'custom_error'];

    $response = new Response(400, [], json_encode($responseData));
    $exception = $this->parser->parseHttpResponse($response);

    expect($exception->getApiErrors())->toHaveCount(1);
    expect($exception->getApiErrors()[0]['detail'])->toBe('custom_error');
});

it('parses headers correctly', function () {
    $headers = [
        'Content-Type' => ['application/json'],
        'X-Custom-Header' => ['value1', 'value2'],
    ];

    $response = new Response(200, $headers, '{}');
    $exception = $this->parser->parseHttpResponse($response);

    $context = $exception->getContext();
    expect($context['headers']['Content-Type'])->toBe('application/json');
    expect($context['headers']['X-Custom-Header'])->toBe('value1, value2');
});

it('redacts the Authorization header from exception context', function () {
    $response = new Response(401, [
        'Authorization' => 'Bearer super-secret-token',
        'Content-Type' => 'application/json',
    ], json_encode([
        'error' => 'invalid_token',
        'message' => 'Token expired',
    ]));

    $exception = $this->parser->parseHttpResponse($response);

    $context = $exception->getContext();
    expect($context['headers']['Authorization'])->toBe('[REDACTED]');
    expect($context['headers']['Content-Type'])->toBe('application/json');
    expect(json_encode($context))->not->toContain('super-secret-token');
});

it('redacts access_token and client_secret from getContext and toArray', function () {
    $response = new Response(401, [
        'Authorization' => 'Bearer leak-me',
    ], json_encode([
        'error' => 'invalid_client',
        'access_token' => 'leaked-access-token',
        'client_secret' => 'leaked-client-secret',
        'message' => 'Client authentication failed',
    ]));

    $exception = $this->parser->parseHttpResponse($response);

    $contextJson = json_encode($exception->getContext());
    expect($contextJson)->not->toContain('leaked-access-token');
    expect($contextJson)->not->toContain('leaked-client-secret');
    expect($contextJson)->not->toContain('leak-me');

    // The parsed response must keep the keys but with redacted values.
    expect($exception->getContext()['parsed_response']['access_token'])->toBe('[REDACTED]');
    expect($exception->getContext()['parsed_response']['client_secret'])->toBe('[REDACTED]');

    $arrayJson = json_encode($exception->toArray());
    expect($arrayJson)->not->toContain('leaked-access-token');
    expect($arrayJson)->not->toContain('leaked-client-secret');
});

it('redacts the raw response_body so bearer tokens do not leak', function () {
    $response = new Response(401, [], 'auth failed for Bearer abc123secret456');

    $exception = $this->parser->parseHttpResponse($response);

    $context = $exception->getContext();
    expect($context['response_body'])->not->toContain('abc123secret456');
    expect($context['response_body'])->toContain('[REDACTED]');
});

it('preserves non-sensitive context while redacting secrets', function () {
    $response = new Response(401, [
        'Content-Type' => 'application/json',
    ], json_encode([
        'error' => 'invalid_token',
        'message' => 'Token expired',
        'access_token' => 'should-not-appear',
    ]));

    $exception = $this->parser->parseHttpResponse($response);

    // Non-sensitive error metadata is still accurately extracted.
    expect($exception->getMessage())->toBe('Token expired');
    expect($exception->getHttpStatusCode())->toBe(401);
    expect($exception->getContext()['http_status_code'])->toBe(401);
    expect($exception->getContext()['headers']['Content-Type'])->toBe('application/json');
});

it('handles RequestException without response', function () {
    $request = new Request('GET', 'https://api.example.com');
    $guzzleException = new RequestException('Request failed', $request);

    $exception = $this->parser->parseGuzzleException($guzzleException);

    expect($exception)->toBeInstanceOf(NetworkException::class);
    expect($exception->getMessage())->toBe('HTTP request failed: Request failed');
    expect($exception->getApiErrorCode())->toBe('request_failed');
});

it('handles generic exceptions', function () {
    $genericException = new Exception('Something went wrong');

    $exception = $this->parser->parseGuzzleException($genericException);

    expect($exception)->toBeInstanceOf(TradingCardApiException::class);
    expect($exception->getMessage())->toBe('Unexpected error: Something went wrong');
    expect($exception->getApiErrorCode())->toBe('unexpected_error');
    expect($exception->getPrevious())->toBe($genericException);
});

it('parses a RESOURCE-EXISTS 409 as a resource exists exception', function () {
    $response = new Response(409, ['Content-Type' => 'application/vnd.api+json'], json_encode([
        'errors' => [[
            'status' => '409',
            'code' => 'RESOURCE-EXISTS',
            'title' => 'Resource already exists',
            'detail' => 'A team with this name already exists.',
            'meta' => [
                'existing_id' => 'team-123',
                'existing_type' => 'teams',
            ],
            'links' => [
                'about' => 'https://api.example.com/v1/teams/team-123',
            ],
        ]],
    ]));
    $request = new Request('POST', '/v1/teams');
    $guzzleException = new ClientException('409 Conflict', $request, $response);

    $exception = $this->parser->parseGuzzleException($guzzleException);

    expect($exception)->toBeInstanceOf(ResourceExistsException::class);
    expect($exception)->toBeInstanceOf(ConflictException::class);
    expect($exception->getMessage())->toBe('A team with this name already exists.');
    expect($exception->getHttpStatusCode())->toBe(409);
    expect($exception->getApiErrorCode())->toBe('RESOURCE-EXISTS');
    expect($exception->getExistingId())->toBe('team-123');
    expect($exception->getExistingType())->toBe('teams');
    expect($exception->getAboutLink())->toBe('https://api.example.com/v1/teams/team-123');
});

it('casts an integer existing id to a string', function () {
    $response = new Response(409, [], json_encode([
        'errors' => [[
            'code' => 'RESOURCE-EXISTS',
            'detail' => 'A player with this name already exists.',
            'meta' => ['existing_id' => 42, 'existing_type' => 'players'],
        ]],
    ]));

    $exception = $this->parser->parseHttpResponse($response);

    expect($exception)->toBeInstanceOf(ResourceExistsException::class);
    expect($exception->getExistingId())->toBe('42');
    expect($exception->getAboutLink())->toBeNull();
});

it('parses a RESOURCE-EXISTS 409 without meta as a resource exists exception with null id', function () {
    $response = new Response(409, [], json_encode([
        'errors' => [[
            'code' => 'RESOURCE-EXISTS',
            'detail' => 'Resource already exists.',
        ]],
    ]));

    $exception = $this->parser->parseHttpResponse($response);

    expect($exception)->toBeInstanceOf(ResourceExistsException::class);
    expect($exception->getExistingId())->toBeNull();
    expect($exception->getExistingType())->toBeNull();
    expect($exception->getAboutLink())->toBeNull();
});

it('keeps a 409 with a different code as a plain conflict exception', function () {
    $response = new Response(409, [], json_encode([
        'errors' => [[
            'code' => 'VERSION-MISMATCH',
            'detail' => 'The resource was modified.',
            'meta' => ['existing_id' => 'ignored'],
        ]],
    ]));

    $exception = $this->parser->parseHttpResponse($response);

    expect($exception)->toBeInstanceOf(ConflictException::class);
    expect($exception)->not->toBeInstanceOf(ResourceExistsException::class);
});

it('keeps a 409 with no error code as a plain conflict exception', function () {
    $response = new Response(409, [], json_encode([
        'message' => 'Resource already exists',
    ]));

    $exception = $this->parser->parseHttpResponse($response);

    expect($exception)->toBeInstanceOf(ConflictException::class);
    expect($exception)->not->toBeInstanceOf(ResourceExistsException::class);
});
