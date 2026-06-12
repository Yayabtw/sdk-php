<?php

declare(strict_types=1);

namespace Apiddress;

/**
 * Official APIddress client.
 *
 * ```php
 * use Apiddress\Client;
 *
 * $client = new Client('YOUR_API_KEY');
 * $result = $client->validateEmail('ada@stripe.com');
 * echo $result->status; // "valid"
 * ```
 *
 * Requires the `curl` extension (enabled by default in most PHP distributions).
 * PHP 8.1+, zero Composer dependencies.
 */
final class Client
{
    private const DEFAULT_BASE_URL  = 'https://api.apiddress.com';
    private const DEFAULT_TIMEOUT   = 10;   // seconds
    private const DEFAULT_MAX_RETRIES = 2;

    private string $apiKey;
    private string $baseUrl;
    private int    $timeout;
    private int    $maxRetries;

    /**
     * @param string $apiKey     Your APIddress API key (sent as x-api-key).
     * @param string $baseUrl    API origin. Defaults to production.
     * @param int    $timeout    Per-request timeout in seconds. Default 10.
     * @param int    $maxRetries Retries on 429/5xx. Default 2.
     *                           Batch creation is never retried.
     *
     * @throws \InvalidArgumentException When $apiKey is empty.
     */
    public function __construct(
        string $apiKey,
        string $baseUrl = self::DEFAULT_BASE_URL,
        int $timeout = self::DEFAULT_TIMEOUT,
        int $maxRetries = self::DEFAULT_MAX_RETRIES,
    ) {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('Apiddress\\Client: an API key string is required');
        }
        $this->apiKey     = $apiKey;
        $this->baseUrl    = rtrim($baseUrl, '/');
        $this->timeout    = $timeout;
        $this->maxRetries = $maxRetries;
    }

    // -------------------------------------------------------------------------
    // Validation
    // -------------------------------------------------------------------------

    /**
     * Validate a single email address. Costs 1 request.
     *
     * @param bool      $checkSmtp      Attempt an SMTP-level deliverability probe. Default false.
     * @param bool|null $allowRoleBased Treat role-based addresses as acceptable. Server default true.
     */
    public function validateEmail(
        string $email,
        bool $checkSmtp = false,
        ?bool $allowRoleBased = null,
    ): ValidateEmailResponse {
        $body = ['email' => $email, 'check_smtp' => $checkSmtp];
        if ($allowRoleBased !== null) {
            $body['allow_role_based'] = $allowRoleBased;
        }
        return ValidateEmailResponse::fromArray(
            $this->request('POST', '/api/v1/validate-email', body: $body),
        );
    }

    /**
     * Validate 1-100 email addresses synchronously. Costs one request per email.
     *
     * @param string[] $emails
     */
    public function validateEmails(
        array $emails,
        bool $checkSmtp = false,
    ): BulkValidateResponse {
        return BulkValidateResponse::fromArray(
            $this->request('POST', '/api/v1/validate-emails', body: [
                'emails'     => $emails,
                'check_smtp' => $checkSmtp,
            ]),
        );
    }

    // -------------------------------------------------------------------------
    // Batch jobs
    // -------------------------------------------------------------------------

    /**
     * Create an asynchronous batch job for 1-5000 email addresses.
     * Never retried automatically (to avoid duplicate jobs).
     *
     * @param string[] $emails
     */
    public function createBatch(
        array $emails,
        ?string $callbackUrl = null,
        bool $checkSmtp = false,
    ): BatchAcceptedResponse {
        $body = ['emails' => $emails, 'check_smtp' => $checkSmtp];
        if ($callbackUrl !== null) {
            $body['callback_url'] = $callbackUrl;
        }
        return BatchAcceptedResponse::fromArray(
            $this->request('POST', '/api/v1/batches', body: $body, retryable: false),
        );
    }

    /**
     * Get the current state (and results, when completed) of a batch job.
     */
    public function getBatch(string $batchId): BatchStatusResponse
    {
        return BatchStatusResponse::fromArray(
            $this->request('GET', '/api/v1/batches/' . rawurlencode($batchId)),
        );
    }

    /**
     * Poll a batch job until it reaches a terminal state ("completed" or "failed").
     *
     * Returns the final state. Throws {@see APIddressError} with code "timeout" if
     * the job is still running after $timeout seconds.
     *
     * @param float $pollInterval Delay between polls in seconds. Default 1.0.
     * @param float $timeout      Give up after this many seconds. Default 60.0.
     *
     * @throws APIddressError
     */
    public function waitForBatch(
        string $batchId,
        float $pollInterval = 1.0,
        float $timeout = 60.0,
    ): BatchStatusResponse {
        $deadline = microtime(true) + $timeout;

        for (;;) {
            $batch = $this->getBatch($batchId);
            if ($batch->status === 'completed' || $batch->status === 'failed') {
                return $batch;
            }
            if (microtime(true) + $pollInterval > $deadline) {
                throw new APIddressError(
                    0,
                    'timeout',
                    sprintf(
                        'Batch %s did not complete within %ss (last status: %s)',
                        $batchId,
                        $timeout,
                        $batch->status,
                    ),
                );
            }
            usleep((int) ($pollInterval * 1_000_000));
        }
    }

    // -------------------------------------------------------------------------
    // Account
    // -------------------------------------------------------------------------

    /**
     * Get the profile (plan, limits, usage) of the authenticated API key.
     */
    public function me(): ApiKeyProfileResponse
    {
        return ApiKeyProfileResponse::fromArray(
            $this->request('GET', '/api/v1/me'),
        );
    }

    /**
     * Get usage for a month ("YYYY-MM"). Defaults to the current month.
     */
    public function usage(?string $month = null): UsageResponse
    {
        $query = $month !== null ? ['month' => $month] : [];
        return UsageResponse::fromArray(
            $this->request('GET', '/api/v1/usage', query: $query),
        );
    }

    /**
     * Service health check. Does not require authentication.
     */
    public function health(): HealthResponse
    {
        return HealthResponse::fromArray(
            $this->request('GET', '/api/v1/health', auth: false),
        );
    }

    // -------------------------------------------------------------------------
    // Transport
    // -------------------------------------------------------------------------

    /**
     * @param array<string,mixed>  $body
     * @param array<string,string> $query
     * @return array<string,mixed>
     *
     * @throws APIddressError
     * @throws \RuntimeException When the curl extension is unavailable.
     */
    private function request(
        string $method,
        string $path,
        array $body = [],
        array $query = [],
        bool $auth = true,
        bool $retryable = true,
    ): array {
        if (!extension_loaded('curl')) {
            throw new \RuntimeException('Apiddress\\Client requires the PHP curl extension');
        }

        $url = $this->baseUrl . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $headers = ['Accept: application/json'];
        if ($auth) {
            $headers[] = 'x-api-key: ' . $this->apiKey;
        }

        $bodyJson = null;
        if ($body !== [] || $method === 'POST') {
            $bodyJson = json_encode($body, JSON_THROW_ON_ERROR);
            $headers[] = 'Content-Type: application/json';
        }

        $maxAttempts = $retryable ? $this->maxRetries + 1 : 1;

        for ($attempt = 0; ; $attempt++) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $this->timeout,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_CUSTOMREQUEST  => $method,
            ]);

            if ($bodyJson !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $bodyJson);
            }

            $responseBody = curl_exec($ch);
            $curlErrno    = curl_errno($ch);
            $httpStatus   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($curlErrno === CURLE_OPERATION_TIMEDOUT) {
                throw new APIddressError(
                    0,
                    'timeout',
                    sprintf('Request to %s timed out after %ds', $path, $this->timeout),
                );
            }

            if ($curlErrno !== CURLE_OK || $responseBody === false) {
                throw new \RuntimeException(sprintf('cURL error on %s: %s', $path, curl_strerror($curlErrno)));
            }

            if ($httpStatus >= 200 && $httpStatus < 300) {
                /** @var array<string,mixed> $decoded */
                $decoded = json_decode((string) $responseBody, true, 512, JSON_THROW_ON_ERROR);
                return $decoded;
            }

            $error        = self::parseErrorEnvelope((string) $responseBody, $httpStatus);
            $shouldRetry  = $attempt + 1 < $maxAttempts && ($httpStatus === 429 || $httpStatus >= 500);
            if (!$shouldRetry) {
                throw $error;
            }
            usleep(self::backoffMicros($attempt));
        }
    }

    /**
     * Exponential backoff with a little jitter: ~250ms, ~500ms, ~1s, capped at 4s.
     */
    private static function backoffMicros(int $attempt): int
    {
        $ms = min(250 * (2 ** $attempt), 4_000) + random_int(0, 99);
        return $ms * 1_000;
    }

    private static function parseErrorEnvelope(string $body, int $httpStatus): APIddressError
    {
        $code    = 'unknown_error';
        $message = sprintf('HTTP %d', $httpStatus);
        $details = null;

        try {
            /** @var array{error?: array{code?: string, message?: string, details?: mixed}} $payload */
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            $envelope = $payload['error'] ?? [];
            $code    = (string) ($envelope['code']    ?? $code);
            $message = (string) ($envelope['message'] ?? $message);
            $details = isset($envelope['details']) && is_array($envelope['details'])
                ? $envelope['details']
                : null;
        } catch (\JsonException) {
            // Non-JSON error body; keep defaults.
        }

        return new APIddressError($httpStatus, $code, $message, $details);
    }
}
