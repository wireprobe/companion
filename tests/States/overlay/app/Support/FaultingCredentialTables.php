<?php

namespace App\Support;

use Wireprobe\Companion\Queries\CredentialTables;

/**
 * An injected fault, through the application's own container binding: on the
 * /states/fault page the credential-table lookup throws, so the query collector
 * disables itself and the payload says so. Every other page is untouched.
 */
class FaultingCredentialTables extends CredentialTables
{
    public function framework(): array
    {
        if (request()->is('states/fault')) {
            throw new \RuntimeException('injected fault (state captures)');
        }

        return parent::framework();
    }
}
