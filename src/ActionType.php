<?php

declare(strict_types=1);

namespace PocketAlert;

enum ActionType: string
{
    /** Opens an http(s) URL. */
    case View = 'view';

    /** Fires a background HTTP request described by a JSON value. */
    case Http = 'http';

    /** Copies the value to the clipboard. */
    case Copy = 'copy';
}
