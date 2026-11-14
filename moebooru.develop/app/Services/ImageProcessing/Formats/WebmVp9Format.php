<?php

namespace App\Services\ImageProcessing\Formats;

use FFMpeg\Format\Video\DefaultVideo;

/**
 * WebM-транскод для встроенного проигрывания (ADR-0008; параметры согласованы 2026-11-14):
 * VP9, CRF 32, максимум 720p по высоте, без звука (`-an`).
 */
final class WebmVp9Format extends DefaultVideo
{
    public function __construct()
    {
        $this->videoCodec = 'libvpx-vp9';
        $this->kiloBitrate = 0;
    }

    /**
     * @return list<string>
     */
    public function getAvailableAudioCodecs(): array
    {
        return ['libvorbis'];
    }

    /**
     * @return list<string>
     */
    public function getAvailableVideoCodecs(): array
    {
        return ['libvpx-vp9'];
    }

    public function supportBFrames(): bool
    {
        return false;
    }

    /**
     * @return list<string>
     */
    public function getExtraParams(): array
    {
        return [
            '-crf', '32',
            '-b:v', '0',
            '-vf', 'scale=-2:min(720\,ih)',
            '-an',
            '-row-mt', '1',
            '-deadline', 'good',
            '-cpu-used', '2',
            '-f', 'webm',
        ];
    }
}
