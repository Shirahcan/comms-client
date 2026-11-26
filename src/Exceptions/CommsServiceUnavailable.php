<?php

namespace Shirahcan\CommsClient\Exceptions;

/** The service, or Meta behind it, cannot take the request right now (down, timed out, rate limited). Retry later. */
class CommsServiceUnavailable extends CommsServiceException
{
}
