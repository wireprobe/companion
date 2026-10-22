<?php

return [
    'enabled' => env('WIREPROBE_ENABLED'),

    // One table the application withholds. The /states/withheld page adds an entry
    // that is not a table name (AppServiceProvider), so its note appears there only.
    'withheld_tables' => ['state_secrets'],
];
