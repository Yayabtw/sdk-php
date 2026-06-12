<?php

declare(strict_types=1);

namespace Apiddress;

/**
 * Response models for the APIddress API.
 *
 * Hand-mapped 1:1 from the OpenAPI 3.1 contract (backend/openapi.yaml).
 * Property names match the wire format exactly.
 */

/**
 * Individual checks performed on an email address.
 */
final class ValidationChecks
{
    public function __construct(
        public readonly bool $syntax,
        public readonly bool $domain_exists,
        public readonly bool $mx,
        /** null when the SMTP probe was skipped or inconclusive. */
        public readonly ?bool $smtp,
        public readonly bool $disposable,
        public readonly bool $role_based,
        public readonly bool $free_provider,
        /** null when not determined. */
        public readonly ?bool $catch_all,
        public readonly bool $typo,
        /** "low" | "medium" | "high" | null */
        public readonly ?string $spam_trap_risk,
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            syntax: (bool) $data['syntax'],
            domain_exists: (bool) $data['domain_exists'],
            mx: (bool) $data['mx'],
            smtp: isset($data['smtp']) ? (bool) $data['smtp'] : null,
            disposable: (bool) $data['disposable'],
            role_based: (bool) $data['role_based'],
            free_provider: (bool) $data['free_provider'],
            catch_all: isset($data['catch_all']) ? (bool) $data['catch_all'] : null,
            typo: (bool) $data['typo'],
            spam_trap_risk: isset($data['spam_trap_risk']) ? (string) $data['spam_trap_risk'] : null,
        );
    }
}

/**
 * Result of validating a single email address.
 */
final class ValidateEmailResponse
{
    public function __construct(
        public readonly string $email,
        public readonly string $normalized_email,
        /** "valid" | "invalid" | "risky" | "disposable" | "unknown" */
        public readonly string $status,
        public readonly bool $valid,
        /** Confidence score between 0 and 1. */
        public readonly float $score,
        /** Machine-readable reason, e.g. "accepted_email", "invalid_syntax". */
        public readonly string $reason,
        /** Suggested correction for typo-like addresses, or null. */
        public readonly ?string $suggestion,
        public readonly ValidationChecks $checks,
        public readonly ?string $provider,
        public readonly string $created_at,
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            email: (string) $data['email'],
            normalized_email: (string) $data['normalized_email'],
            status: (string) $data['status'],
            valid: (bool) $data['valid'],
            score: (float) $data['score'],
            reason: (string) $data['reason'],
            suggestion: isset($data['suggestion']) ? (string) $data['suggestion'] : null,
            checks: ValidationChecks::fromArray($data['checks']),
            provider: isset($data['provider']) ? (string) $data['provider'] : null,
            created_at: (string) $data['created_at'],
        );
    }
}

/**
 * Result of a synchronous bulk validation.
 */
final class BulkValidateResponse
{
    /** @param ValidateEmailResponse[] $results */
    public function __construct(
        public readonly int $count,
        public readonly array $results,
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            count: (int) $data['count'],
            results: array_map(
                static fn(array $item) => ValidateEmailResponse::fromArray($item),
                $data['results'],
            ),
        );
    }
}

/**
 * Returned when an asynchronous batch job is accepted (HTTP 202).
 */
final class BatchAcceptedResponse
{
    public function __construct(
        public readonly string $batch_id,
        /** Always "pending" on acceptance. */
        public readonly string $status,
        public readonly int $submitted_count,
        public readonly string $created_at,
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            batch_id: (string) $data['batch_id'],
            status: (string) $data['status'],
            submitted_count: (int) $data['submitted_count'],
            created_at: (string) $data['created_at'],
        );
    }
}

/**
 * Current state of an asynchronous batch job.
 */
final class BatchStatusResponse
{
    /** @param ValidateEmailResponse[]|null $results */
    public function __construct(
        public readonly string $batch_id,
        /** "pending" | "processing" | "completed" | "failed" */
        public readonly string $status,
        public readonly int $submitted_count,
        public readonly int $processed_count,
        public readonly string $created_at,
        public readonly ?string $completed_at,
        /** Per-email results once the batch is completed, otherwise null. */
        public readonly ?array $results,
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        $rawResults = $data['results'] ?? null;
        return new self(
            batch_id: (string) $data['batch_id'],
            status: (string) $data['status'],
            submitted_count: (int) $data['submitted_count'],
            processed_count: (int) $data['processed_count'],
            created_at: (string) $data['created_at'],
            completed_at: isset($data['completed_at']) ? (string) $data['completed_at'] : null,
            results: $rawResults === null
                ? null
                : array_map(
                    static fn(array $item) => ValidateEmailResponse::fromArray($item),
                    $rawResults,
                ),
        );
    }
}

/**
 * Profile of the authenticated API key.
 */
final class ApiKeyProfileResponse
{
    public function __construct(
        public readonly string $id,
        public readonly string $email,
        /** "free" | "paid" | "enterprise" */
        public readonly string $plan,
        public readonly bool $is_active,
        public readonly int $requests_limit,
        public readonly int $requests_used,
        public readonly string $created_at,
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) $data['id'],
            email: (string) $data['email'],
            plan: (string) $data['plan'],
            is_active: (bool) $data['is_active'],
            requests_limit: (int) $data['requests_limit'],
            requests_used: (int) $data['requests_used'],
            created_at: (string) $data['created_at'],
        );
    }
}

/**
 * Monthly usage for the authenticated API key.
 */
final class UsageResponse
{
    public function __construct(
        /** Month in YYYY-MM format. */
        public readonly string $month,
        public readonly int $requests_used,
        public readonly int $requests_limit,
        public readonly int $remaining,
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            month: (string) $data['month'],
            requests_used: (int) $data['requests_used'],
            requests_limit: (int) $data['requests_limit'],
            remaining: (int) $data['remaining'],
        );
    }
}

/**
 * Service health payload.
 */
final class HealthResponse
{
    public function __construct(
        public readonly string $status,
        public readonly string $timestamp,
        public readonly string $version,
    ) {}

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            status: (string) $data['status'],
            timestamp: (string) $data['timestamp'],
            version: (string) $data['version'],
        );
    }
}
