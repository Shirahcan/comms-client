<?php

namespace Shirahcan\CommsClient\Exceptions;

/**
 * Refused on its merits: outside the 24-hour window (send a template), template not approved,
 * the person cannot receive WhatsApp, a validation error, or the service is not configured.
 * Change the request; retrying the same one will not help.
 */
class CommsRequestRejected extends CommsServiceException
{
}
