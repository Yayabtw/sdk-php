<?php

declare(strict_types=1);

namespace Apiddress\Tests;

use Apiddress\APIddressError;
use Apiddress\Client;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests — require a live backend.
 *
 * Set APIDDRESS_BASE_URL and APIDDRESS_API_KEY before running:
 *
 *   APIDDRESS_BASE_URL=http://localhost:3000 APIDDRESS_API_KEY=test_key_local_dev \
 *     vendor/bin/phpunit
 */
final class ClientTest extends TestCase
{
    private static function makeClient(): Client
    {
        $baseUrl = getenv('APIDDRESS_BASE_URL') ?: 'https://api.apiddress.com';
        $apiKey  = getenv('APIDDRESS_API_KEY')  ?: '';

        if ($apiKey === '') {
            self::markTestSkipped('APIDDRESS_API_KEY is not set');
        }

        return new Client($apiKey, $baseUrl);
    }

    public function testConstructorRejectsEmptyKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Client('');
    }

    public function testHealth(): void
    {
        $client = self::makeClient();
        $health = $client->health();

        self::assertSame('ok', $health->status);
        self::assertNotEmpty($health->timestamp);
        self::assertNotEmpty($health->version);
    }

    public function testValidateEmail(): void
    {
        $client = self::makeClient();
        $result = $client->validateEmail('test@example.com');

        self::assertContains($result->status, ['valid', 'invalid', 'risky', 'disposable', 'unknown']);
        self::assertIsFloat($result->score);
        self::assertNotEmpty($result->reason);
    }

    public function testValidateEmails(): void
    {
        $client = self::makeClient();
        $response = $client->validateEmails(['a@example.com', 'b@example.com']);

        self::assertSame(2, $response->count);
        self::assertCount(2, $response->results);
    }

    public function testMe(): void
    {
        $client = self::makeClient();
        $profile = $client->me();

        self::assertNotEmpty($profile->id);
        self::assertContains($profile->plan, ['free', 'paid', 'enterprise']);
    }

    public function testUsageCurrentMonth(): void
    {
        $client = self::makeClient();
        $usage = $client->usage();

        self::assertMatchesRegularExpression('/^\d{4}-\d{2}$/', $usage->month);
        self::assertGreaterThanOrEqual(0, $usage->requests_used);
    }

    public function testAPIddressErrorProperties(): void
    {
        $err = new APIddressError(429, 'quota_exceeded', 'Limit hit', ['requests_used' => 100]);

        self::assertSame(429, $err->status);
        self::assertSame('quota_exceeded', $err->code);
        self::assertSame('Limit hit', $err->getMessage());
        self::assertSame(['requests_used' => 100], $err->details);
    }
}
