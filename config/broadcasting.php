<?php
declare(strict_types=1);


/**
 * Mercure Broadcasting Plugin Configuration
 *
 * This file contains the default configuration for the Mercure Broadcasting plugin.
 * You can override these settings in your application's config/app.php file.
 */

return [
    'Broadcasting' => [
        /**
         * Default broadcasting driver
         */
        'default' => env('BROADCASTING_DRIVER', 'mercure'),

        /**
         * Mercure connection configuration
         */
        'mercure' => [
            'driver' => 'mercure',
            'url' => env('MERCURE_URL', 'http://localhost:3000/.well-known/mercure'),
            'public_url' => env('MERCURE_PUBLIC_URL', 'http://localhost:3000/.well-known/mercure'),
            'publisher_secret' => env('MERCURE_PUBLISHER_SECRET', 'your-publisher-secret-key'),
            'subscriber_secret' => env('MERCURE_SUBSCRIBER_SECRET', 'your-subscriber-secret-key'),
            'algorithm' => env('MERCURE_JWT_ALGORITHM', 'hmac.sha256'),
            'token_expires_in' => env('MERCURE_TOKEN_EXPIRES_IN', 7200),
        ],
    ],
];
