<?php
declare(strict_types=1);

namespace Crustum\MercureBroadcasting\Test\TestCase\Broadcaster;

use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Crustum\Broadcasting\Exception\BroadcastingException;
use Crustum\MercureBroadcasting\Broadcaster\MercureBroadcaster;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionClass;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * MercureBroadcaster Test
 *
 * Tests for the MercureBroadcaster class functionality.
 */
class MercureBroadcasterTest extends TestCase
{
    /**
     * MercureBroadcaster instance for testing.
     *
     * @var \Crustum\MercureBroadcasting\Broadcaster\MercureBroadcaster
     */
    protected MercureBroadcaster $broadcaster;

    /**
     * Mock Hub instance.
     *
     * @var \PHPUnit\Framework\MockObject\MockObject&\Symfony\Component\Mercure\HubInterface
     */
    protected MockObject $mockHub;

    /**
     * Set up test fixtures.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $config = [
            'url' => 'http://localhost:3000/.well-known/mercure',
            'public_url' => 'http://localhost:3000/.well-known/mercure',
            'publisher_secret' => 'test-publisher-secret-key',
            'subscriber_secret' => 'test-subscriber-secret-key',
            'algorithm' => 'hmac.sha256',
            'token_expires_in' => 7200,
        ];

        $this->mockHub = $this->createMock(HubInterface::class);
        $this->broadcaster = $this->createMockBroadcaster($config);
    }

    /**
     * Tear down test fixtures.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        unset($this->broadcaster, $this->mockHub);
        parent::tearDown();
    }

    /**
     * Create a mock MercureBroadcaster with mocked Hub.
     *
     * @param array<string, mixed> $config Configuration array
     * @return \Crustum\MercureBroadcasting\Broadcaster\MercureBroadcaster
     */
    protected function createMockBroadcaster(array $config): MercureBroadcaster
    {
        $broadcaster = new MercureBroadcaster($config);

        $reflection = new ReflectionClass($broadcaster);
        $hubProperty = $reflection->getProperty('hub');
        $hubProperty->setAccessible(true);
        $hubProperty->setValue($broadcaster, $this->mockHub);

        return $broadcaster;
    }

    /**
     * Test constructor with valid configuration
     *
     * @return void
     */
    public function testConstructor(): void
    {
        $config = [
            'url' => 'http://localhost:3000/.well-known/mercure',
            'public_url' => 'http://localhost:3000/.well-known/mercure',
            'publisher_secret' => 'test-publisher-secret-key',
            'subscriber_secret' => 'test-subscriber-secret-key',
            'algorithm' => 'hmac.sha256',
            'token_expires_in' => 3600,
        ];

        $broadcaster = new MercureBroadcaster($config);

        $this->assertInstanceOf(MercureBroadcaster::class, $broadcaster);
        $this->assertEquals('http://localhost:3000/.well-known/mercure', $broadcaster->getConfig()['url']);
        $this->assertEquals('test-publisher-secret-key', $broadcaster->getConfig()['publisher_secret']);
        $this->assertEquals('test-subscriber-secret-key', $broadcaster->getConfig()['subscriber_secret']);
        $this->assertEquals('hmac.sha256', $broadcaster->getConfig()['algorithm']);
        $this->assertEquals(3600, $broadcaster->getConfig()['token_expires_in']);
    }

    /**
     * Test constructor with missing publisher_secret
     *
     * @return void
     */
    public function testConstructorWithMissingPublisherSecret(): void
    {
        $this->expectException(BroadcastingException::class);
        $this->expectExceptionMessage('Mercure configuration \'publisher_secret\' is required.');

        new MercureBroadcaster([
            'url' => 'http://localhost:3000/.well-known/mercure',
            'subscriber_secret' => 'test-subscriber-secret',
        ]);
    }

    /**
     * Test constructor with missing subscriber_secret
     *
     * @return void
     */
    public function testConstructorWithMissingSubscriberSecret(): void
    {
        $this->expectException(BroadcastingException::class);
        $this->expectExceptionMessage('Mercure configuration \'subscriber_secret\' is required.');

        new MercureBroadcaster([
            'url' => 'http://localhost:3000/.well-known/mercure',
            'publisher_secret' => 'test-publisher-secret',
        ]);
    }

