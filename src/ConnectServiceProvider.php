<?php

namespace TravelBrisk\Connect;

use Illuminate\Support\ServiceProvider;

class ConnectServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/travelbrisk.php', 'travelbrisk');

        $this->app->singleton(ConnectClient::class, function ($app): ConnectClient {
            $config = $app['config']->get('travelbrisk');

            return new ConnectClient(
                $app->make('Illuminate\Http\Client\Factory'),
                (string) $config['base_url'],
                (string) ($config['client_id'] ?? ''),
                (string) ($config['client_secret'] ?? ''),
                (int) $config['timeout'],
                isset($config['bearer_token']) && is_string($config['bearer_token'])
                    ? $config['bearer_token']
                    : null,
            );
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/travelbrisk.php' => config_path('travelbrisk.php'),
        ], 'travelbrisk-config');
    }
}
