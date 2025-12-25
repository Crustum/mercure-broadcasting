<?php
declare(strict_types=1);

namespace Crustum\MercureBroadcasting\Broadcaster;

use Crustum\Broadcasting\Broadcaster\BaseBroadcaster;
use Crustum\Broadcasting\Channel\ChannelInterface;
use Crustum\Broadcasting\Exception\BroadcastingException;
use Crustum\Broadcasting\Exception\InvalidChannelException;
use Exception;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Mercure\Exception\RuntimeException;
use Symfony\Component\Mercure\Hub;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\FactoryTokenProvider;
use Symfony\Component\Mercure\Jwt\LcobucciFactory;
use Symfony\Component\Mercure\Update;

/**
 * Mercure Broadcaster
 *
 * Broadcasting implementation for Mercure Hub using Server-Sent Events (SSE).
 * Fully delegates to Symfony Mercure components for HTTP communication and JWT token management.
 *
 * @package Crustum\MercureBroadcasting\Broadcaster
 */
class MercureBroadcaster extends BaseBroadcaster
{
    /**
     * Symfony Mercure Hub instance.
     *
     * @var \Symfony\Component\Mercure\HubInterface
     */
    protected HubInterface $hub;

    /**
     * JWT token factory for subscriber tokens.
     *
     * @var \Symfony\Component\Mercure\Jwt\LcobucciFactory
     */
    protected LcobucciFactory $tokenFactory;

    /**
     * Constructor.
     *
     * @param array<string, mixed> $config Mercure configuration
     * @throws \Crustum\Broadcasting\Exception\BroadcastingException
     */
    public function __construct(array $config = [])
    {
        parent::__construct($config);

        if (!isset($config['publisher_secret']) || empty($config['publisher_secret'])) {
            throw new BroadcastingException('Mercure configuration \'publisher_secret\' is required.', 500);
        }

        if (!isset($config['subscriber_secret']) || empty($config['subscriber_secret'])) {
            throw new BroadcastingException('Mercure configuration \'subscriber_secret\' is required.', 500);
        }

        $apiUrl = $config['api_url'] ?? $config['url'] ?? null;
        if (empty($apiUrl)) {
            throw new BroadcastingException('Mercure configuration \'api_url\' is required.', 500);
        }

        $algorithm = $config['algorithm'] ?? 'hmac.sha256';
        $tokenExpiresIn = $config['token_expires_in'] ?? 7200;

        $publisherFactory = new LcobucciFactory(
            $config['publisher_secret'],
            $algorithm,
            $tokenExpiresIn,
        );

        $this->tokenFactory = new LcobucciFactory(
            $config['subscriber_secret'],
            $algorithm,
            $tokenExpiresIn,
        );

        $publisherProvider = new FactoryTokenProvider(
            $publisherFactory,
            [],
            ['*'],
        );

        $this->hub = new Hub(
            $apiUrl,
            $publisherProvider,
            $this->tokenFactory,
            $config['public_url'] ?? null,
        );
    }

    /**
     * Authenticate a request for one or more channels.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request HTTP request
     * @return array<string, mixed> Authentication result
     * @throws \Crustum\Broadcasting\Exception\BroadcastingException
     * @throws \Crustum\Broadcasting\Exception\InvalidChannelException
     */
    public function auth(ServerRequestInterface $request): array
    {
        $channelNames = $this->getChannelNamesFromRequest($request);

        if (empty($channelNames)) {
            throw new BroadcastingException('Missing required parameter: channel_names', 400);
        }

        return $this->verifyUserCanAccessChannels($request, $channelNames);
    }

    /**
     * Return the valid authentication response.
     *
     * For Mercure, returns JWT token instead of Pusher signature.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request HTTP request
     * @param mixed $result Authentication result - array of channel names
     * @return array<string, mixed>
     * @throws \Crustum\Broadcasting\Exception\BroadcastingException
     */
    public function validAuthenticationResponse(ServerRequestInterface $request, mixed $result): array
    {
        $channelNames = [];

        if (is_array($result)) {
            $channelNames = $result;
        } elseif (is_string($result)) {
            $channelNames = [$result];
        } else {
            $channelNames = $this->getChannelNamesFromRequest($request);
        }

        if (empty($channelNames)) {
            throw new BroadcastingException('No channels provided for authentication.', 400);
        }

        $firstChannel = $channelNames[0] ?? null;
        if ($firstChannel === null) {
            throw new BroadcastingException('No channels provided for authentication.', 400);
        }

        $user = $this->retrieveUserFromRequest($request, $firstChannel);

        foreach ($channelNames as $channel) {
            $isPrivate = $this->isPrivateChannel($channel);
            if ($isPrivate && !$user) {
                throw new BroadcastingException("User not authenticated for private channel: {$channel}", 403);
            }
        }

        $allTopics = array_unique($channelNames);

        $additionalClaims = [];
        if (is_array($user) && isset($user['id'])) {
            $additionalClaims['user_id'] = $user['id'];
        }

        $token = $this->tokenFactory->create(
            $allTopics,
            [],
            $additionalClaims,
        );

        return [
            'token' => $token,
            'mercure_url' => $this->hub->getPublicUrl(),
            'topics' => $allTopics,
            'expires_in' => $this->config['token_expires_in'] ?? 7200,
        ];
    }