    /**
     * Test constructor with missing URL
     *
     * @return void
     */
    public function testConstructorWithMissingUrl(): void
    {
        $this->expectException(BroadcastingException::class);
        $this->expectExceptionMessage('Mercure configuration \'api_url\' is required.');

        new MercureBroadcaster([
            'publisher_secret' => 'test-publisher-secret',
            'subscriber_secret' => 'test-subscriber-secret',
        ]);
    }

    /**
     * Test constructor with default values
     *
     * @return void
     */
    public function testConstructorWithDefaults(): void
    {
        $config = [
            'url' => 'http://localhost:3000/.well-known/mercure',
            'publisher_secret' => 'test-publisher-secret',
            'subscriber_secret' => 'test-subscriber-secret',
        ];

        $broadcaster = new MercureBroadcaster($config);

        $finalConfig = $broadcaster->getConfig();
        $this->assertEquals('hmac.sha256', $finalConfig['algorithm'] ?? 'hmac.sha256');
        $this->assertEquals(7200, $finalConfig['token_expires_in'] ?? 7200);
    }

    /**
     * Test getName method
     *
     * @return void
     */
    public function testGetName(): void
    {
        $this->assertEquals('mercure', $this->broadcaster->getName());
    }

    /**
     * Test supportsChannelType method
     *
     * @return void
     */
    public function testSupportsChannelType(): void
    {
        $this->assertTrue($this->broadcaster->supportsChannelType('public'));
        $this->assertTrue($this->broadcaster->supportsChannelType('private'));
        $this->assertFalse($this->broadcaster->supportsChannelType('presence'));
        $this->assertFalse($this->broadcaster->supportsChannelType('invalid'));
        $this->assertFalse($this->broadcaster->supportsChannelType(''));
    }

    /**
     * Test auth method with missing channel name
     *
     * @return void
     */
    public function testAuthWithMissingChannelName(): void
    {
        $request = new ServerRequest();

        $this->expectException(BroadcastingException::class);
        $this->expectExceptionMessage('Missing required parameter: channel_names');

        $this->broadcaster->auth($request);
    }

    /**
     * Test validAuthenticationResponse method
     *
     * @return void
     */
    public function testValidAuthenticationResponse(): void
    {
        $this->mockHub->method('getPublicUrl')
            ->willReturn('http://localhost:3000/.well-known/mercure');

        $request = new ServerRequest();
        $request = $request->withParsedBody(['channel_names' => ['private-chat.1']]);

        $broadcaster = $this->getMockBuilder(MercureBroadcaster::class)
            ->setConstructorArgs([[
                'url' => 'http://localhost:3000/.well-known/mercure',
                'publisher_secret' => 'test-very-very-long-publisher-secret-key',
                'subscriber_secret' => 'test-very-very-long-subscriber-secret-key',
            ]])
            ->onlyMethods(['getChannelNamesFromRequest', 'retrieveUserFromRequest'])
            ->getMock();

        $reflection = new ReflectionClass($broadcaster);
        $hubProperty = $reflection->getProperty('hub');
        $hubProperty->setAccessible(true);
        $hubProperty->setValue($broadcaster, $this->mockHub);

        $broadcaster->method('getChannelNamesFromRequest')
            ->willReturn(['private-chat.1']);

        $broadcaster->method('retrieveUserFromRequest')
            ->willReturn(['id' => 123, 'name' => 'Test User']);

        $result = $broadcaster->validAuthenticationResponse($request, ['private-chat.1']);

        $this->assertArrayHasKey('token', $result);
        $this->assertArrayHasKey('mercure_url', $result);
        $this->assertArrayHasKey('topics', $result);
        $this->assertArrayHasKey('expires_in', $result);
        $this->assertEquals('http://localhost:3000/.well-known/mercure', $result['mercure_url']);
        $this->assertContains('private-chat.1', $result['topics']);
        $this->assertIsString($result['token']);
    }

