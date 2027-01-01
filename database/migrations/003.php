<?php

declare(strict_types=1);

// Bind a verification grant to the protected request that issued it.
// Existing challenges without a route cannot grant verification.
return ['sessions' => 'verified_route', 'challenges' => 'route_hash'];
