<?php

/*
|--------------------------------------------------------------------------
| Addons
|--------------------------------------------------------------------------
|
| Whether an addon is on lives in the database, never here: the panel is the
| only switch. This file holds the paths and the limits the installer enforces.
|
*/

return [

    // The version of this store, compared against the `requires` field of an
    // addon's manifest. Raise it when a release changes a hook in a way an addon
    // could notice.
    'store_version' => '1.0.0',

    'path' => base_path('addons'),

    'limits' => [
        // The zip an admin uploads.
        'archive_bytes' => 20 * 1024 * 1024,
        // What it may unpack to. Lower than a bomb, higher than any addon.
        'extracted_bytes' => 60 * 1024 * 1024,
        'files' => 2000,
    ],

    // Replaced copies kept in addons/.trash, newest first. The rest are deleted
    // so a folder nobody looks at cannot grow without a limit.
    'keep_trashed' => 5,

    // An addon that throws this many times switches itself off. The store keeps
    // serving throughout; only the addon stops.
    'failures_before_disable' => 3,

];
