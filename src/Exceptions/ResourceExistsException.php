<?php

declare(strict_types=1);

namespace CardTechie\TradingCardApiSdk\Exceptions;

/**
 * Exception thrown when a create request duplicates an existing resource
 * (409 Conflict with the JSON:API error code `RESOURCE-EXISTS`).
 *
 * Carries the existing resource's id, type and about link so callers can
 * reuse the record instead of parsing the raw error. Extends
 * ConflictException, so existing `catch (ConflictException)` blocks still
 * catch it.
 */
class ResourceExistsException extends ConflictException
{
    /**
     * The JSON:API error code the API uses for a duplicate create
     */
    public const API_CODE = 'RESOURCE-EXISTS';

    /**
     * The id of the resource that already exists
     */
    protected ?string $existingId = null;

    /**
     * The JSON:API type of the resource that already exists
     */
    protected ?string $existingType = null;

    /**
     * Link to the resource that already exists
     */
    protected ?string $aboutLink = null;

    /**
     * Constructor
     *
     * @param  string  $message  The exception message
     * @param  int  $code  The exception code
     * @param  \Exception|null  $previous  The previous exception
     * @param  string|null  $apiErrorCode  The API error code
     * @param  array<int, array<string, mixed>>  $apiErrors  The API errors array
     * @param  array<string, mixed>  $context  Additional context for debugging
     * @param  string|null  $existingId  The id of the existing resource
     * @param  string|null  $existingType  The JSON:API type of the existing resource
     * @param  string|null  $aboutLink  Link to the existing resource
     */
    public function __construct(
        string $message = 'Resource already exists',
        int $code = 409,
        ?\Exception $previous = null,
        ?string $apiErrorCode = self::API_CODE,
        array $apiErrors = [],
        array $context = [],
        ?string $existingId = null,
        ?string $existingType = null,
        ?string $aboutLink = null
    ) {
        parent::__construct(
            $message,
            $code,
            $previous,
            $apiErrorCode,
            $apiErrors,
            $context
        );

        $this->existingId = $existingId;
        $this->existingType = $existingType;
        $this->aboutLink = $aboutLink;
    }

    /**
     * Get the id of the resource that already exists
     */
    public function getExistingId(): ?string
    {
        return $this->existingId;
    }

    /**
     * Get the JSON:API type of the resource that already exists
     */
    public function getExistingType(): ?string
    {
        return $this->existingType;
    }

    /**
     * Get the link to the resource that already exists
     */
    public function getAboutLink(): ?string
    {
        return $this->aboutLink;
    }

    /**
     * Convert exception to array including the existing resource data
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_merge(parent::toArray(), [
            'existing_id' => $this->existingId,
            'existing_type' => $this->existingType,
            'about_link' => $this->aboutLink,
        ]);
    }
}
