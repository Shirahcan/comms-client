<?php

namespace Shirahcan\CommsClient\Laravel;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Shirahcan\CommsClient\Laravel\Http\CallbackController;

/**
 * The routes a product mounts, the same in every product.
 */
final class CommsKit
{
    /**
     * Where comms-service pushes this product's events. Mount it OUTSIDE auth middleware: the
     * signature is the authentication. Register the URL on the service with `comms:set-callback`.
     */
    public static function callbackRoute(string $uri = 'webhooks/comms-service', string $name = 'comms.callback'): Route
    {
        return Router::post(ltrim($uri, '/'), CallbackController::class)->name($name);
    }
}
