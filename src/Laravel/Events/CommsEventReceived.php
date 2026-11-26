<?php

namespace Shirahcan\CommsClient\Laravel\Events;

use Shirahcan\CommsClient\CommsEvent;

/**
 * One of THIS product's comms events, verified and routed by comms-service. The product listens for
 * it and does its own follow-up (file a reply, update an alert's delivery state).
 */
final class CommsEventReceived
{
    public function __construct(public readonly CommsEvent $event) {}
}
