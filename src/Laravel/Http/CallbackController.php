<?php

namespace Shirahcan\CommsClient\Laravel\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Shirahcan\CommsClient\Laravel\Events\CallbackReceiver;

/**
 * POST {uri} from comms-service (CommsKit::callbackRoute): its events for this product.
 * The product handles them by listening for CommsEventReceived.
 */
class CallbackController extends Controller
{
    /** How long a delivered event id is remembered, so a redelivery is not run twice. */
    private const SEEN_FOR_SECONDS = 7 * 86400;

    public function __invoke(Request $request): JsonResponse
    {
        $receiver = new CallbackReceiver(
            (string) config('comms-client.callback_secret'),
            fn (string $id) => Cache::add('comms-client:event:'.$id, 1, self::SEEN_FOR_SECONDS),
            fn (string $id) => Cache::forget('comms-client:event:'.$id),
            fn (object $e) => event($e),
            fn (\Throwable $e) => report($e),
        );

        [$status, $message] = $receiver->receive(
            $request->getContent(),
            $request->header('X-Comms-Signature'),
            $request->header('X-Comms-Timestamp'),
        );

        return response()->json(['success' => $status === 200, 'message' => $message], $status);
    }
}
