<?php

namespace Jovian\Media\Libsoundio\Media;

use SoundIo;
use SoundIoDevice;
use SoundIoOutStream;
use SoundIoRingBuffer;
use SoundIoRingBufferBridge;
use Surface\Contracts\Media\SoundFormat;
use Surface\Contracts\Media\PlaysSamples;

/**
 * Plays through libsoundio. Sound goes into a ring of memory, and the extension's own native callback
 * takes it from there on the device's thread, so no PHP runs on that thread.
 */
class LibsoundioOutput implements PlaysSamples
{
    private ?SoundIo $soundio = null;

    private ?SoundIoDevice $device = null;

    private ?SoundIoOutStream $stream = null;

    private ?SoundIoRingBuffer $ring = null;

    private bool $started = false;

    /** Whether anything was put in the ring since it was last cleared. */
    private bool $given = false;

    /** When the ring was first seen empty after that; what left it is still in the device for a while. */
    private ?float $emptied = null;

    private float $volume = 1.0;

    /**
     * @param string|null $backend a sound system as config.soundio.backend names it; null for the first
     *                             one that answers
     */
    public function __construct(
        private readonly ?string $backend = null,
    ) {}

    public function open(int $rate, int $channels): ?SoundFormat
    {
        $this->close();
        $results = null;

        if ($this->connect() && $this->openStream($rate, $channels)) {
            $results = new SoundFormat($this->stream->sample_rate, $this->stream->layout->channel_count);
            $this->setVolume($this->volume);
        } else {
            $this->close();
        }

        return $results;
    }

    public function room(): int
    {
        return $this->ring ? intdiv(soundio_ring_buffer_free_count($this->ring), $this->stream->bytes_per_frame) : 0;
    }

    public function address(): int
    {
        return soundio_ring_buffer_write_ptr($this->ring);
    }

    public function wrote(int $frames): void
    {
        soundio_ring_buffer_advance_write_ptr($this->ring, $frames * $this->stream->bytes_per_frame);
        $this->given = true;
        $this->emptied = null;
    }

    public function queued(): float
    {
        $results = 0.0;

        if ($this->ring && $this->given) {
            $held = soundio_ring_buffer_fill_count($this->ring) / $this->stream->bytes_per_frame / $this->stream->sample_rate;

            // The device's own latency can only be asked for on its thread, so it is taken as the one it
            // was opened with, and as running out once the ring has.
            if ($held > 0.0) {
                $results = $held + $this->stream->software_latency;
            } else {
                $this->emptied ??= microtime(true);
                $results = max(0.0, $this->stream->software_latency - (microtime(true) - $this->emptied));
            }
        }

        return $results;
    }

    public function start(): void
    {
        if ($this->started) {
            soundio_outstream_pause($this->stream, false);
        } elseif ($this->stream) {
            $this->started = soundio_outstream_start($this->stream) === SoundIoErrorNone;
        }
    }

    public function pause(): void
    {
        if ($this->started) {
            soundio_outstream_pause($this->stream, true);
        }
    }

    public function clear(): void
    {
        if ($this->ring) {
            soundio_ring_buffer_clear($this->ring);
            $this->given = false;
            $this->emptied = null;
        }

        if ($this->started) {
            soundio_outstream_clear_buffer($this->stream);
        }
    }

    /**
     * Of the sound systems libsoundio plays through on Linux and macOS, only CoreAudio can turn a stream
     * down.
     */
    public function setVolume(float $volume): void
    {
        $this->volume = $volume;

        if ($this->stream && ($this->soundio->current_backend === SoundIoBackendCoreAudio)) {
            soundio_outstream_set_volume($this->stream, $volume);
        }
    }

    public function close(): void
    {
        // The stream goes first: its thread reads the ring.
        if ($this->stream) {
            soundio_outstream_destroy($this->stream);
        }

        if ($this->ring) {
            soundio_ring_buffer_destroy($this->ring);
        }

        if ($this->device) {
            soundio_device_unref($this->device);
        }

        if ($this->soundio) {
            soundio_destroy($this->soundio);
        }

        $this->stream = $this->ring = $this->device = $this->soundio = null;
        $this->started = $this->given = false;
        $this->emptied = null;
    }

    public function __destruct()
    {
        $this->close();
    }

    private function connect(): bool
    {
        $results = false;

        if ($this->soundio = soundio_create()) {
            $error = match ($this->backend) {
                null, '' => soundio_connect($this->soundio),
                'jack' => soundio_connect_backend($this->soundio, SoundIoBackendJack),
                'pulseaudio' => soundio_connect_backend($this->soundio, SoundIoBackendPulseAudio),
                'alsa' => soundio_connect_backend($this->soundio, SoundIoBackendAlsa),
                'coreaudio' => soundio_connect_backend($this->soundio, SoundIoBackendCoreAudio),
                'dummy' => soundio_connect_backend($this->soundio, SoundIoBackendDummy),
                default => SoundIoErrorBackendUnavailable,
            };
            $results = $error === SoundIoErrorNone;
        }

        return $results;
    }

    private function openStream(int $rate, int $channels): bool
    {
        soundio_flush_events($this->soundio);
        $index = soundio_default_output_device_index($this->soundio);
        $this->device = ($index >= 0) ? soundio_get_output_device($this->soundio, $index) : null;
        $results = false;

        if (
            $this->device
            && ($this->device->probe_error === SoundIoErrorNone)
            && soundio_device_supports_format($this->device, SoundIoFormatFloat32NE)
            && ($this->stream = soundio_outstream_create($this->device))
        ) {
            $layout = soundio_channel_layout_get_default($channels);

            $this->stream->name = 'Topside';
            $this->stream->format = SoundIoFormatFloat32NE;
            $this->stream->sample_rate = soundio_device_nearest_sample_rate($this->device, $rate);
            $this->stream->software_latency = 0.05;
            $this->stream->layout = ($layout && soundio_device_supports_layout($this->device, $layout))
                ? $layout
                : $this->device->current_layout;
            $this->stream->write_callback = SoundIoRingBufferBridge::writeCallback();

            if (soundio_outstream_open($this->stream) === SoundIoErrorNone) {
                // A quarter of a second, so a turn of the loop that takes long is not heard.
                $bytes = intdiv($this->stream->sample_rate, 4) * $this->stream->bytes_per_frame;
                $this->ring = soundio_ring_buffer_create($this->soundio, $bytes);
                $this->stream->userdata = $this->ring?->pointer() ?? 0;
                $results = !is_null($this->ring);
            }
        }

        return $results;
    }
}
