<?php

declare(strict_types=1);

namespace CardTechie\TradingCardApiSdk\Services;

use CardTechie\TradingCardApiSdk\Exceptions\AuthenticationException;
use CardTechie\TradingCardApiSdk\Exceptions\AuthorizationException;
use CardTechie\TradingCardApiSdk\Exceptions\CardNotFoundException;
use CardTechie\TradingCardApiSdk\Exceptions\ConflictException;
use CardTechie\TradingCardApiSdk\Exceptions\NetworkException;
use CardTechie\TradingCardApiSdk\Exceptions\PlayerNotFoundException;
use CardTechie\TradingCardApiSdk\Exceptions\RateLimitException;
use CardTechie\TradingCardApiSdk\Exceptions\ResourceExistsException;
use CardTechie\TradingCardApiSdk\Exceptions\ResourceNotFoundException;
use CardTechie\TradingCardApiSdk\Exceptions\ServerException;
use CardTechie\TradingCardApiSdk\Exceptions\SetNotFoundException;
use CardTechie\TradingCardApiSdk\Exceptions\TradingCardApiException;
use CardTechie\TradingCardApiSdk\Exceptions\ValidationException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\ResponseInterface;

/**
 * Service for parsing API error responses and creating appropriate exception instances
 */
class ErrorResponseParser
{
    /**
     * Lazily-initialised redaction helper for stripping sensitive credential
     * material from exception context.
     */
    private ?Redactor $redactor = null;

    /**
     * Get the redaction helper, instantiating it on first use.
     */
    private function getRedactor(): Redactor
    {
        if ($this->redactor === null) {
            $this->redactor = new Redactor;
        }

        return $this->redactor;
    }

    /**
     * Parse a Guzzle exception and create appropriate Trading Card API exception
     */
    public function parseGuzzleException(\Exception $exception): TradingCardApiException
    {
        // Handle connection/network exceptions
        if ($exception instanceof ConnectException) {
            return NetworkException::fromGuzzleConnectException($exception, [
                'original_exception' => get_class($exception),
                'original_message' => $exception->getMessage(),
            ]);
        }

        // Handle HTTP exceptions with response
        if ($exception instanceof RequestException && $exception->hasResponse()) {
            $response = $exception->getResponse();

            return $this->parseHttpResponse($response, $exception);
        }

        // Handle other Guzzle exceptions
        if ($exception instanceof RequestException) {
            return new NetworkException(
                'HTTP request failed: '.$exception->getMessage(),
                0,
                $exception,
                'request_failed',
                [['title' => 'Request Failed', 'detail' => $exception->getMessage()]],
                [
                    'original_exception' => get_class($exception),
                    'original_message' => $exception->getMessage(),
                ]
            );
        }

        // Generic exception handling
        return new TradingCardApiException(
            'Unexpected error: '.$exception->getMessage(),
            0,
            $exception,
            'unexpected_error',
            [['title' => 'Unexpected Error', 'detail' => $exception->getMessage()]],
            null,
            [
                'original_exception' => get_class($exception),
                'original_message' => $exception->getMessage(),
            ]
        );
    }

    /**
     * Parse HTTP response and create appropriate exception
     */
    public function parseHttpResponse(ResponseInterface $response, ?\Exception $previous = null): TradingCardApiException
    {
        $statusCode = $response->getStatusCode();
        $headers = $this->parseHeaders($response->getHeaders());
        $body = (string) $response->getBody();
        $responseData = $this->parseResponseBody($body);

        // Extract error information from the raw (un-redacted) response so error
        // codes/messages stay accurate; redaction only affects what is stored in
        // the exception context (which integrators routinely log).
        $apiErrorCode = $responseData['error'] ?? null;
        $apiErrors = $this->extractApiErrors($responseData);
        $message = $this->extractErrorMessage($responseData, $statusCode);

        // Redact sensitive credential material before it is serialized into the
        // exception context. This covers the OAuth /oauth/token failure path,
        // which routes through this method (see ApiRequest::retrieveToken).
        $redactor = $this->getRedactor();
        $redactedHeaders = $redactor->redactHeaders($headers);

        $context = [
            'http_status_code' => $statusCode,
            'headers' => $redactedHeaders,
            'response_body' => $redactor->redactBody($body),
            'parsed_response' => $redactor->redact($responseData),
        ];

        // Create appropriate exception based on status code
        switch ($statusCode) {
            case 401:
                return new AuthenticationException(
                    $message,
                    401,
                    $previous,
                    $apiErrorCode,
                    $apiErrors,
                    $context
                );

            case 403:
                return new AuthorizationException(
                    $message,
                    403,
                    $previous,
                    $apiErrorCode,
                    $apiErrors,
                    $context
                );

            case 404:
                return new ResourceNotFoundException(
                    $message,
                    404,
                    $previous,
                    $apiErrorCode,
                    $apiErrors,
                    $context
                );

            case 422:
                return new ValidationException(
                    $message,
                    422,
                    $previous,
                    $apiErrorCode,
                    $apiErrors,
                    $context
                );

            case 409:
                $resourceExists = $this->findResourceExistsError($apiErrors);
                if ($resourceExists !== null) {
                    $meta = isset($resourceExists['meta']) && is_array($resourceExists['meta'])
                        ? $resourceExists['meta']
                        : [];
                    $links = isset($resourceExists['links']) && is_array($resourceExists['links'])
                        ? $resourceExists['links']
                        : [];

                    return new ResourceExistsException(
                        $message,
                        409,
                        $previous,
                        $apiErrorCode ?? ResourceExistsException::API_CODE,
                        $apiErrors,
                        $context,
                        $this->stringOrNull($meta['existing_id'] ?? null),
                        $this->stringOrNull($meta['existing_type'] ?? null),
                        $this->stringOrNull($links['about'] ?? null)
                    );
                }

                return new ConflictException(
                    $message,
                    409,
                    $previous,
                    $apiErrorCode,
                    $apiErrors,
                    $context
                );

            case 429:
                // Rate-limit metadata (X-RateLimit-*, Retry-After) is not
                // sensitive and survives header redaction, so the redacted map
                // is safe to pass here.
                return RateLimitException::fromHeaders(
                    $redactedHeaders,
                    $message,
                    $context
                );

            default:
                if ($statusCode >= 500) {
                    return new ServerException(
                        $message,
                        $statusCode,
                        $previous,
                        $apiErrorCode,
                        $apiErrors,
                        $statusCode,
                        $context
                    );
                } else {
                    return new TradingCardApiException(
                        $message,
                        $statusCode,
                        $previous,
                        $apiErrorCode,
                        $apiErrors,
                        $statusCode,
                        $context
                    );
                }
        }
    }

