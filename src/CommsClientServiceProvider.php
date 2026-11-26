<?php

namespace Shirahcan\CommsClient;

use Illuminate\Support\ServiceProvider;

class CommsClientServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/comms-client.php', 'comms-client');

        $this->app->singleton(CommsClient::class, function () {
            $key = (string) config('comms-client.trust_key', '');

            /*
             * ⚠ FAIL LOUDLY AT RESOLUTION, NOT SILENTLY AT THE FIRST SEND. An unset key is a
             * deployment mistake, far cheaper to find here than as a 401 while an alert is going
             * out. A product that has not switched WhatsApp on simply never resolves this.
             */
            if ($key === '') {
                throw new \RuntimeException(
                    'comms-client: COMMS_SERVICE_TRUST_KEY is not set. Issue one on the service '
                    .'with `php artisan comms:issue-key <product>` and put it in this app\'s .env.'
                );
            }

            return new CommsServiceClient(
                baseUrl: (string) config('comms-client.base_url'),
                trustKey: $key,
                timeout: (int) config('comms-client.timeout', 15),
            );
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/comms-client.php' => config_path('comms-client.php'),
        ], 'comms-client-config');
    }
}
