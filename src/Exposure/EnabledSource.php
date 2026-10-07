<?php

namespace Wireprobe\Companion\Exposure;

/** Where the enabled decision came from. */
enum EnabledSource: string
{
    /** WIREPROBE_ENABLED is unset: enabled exactly when the environment is "local". */
    case EnvironmentDefault = 'environment default';

    /** WIREPROBE_ENABLED (or config wireprobe.enabled) is set to a boolean. */
    case Explicit = 'explicit';

    /** Set to something that is not a boolean: treated as disabled. */
    case Unrecognized = 'unrecognized value';
}
