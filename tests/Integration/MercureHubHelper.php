<?php
declare(strict_types=1);

namespace Crustum\MercureBroadcasting\Test\Integration;

/**
 * Mercure Hub Helper
 *
 * Helper class for integration tests with standalone Mercure Hub.
 * Manages connection to local Mercure Hub instance.
 */
class MercureHubHelper
{
    /**
     * Default Mercure Hub URL for local testing.
     *
     * @var string
     */
    public const DEFAULT_HUB_URL = 'http://localhost:3000/.well-known/mercure';

    /**
     * Default JWT secret for testing.
     * Must match MERCURE_PUBLISHER_JWT_KEY in Mercure Hub configuration.
     *
     * @var string
     */
    public const DEFAULT_JWT_SECRET = '!ChangeThisMercureHubJWTSecretKey!';

    /**
     * Check if Mercure Hub is running and accessible.
     *
     * @param string $url Hub URL
     * @return bool
     */
    public static function isHubRunning(string $url = self::DEFAULT_HUB_URL): bool
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 2);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_NOBODY, true);

        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $httpCode >= 200 && $httpCode < 500;
    }

    /**
     * Get test configuration for Mercure broadcaster.
     *
     * @param string $hubUrl Hub URL
     * @param string $jwtSecret JWT secret
     * @return array<string, mixed>
     */
    public static function getTestConfig(
        string $hubUrl = self::DEFAULT_HUB_URL,
        string $jwtSecret = self::DEFAULT_JWT_SECRET,
    ): array {
        return [
            'url' => $hubUrl,
            'public_url' => $hubUrl,
            'publisher_secret' => $jwtSecret,
            'subscriber_secret' => $jwtSecret,
            'algorithm' => 'hmac.sha256',
            'token_expires_in' => 7200,
        ];
    }

    /**
     * Skip test if Mercure Hub is not running.
     *
     * @param \PHPUnit\Framework\TestCase $testCase Test case instance
     * @param string $url Hub URL
     * @return void
     */
    public static function skipIfHubNotRunning($testCase, string $url = self::DEFAULT_HUB_URL): void
    {
        if (!self::isHubRunning($url)) {
            $testCase->markTestSkipped(
                'Mercure Hub is not running. ' .
                'Please start Mercure Hub at ' . $url . ' before running integration tests.',
            );
        }
    }
}
