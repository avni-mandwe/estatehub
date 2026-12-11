<?php
/**
 * Copy this file to env.php for shared hosting (e.g. InfinityFree)
 * where environment variables are not injected by Docker.
 * Never commit env.php with real credentials.
 */
return [
    'DB_HOST'    => 'localhost',
    'DB_NAME'    => 'estatehub',
    'DB_USER'    => 'estate',
    'DB_PASS'    => 'estatepass',
    'SEED_TOKEN' => 'change-this-seed-token',
];
