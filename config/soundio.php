<?php

return [
    /*
    |----------------------------------------------------------------------
    | Backend
    |----------------------------------------------------------------------
    |
    | The sound system that is played through. With none named, libsoundio
    | takes the first one that answers. 'dummy' plays on time and is not
    | heard, for a machine with no speaker and for tests.
    |
    | Supported: "jack", "pulseaudio", "alsa", "coreaudio", "dummy"
    |
    */
    'backend' => env('SOUNDIO_BACKEND'),
];
