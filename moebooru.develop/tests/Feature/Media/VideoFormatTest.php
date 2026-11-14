<?php

use App\Services\ImageProcessing\Formats\WebmVp9Format;

/**
 * Параметры WebM-транскода (ADR-0008; согласовано 2026-11-14): VP9, CRF 32, 720p, без звука.
 */
test('webm vp9 format encodes vp9 without audio at crf 32', function () {
    $format = new WebmVp9Format;

    expect($format->getVideoCodec())->toBe('libvpx-vp9')
        ->and($format->getExtraParams())->toContain('-crf', '32', '-an', '-f', 'webm')
        ->and($format->supportBFrames())->toBeFalse();
});
