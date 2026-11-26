<?php

namespace Shirahcan\CommsClient\Exceptions;

/** The service refused this product's trust key (unset, wrong or revoked). A deployment mistake, never retried. */
class CommsUnauthorized extends CommsServiceException
{
}
