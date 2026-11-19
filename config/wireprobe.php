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

    /*
    |--------------------------------------------------------------------------
    | Withheld tables
    |--------------------------------------------------------------------------
    |
    | Tables whose query values are never sent. A query that references one of
    | them keeps its count and its timing and loses its bindings; if its text
    | contains a literal value, the statement is withheld too. List exact table
    | names. An entry that is not a table name is ignored, and the payload
    | says so.
    |
    | The list adds to the framework credential tables, which are always
    | withheld; it cannot remove one. It covers queries only, nothing else in
    | the payload, and it does not decide who receives the payload: the gate
    | does.
    |
    */

    'withheld_tables' => [],

];
