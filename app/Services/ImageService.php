<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Image uploads that are checked for what they really are, then re-encoded.
 *
 * The browser's filename and MIME header are claims, not evidence: the bytes are
 * inspected with finfo and getimagesize, and the accepted image is drawn and
 * saved again by GD, which drops EXIF data and anything appended to the file.
 */
class ImageService
{
    private const MAX_BYTES = 4 * 1024 * 1024;

    private const MAX_DIMENSION = 4000;

    /** @var array<string, string> */
    private const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Store the image on the public disk and return its path.
     */
    public function store(UploadedFile $file, string $directory = 'uploads', string $field = 'file'): string
    {
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => 'أقصى حجم للصورة ٤ ميجا.']);
        }

        $path = $file->getRealPath();

        if ($path === false) {
            throw ValidationException::withMessages([$field => 'الملف مش مقروء.']);
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        if (! isset(self::ALLOWED[$mime])) {
            throw ValidationException::withMessages([$field => 'الصور المسموحة: JPG أو PNG أو WebP بس.']);
        }

        $size = @getimagesize($path);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::withMessages([$field => 'الملف ده مش صورة صالحة.']);
        }

        if ($size[0] > self::MAX_DIMENSION || $size[1] > self::MAX_DIMENSION) {
            throw ValidationException::withMessages([$field => 'أقصى أبعاد للصورة ٤٠٠٠ بكسل.']);
        }

        $contents = (string) file_get_contents($path);
        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw ValidationException::withMessages([$field => 'مقدرناش نقرا الصورة.']);
        }

        // Re-encode: a fresh file with only pixels in it.
        $extension = self::ALLOWED[$mime];
        $relative = trim($directory, '/').'/'.Str::random(32).'.'.$extension;
        $absolute = Storage::disk('public')->path($relative);

        if (! is_dir(dirname($absolute))) {
            mkdir(dirname($absolute), 0755, true);
        }

        $saved = match ($extension) {
            'jpg' => imagejpeg($image, $absolute, 85),
            'png' => imagepng($image, $absolute, 6),
            'webp' => imagewebp($image, $absolute, 85),
        };

        imagedestroy($image);

        if ($saved === false) {
            throw ValidationException::withMessages([$field => 'مقدرناش نحفظ الصورة.']);
        }

        return $relative;
    }
}