    /**
     * Test validAuthenticationResponse without user
     *
     * @return void
     */
    public function testValidAuthenticationResponseWithoutUser(): void
    {
        $request = new ServerRequest();
        $request = $request->withParsedBody(['channel_names' => ['private-chat.1']]);

        $broadcaster = $this->getMockBuilder(MercureBroadcaster::class)
            ->setConstructorArgs([[
                'url' => 'http://localhost:3000/.well-known/mercure',
                'publisher_secret' => 'test-publisher-secret-key',
                'subscriber_secret' => 'test-subscriber-secret-key',
            ]])
            ->onlyMethods(['getChannelNameFromRequest', 'retrieveUserFromRequest'])
            ->getMock();

        $broadcaster->method('getChannelNameFromRequest')
            ->willReturn('private-chat.1');

        $broadcaster->method('retrieveUserFromRequest')
            ->willReturn(null);

        $this->expectException(BroadcastingException::class);
        $this->expectExceptionMessage('No channels provided for authentication.');

        $broadcaster->validAuthenticationResponse($request, []);
    }

    /**
     * Test broadcast method with valid channels
     *
     * @return void
     */
    public function testBroadcast(): void
    {
        $channels = ['test-channel'];
        $event = 'test-event';
        $payload = ['data' => 'test-data'];

        $this->mockHub->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update) {
                $topics = $update->getTopics();
                $data = json_decode($update->getData(), true);

                return is_array($topics) && in_array('test-channel', $topics)
                    && isset($data['event']) && $data['event'] === 'test-event'
                    && isset($data['data']) && $data['data'] === ['data' => 'test-data']
                    && isset($data['channel']) && $data['channel'] === 'test-channel'
                    && $update->isPrivate() === false;
            }))
            ->willReturn('');

        $this->broadcaster->broadcast($channels, $event, $payload);
    }

    /**
     * Test broadcast method with private channel
     *
     * @return void
     */
    public function testBroadcastWithPrivateChannel(): void
    {
        $channels = ['private-chat.1'];
        $event = 'MessageSent';
        $payload = ['message' => 'Hello'];

        $this->mockHub->expects($this->once())
            ->method('publish')
            ->with($this->callback(function (Update $update) {
                $topics = $update->getTopics();
                $data = json_decode($update->getData(), true);

                return is_array($topics) && in_array('private-chat.1', $topics)
                    && isset($data['channel']) && $data['channel'] === 'private-chat.1'
                    && $update->isPrivate() === true;
            }))
            ->willReturn('');

        $this->broadcaster->broadcast($channels, $event, $payload);
    }

    /**
     * Test broadcast method with multiple channels
     *
     * @return void
     */
    public function testBroadcastWithMultipleChannels(): void
    {
        $channels = ['channel1', 'private-channel2', 'channel3'];
        $event = 'multi-channel-event';
        $payload = ['message' => 'Hello World'];

        $this->mockHub->expects($this->exactly(3))
            ->method('publish')
            ->willReturn('');

        $this->broadcaster->broadcast($channels, $event, $payload);
    }

    /**
     * Test broadcast method with empty channels
     *
     * @return void
     */
    public function testBroadcastWithEmptyChannels(): void
    {
        $channels = [];
        $event = 'test-event';
        $payload = ['data' => 'test-data'];

        $this->mockHub->expects($this->never())
            ->method('publish');

        $this->broadcaster->broadcast($channels, $event, $payload);
    }

    /**
     * Test isPrivateChannel method
     *
     * @return void
     */
    public function testIsPrivateChannel(): void
    {
        $reflection = new ReflectionClass($this->broadcaster);
        $method = $reflection->getMethod('isPrivateChannel');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($this->broadcaster, 'private-chat.1'));
        $this->assertFalse($method->invoke($this->broadcaster, 'public-channel'));
        $this->assertFalse($method->invoke($this->broadcaster, 'channel'));
    }

    /**
     * Test getHub method
     *
     * @return void
     */
    public function testGetHub(): void
    {
        $hub = $this->broadcaster->getHub();
        $this->assertInstanceOf(HubInterface::class, $hub);
    }
}
