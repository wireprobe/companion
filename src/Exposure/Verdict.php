<?php

namespace Wireprobe\Companion\Exposure;

/**
 * Who receives the payload, as decided by the environment, the enabled switch
 * and whether a viewWireprobe gate is defined. One case per row of the tier
 * table; the gate itself is evaluated per request, never here.
 */
enum Verdict: string
{
    /** Disabled by an explicit false (or an unrecognized value). */
    case Disabled = 'disabled';

    /** WIREPROBE_ENABLED unset outside "local". */
    case DisabledOutsideLocal = 'disabled-outside-local';

    /** Enabled outside "local" with no gate defined: a gate is required. */
    case GateRequired = 'gate-required';

    /** Enabled outside "local" with a gate defined. */
    case GatedOutsideLocal = 'gated-outside-local';

    /** "local" with a gate defined: the gate is honored. */
    case GatedLocal = 'gated-local';

    /** "local" with no gate defined. */
    case EveryRequest = 'every-request';

    public function emits(): bool
    {
        return in_array($this, [self::GatedOutsideLocal, self::GatedLocal, self::EveryRequest], true);
    }

    public function needsGate(): bool
    {
        return in_array($this, [self::GatedOutsideLocal, self::GatedLocal], true);
    }
}
