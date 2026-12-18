<?php

declare(strict_types=1);

namespace ErnestDefoe\LookoutRelay\Net;

/** The Guard refused a URL; the message is a short reason sent back to Lookout. */
final class Refused extends \RuntimeException
{
}