    /**
     * Parse response body to extract structured data
     *
     * @return array<int|string, mixed>
     */
    private function parseResponseBody(string $body): array
    {
        if (empty($body)) {
            return [];
        }

        $decoded = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['raw_body' => $body];
        }

        return $decoded;
    }

    /**
     * Extract API errors from response data
     *
     * @param  array<string, mixed>  $responseData
     * @return array<int, array<string, mixed>>
     */
    private function extractApiErrors(array $responseData): array
    {
        if (isset($responseData['errors']) && is_array($responseData['errors'])) {
            // Check if this is Laravel validation format first (associative array with field names)
            $isLaravelFormat = false;
            foreach ($responseData['errors'] as $key => $value) {
                if (! is_numeric($key) && (is_array($value) || is_string($value))) {
                    $isLaravelFormat = true;
                    break;
                }
            }

            if ($isLaravelFormat) {
                // Laravel validation format
                $errors = [];
                foreach ($responseData['errors'] as $field => $fieldErrors) {
                    foreach ((array) $fieldErrors as $errorMessage) {
                        $errors[] = [
                            'title' => 'Validation Error',
                            'detail' => $errorMessage,
                            'source' => ['parameter' => $field],
                        ];
                    }
                }

                return $errors;
            } else {
                // JSON:API format (indexed array of error objects)
                /** @var array<int, array<string, mixed>> $jsonApiErrors */
                $jsonApiErrors = $responseData['errors'];

                return $jsonApiErrors;
            }
        }

        // Simple message format
        if (isset($responseData['message'])) {
            return [['title' => 'Error', 'detail' => $responseData['message']]];
        }

        // Single error format
        if (isset($responseData['error'])) {
            // Use error_description if available, otherwise use error field
            $errorDetail = $responseData['error_description'] ?? $responseData['error'];

            return [['title' => 'Error', 'detail' => $errorDetail]];
        }

        return [];
    }

    /**
     * Extract error message from response data
     *
     * @param  array<string, mixed>  $responseData
     */
    private function extractErrorMessage(array $responseData, int $statusCode): string
    {
        // Try to get message from various possible locations
        if (isset($responseData['message'])) {
            return $responseData['message'];
        }

        if (isset($responseData['error_description'])) {
            return $responseData['error_description'];
        }

        if (isset($responseData['error']) && is_string($responseData['error'])) {
            return $responseData['error'];
        }

        // Get first error detail from errors array
        $apiErrors = $this->extractApiErrors($responseData);
        if (! empty($apiErrors) && isset($apiErrors[0]['detail'])) {
            return $apiErrors[0]['detail'];
        }

        // Default messages based on status code
        return match ($statusCode) {
            401 => 'Authentication failed',
            403 => 'Access forbidden',
            404 => 'Resource not found',
            409 => 'Conflict detected',
            422 => 'Validation failed',
            429 => 'Rate limit exceeded',
            500 => 'Internal server error',
            502 => 'Bad gateway',
            503 => 'Service unavailable',
            504 => 'Gateway timeout',
            default => "HTTP {$statusCode} error"
        };
    }

    /**
     * Find the first JSON:API error whose code marks a duplicate create
     *
     * @param  array<int, array<string, mixed>>  $apiErrors
     * @return array<string, mixed>|null
     */
    private function findResourceExistsError(array $apiErrors): ?array
    {
        foreach ($apiErrors as $error) {
            if (($error['code'] ?? null) === ResourceExistsException::API_CODE) {
                return $error;
            }
        }

        return null;
    }

    /**
     * Normalise a scalar value to a string, or null when absent or non-scalar
     */
    private function stringOrNull(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        return null;
    }

    /**
     * Parse headers from Guzzle format to flat array
     *
     * @param  array<string, mixed>  $headers
     * @return array<string, mixed>
     */
    private function parseHeaders(array $headers): array
    {
        $parsed = [];
        foreach ($headers as $name => $values) {
            $parsed[$name] = is_array($values) ? implode(', ', $values) : $values;
        }

        return $parsed;
    }

    /**
     * Create exception for specific resource not found
     *
     * @param  array<string, mixed>  $context
     */
    public function createResourceNotFoundException(string $resourceType, string $resourceId, array $context = []): ResourceNotFoundException
    {
        $exceptionClass = match ($resourceType) {
            'card' => CardNotFoundException::class,
            'player' => PlayerNotFoundException::class,
            'set' => SetNotFoundException::class,
            default => ResourceNotFoundException::class
        };

        if ($exceptionClass === ResourceNotFoundException::class) {
            return ResourceNotFoundException::resource($resourceType, $resourceId, $context);
        }

        return $exceptionClass::byId($resourceId, $context);
    }
}