    /**
     * Broadcast a message to channels.
     *
     * @param array<string> $channels Channel names
     * @param string $event Event name
     * @param array<string, mixed> $payload Message payload
     * @return void
     */
    public function broadcast(array $channels, string $event, array $payload = []): void
    {
        $channels = $this->formatChannels($channels);

        if (empty($channels)) {
            return;
        }

        foreach ($channels as $channel) {
            $isPrivate = $this->isPrivateChannel($channel);

            $data = json_encode([
                'event' => $event,
                'data' => $payload,
                'channel' => $channel,
            ]);

            $update = new Update(
                $channel,
                $data,
                $isPrivate,
            );

            try {
                $this->hub->publish($update);
            } catch (RuntimeException $e) {
                $hubUrl = $this->config['api_url'] ?? 'unknown';
                $previous = $e->getPrevious();
                $previousMessage = $previous ? $previous->getMessage() : 'Unknown error';

                throw new BroadcastingException(
                    sprintf(
                        'Failed to publish to Mercure hub at %s: %s. Original error: %s',
                        $hubUrl,
                        $e->getMessage(),
                        $previousMessage,
                    ),
                    500,
                    $e,
                );
            }
        }
    }

    /**
     * Get the broadcaster name.
     *
     * @return string
     */
    public function getName(): string
    {
        return 'mercure';
    }

    /**
     * Check if broadcaster supports the given channel type.
     *
     * @param string $channelType Channel type
     * @return bool
     */
    public function supportsChannelType(string $channelType): bool
    {
        return in_array($channelType, ['public', 'private']);
    }

    /**
     * Check if channel is private.
     *
     * @param string $channel Channel name
     * @return bool
     */
    protected function isPrivateChannel(string $channel): bool
    {
        return str_starts_with($channel, 'private-');
    }

    /**
     * Get channel names from request.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request HTTP request
     * @return array<string> Array of channel names
     */
    protected function getChannelNamesFromRequest(ServerRequestInterface $request): array
    {
        $data = $request->getParsedBody() ?? [];

        if (isset($data['channel_names']) && is_array($data['channel_names'])) {
            return array_filter($data['channel_names'], function ($channel) {
                return !empty($channel) && is_string($channel);
            });
        }

        return [];
    }

    /**
     * Verify user can access multiple channels.
     *
     * Overrides base class to support multiple channels in a single request.
     * Base class method (verifyUserCanAccessChannel) handles single channel and returns early.
     * This method validates all channels, then returns authentication response with all channel names.
     *
     * Key differences from base class:
     * 1. Accepts array of channels instead of single channel
     * 2. Validates ALL channels before returning (base class returns on first match)
     * 3. Passes channel names array to validAuthenticationResponse (base class passes callback result)
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request HTTP request
     * @param array<string> $channelNames Channel names
     * @return array<string, mixed> Authentication result
     * @throws \Crustum\Broadcasting\Exception\BroadcastingException
     * @throws \Crustum\Broadcasting\Exception\InvalidChannelException
     */
    protected function verifyUserCanAccessChannels(ServerRequestInterface $request, array $channelNames): array
    {
        foreach ($channelNames as $channelName) {
            foreach ($this->channels as $pattern => $callback) {
                if (!$this->channelNameMatchesPattern($channelName, $pattern)) {
                    continue;
                }

                $user = $this->retrieveUserFromRequest($request, $channelName);

                if (is_string($callback) && class_exists($callback)) {
                    $channelHandler = new $callback();
                    if ($channelHandler instanceof ChannelInterface) {
                        $model = $this->resolveModelFromChannel($pattern, $channelName);
                        $result = $channelHandler->join($user, $model);
                    } else {
                        throw new Exception("Channel class {$callback} must implement ChannelInterface");
                    }
                } else {
                    $handler = $this->normalizeChannelHandlerToCallable($callback);
                    $channelKeys = $this->extractChannelKeys($pattern, $channelName);

                    $parameters = [];
                    foreach ($channelKeys as $key => $value) {
                        if (!is_numeric($key)) {
                            $parameters[] = $value;
                        }
                    }

                    $result = $handler($user, ...$parameters);
                }

                if ($result === false) {
                    throw InvalidChannelException::unauthorized($channelName);
                }

                break;
            }
        }

        return $this->validAuthenticationResponse($request, $channelNames);
    }

    /**
     * Get Symfony Hub instance.
     *
     * @return \Symfony\Component\Mercure\HubInterface
     */
    public function getHub(): HubInterface
    {
        return $this->hub;
    }
}
