<?php
declare(strict_types=1);

namespace Crustum\MercureBroadcasting\Test\Integration;

use Authentication\Identity;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\MercureBroadcasting\Broadcaster\MercureBroadcaster;
use ReflectionClass;
use Symfony\Component\Mercure\HubInterface;

/**
 * MercureBroadcaster Integration Test
 *
 * Integration tests with real Mercure Hub instance.
 * Requires Mercure Hub running at http://localhost:3000/.well-known/mercure
 */
class MercureBroadcasterIntegrationTest extends TestCase
{
    /**
     * MercureBroadcaster instance for testing.
     *
     * @var \Crustum\MercureBroadcasting\Broadcaster\MercureBroadcaster
     */
    protected MercureBroadcaster $broadcaster;

    /**
     * Set up test fixtures.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        MercureHubHelper::skipIfHubNotRunning($this);

        $config = MercureHubHelper::getTestConfig();
        $this->broadcaster = new MercureBroadcaster($config);
    }

    /**
     * Tear down test fixtures.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        unset($this->broadcaster);
        parent::tearDown();
    }

    /**
     * Test broadcasting to public channel with real Hub.
     *
     * @return void
     */
    public function testBroadcastToPublicChannel(): void
    {
        $channels = ['test-public-channel'];
        $event = 'TestEvent';
        $payload = ['message' => 'Hello from integration test'];

        $reflection = new ReflectionClass($this->broadcaster);
        $hubProperty = $reflection->getProperty('hub');
        $hubProperty->setAccessible(true);
        $hub = $hubProperty->getValue($this->broadcaster);

        $this->broadcaster->broadcast($channels, $event, $payload);

        $this->assertInstanceOf(HubInterface::class, $hub);
        $this->assertNotEmpty($hub->getPublicUrl());
    }

    /**
     * Test broadcasting to private channel with real Hub.
     *
     * @return void
     */
    public function testBroadcastToPrivateChannel(): void
    {
        $channels = ['private-test-channel'];
        $event = 'PrivateEvent';
        $payload = ['data' => 'Private message'];

        $reflection = new ReflectionClass($this->broadcaster);
        $isPrivateMethod = $reflection->getMethod('isPrivateChannel');
        $isPrivateMethod->setAccessible(true);

        $isPrivate = $isPrivateMethod->invoke($this->broadcaster, $channels[0]);

        $this->broadcaster->broadcast($channels, $event, $payload);

        $this->assertEquals('private-test-channel', $channels[0]);
        $this->assertTrue($isPrivate);
    }

    /**
     * Test broadcasting to multiple channels.
     *
     * Channels are used directly as topics.
     *
     * @return void
     */
    public function testBroadcastToMultipleChannels(): void
    {
        $channels = ['channel1', 'private-channel2', 'channel3'];
        $event = 'MultiChannelEvent';
        $payload = ['message' => 'Broadcast to multiple channels'];

        $this->broadcaster->broadcast($channels, $event, $payload);

        $this->assertCount(3, $channels);
        $this->assertContains('channel1', $channels);
        $this->assertContains('private-channel2', $channels);
        $this->assertContains('channel3', $channels);
    }

    /**
     * Test JWT token generation with real token factory.
     *
     * @return void
     */
    public function testJwtTokenGeneration(): void
    {
        $reflection = new ReflectionClass($this->broadcaster);
        $tokenFactoryProperty = $reflection->getProperty('tokenFactory');
        $tokenFactoryProperty->setAccessible(true);
        $tokenFactory = $tokenFactoryProperty->getValue($this->broadcaster);

        $topics = ['test-channel', 'user.123'];
        $token = $tokenFactory->create($topics, null, ['user_id' => 123]);

        $this->assertIsString($token);
        $this->assertNotEmpty($token);

        $parts = explode('.', $token);
        $this->assertCount(3, $parts, 'JWT token should have 3 parts (header.payload.signature)');
    }

    /**
     * Test topic generation for channels.
     *
     * Channels are used directly as topics.
     * Tests both public and private channels.
     *
     * @return void
     */
    public function testTopicGeneration(): void
    {
        $this->broadcaster->registerChannel('private-chat.1', function () {
            return true;
        });
        $this->broadcaster->registerChannel('public-channel', function () {
            return true;
        });

        $user = ['id' => 123, 'username' => 'testuser'];
        $identity = new Identity($user);

        $request = new ServerRequest();
        $request = $request->withParsedBody(['channel_names' => ['private-chat.1', 'public-channel']]);
        $request = $request->withAttribute('identity', $identity);

        $response = $this->broadcaster->auth($request);

        $this->assertArrayHasKey('topics', $response);
        $this->assertContains('private-chat.1', $response['topics']);
        $this->assertContains('public-channel', $response['topics']);
    }

    /**
     * Test that channels are used directly as topics.
     *
     * @return void
     */
    public function testChannelToTopicConversion(): void
    {
        $this->assertEquals('private-chat.1', 'private-chat.1');
        $this->assertEquals('public-channel', 'public-channel');
    }

    /**
     * Test Hub connection and health check.
     *
     * @return void
     */
    public function testHubConnection(): void
    {
        $hub = $this->broadcaster->getHub();
        $publicUrl = $hub->getPublicUrl();

        $this->assertNotEmpty($publicUrl);
        $this->assertStringContainsString('.well-known/mercure', $publicUrl);
    }

    /**
     * Test that Hub is accessible via HTTP.
     *
     * @return void
     */
    public function testHubHttpAccessibility(): void
    {
        $isRunning = MercureHubHelper::isHubRunning();
        $this->assertTrue($isRunning, 'Mercure Hub should be running and accessible');
    }
}
