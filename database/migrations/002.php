<?php

declare(strict_types=1);

// Keep the telemetry refresh clock independent of session activity.
// Microsecond ordering disambiguates a page request and its telemetry submission.
return ['sessions' => 'collected', 'requests' => 'recorded'];
