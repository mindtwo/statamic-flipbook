<?php

declare(strict_types=1);

namespace Mindtwo\Flipbook\Statamic\Jobs;

use RuntimeException;

/**
 * @internal Stops a conversion that a newer run replaced (file reuploaded, regenerated).
 */
final class RunSuperseded extends RuntimeException {}
