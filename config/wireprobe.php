<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | Whether Wireprobe collects and appends its payload. Left unset, it is
    | enabled in the "local" environment only. Outside "local", the payload is
    | sent only to users the "viewWireprobe" gate admits.
    |
    */

    'enabled' => env('WIREPROBE_ENABLED'),

];
