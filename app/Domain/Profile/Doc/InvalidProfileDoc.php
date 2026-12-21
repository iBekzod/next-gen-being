<?php

namespace App\Domain\Profile\Doc;

use RuntimeException;

/** A patch or document broke the v1 schema. From AI output this means "reject the patch", never a 422 to the user. */
class InvalidProfileDoc extends RuntimeException
{
}
