libsoundio for Venusian Topside: a sound output. Joined to a decoder by topside, it plays the sound of a file or a video.

## Requirements

- PHP 8.4.27+ or 8.5.12+, on Linux or macOS
- ext-libsoundio 0.11.0 or newer, and libsoundio 2.0
- a package that adds a decoder, such as `jovian/topside-ffmpeg`

## Install

```bash
composer require jovian/topside-libsoundio jovian/topside-ffmpeg
```

Name both in `config/media.php`, or in the environment. They are used when no player is named:

```
MEDIA_DECODER=ffmpeg
MEDIA_OUTPUT=libsoundio
```

## Sound systems

It plays through the first sound system that answers. To choose one, set `SOUNDIO_BACKEND` to `jack`, `pulseaudio`, `alsa`, `coreaudio` or `dummy`, or publish `config/soundio.php`. `dummy` keeps time and is not heard.

libsoundio can only turn a stream down on CoreAudio. On Linux a player is silent at volume 0 or muted, and at full volume otherwise.

## License

MIT. See [LICENSE](LICENSE).
