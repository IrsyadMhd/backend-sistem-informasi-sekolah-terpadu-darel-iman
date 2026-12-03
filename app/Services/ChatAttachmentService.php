<?php

namespace App\Services;

use App\Models\PortalMessage;
use App\Models\PortalMessageAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChatAttachmentService
{
    private const MAX_IMAGE_DIMENSION = 1600;
    private const JPEG_QUALITY = 78;

    /**
     * Store a chat attachment on the public disk, compressing large images via GD
     * to conserve server storage while preserving non-image files intact.
     */
    public function storeAttachment(UploadedFile $file, PortalMessage $message): PortalMessageAttachment
    {
        $mimeType = $file->getClientMimeType() ?: $file->getMimeType() ?: 'application/octet-stream';
        $originalName = $file->getClientOriginalName() ?: 'lampiran';
        $originalSize = (int) ($file->getSize() ?? 0);

        if ($this->shouldCompressImage($mimeType)) {
            $compressed = $this->tryCompressImage($file, $originalSize);
            if ($compressed !== null) {
                $path = 'chat/attachments/' . Str::uuid() . '.jpg';
                Storage::disk('public')->put($path, $compressed['bytes']);

                $baseName = pathinfo($originalName, PATHINFO_FILENAME) ?: 'gambar';
                return PortalMessageAttachment::create([
                    'message_id' => $message->id,
                    'disk' => 'public',
                    'path' => $path,
                    'original_name' => $baseName . '.jpg',
                    'mime_type' => 'image/jpeg',
                    'file_size' => strlen($compressed['bytes']),
                    'width' => $compressed['width'],
                    'height' => $compressed['height'],
                ]);
            }
        }

        $path = $file->store('chat/attachments', 'public');

        return PortalMessageAttachment::create([
            'message_id' => $message->id,
            'disk' => 'public',
            'path' => $path,
            'original_name' => $originalName,
            'mime_type' => $mimeType,
            'file_size' => $originalSize,
        ]);
    }

    private function shouldCompressImage(string $mimeType): bool
    {
        if (! extension_loaded('gd')) {
            return false;
        }

        return in_array(strtolower($mimeType), [
            'image/jpeg',
            'image/jpg',
            'image/png',
            'image/webp',
        ], true);
    }

    /**
     * @return array{bytes: string, width: int, height: int}|null
     */
    private function tryCompressImage(UploadedFile $file, int $originalSize): ?array
    {
        $realPath = $file->getRealPath();
        if (! $realPath || ! is_readable($realPath)) {
            return null;
        }

        $raw = @file_get_contents($realPath);
        if ($raw === false) {
            return null;
        }

        $src = @imagecreatefromstring($raw);
        if (! $src) {
            return null;
        }

        try {
            $origW = imagesx($src);
            $origH = imagesy($src);
            if ($origW <= 0 || $origH <= 0) {
                return null;
            }

            $scale = min(1.0, self::MAX_IMAGE_DIMENSION / max($origW, $origH));
            $targetW = max(1, (int) round($origW * $scale));
            $targetH = max(1, (int) round($origH * $scale));

            $canvas = imagecreatetruecolor($targetW, $targetH);
            if (! $canvas) {
                return null;
            }

            // Fill white background before flattening transparent PNG/WebP to JPEG
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $targetW, $targetH, $white);
            imagecopyresampled($canvas, $src, 0, 0, 0, 0, $targetW, $targetH, $origW, $origH);

            ob_start();
            imagejpeg($canvas, null, self::JPEG_QUALITY);
            $bytes = ob_get_clean();
            imagedestroy($canvas);

            if (! is_string($bytes) || $bytes === '') {
                return null;
            }

            // Keep original if compression did not shrink small files and no resize occurred
            if ($scale >= 1.0 && $originalSize > 0 && strlen($bytes) >= $originalSize) {
                return null;
            }

            return [
                'bytes' => $bytes,
                'width' => $targetW,
                'height' => $targetH,
            ];
        } finally {
            imagedestroy($src);
        }
    }
}

