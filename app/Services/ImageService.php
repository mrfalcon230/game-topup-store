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
     * Store three ready-to-use sizes of one upload: a square thumbnail, a
     * square card image, and the full picture. Generating them once at upload
     * keeps every storefront and every reseller off the resize path.
     *
     * @return array<string, array{path: string, width: int, height: int, size_bytes: int}>
     */
    public function storeVariants(UploadedFile $file, string $directory = 'products', string $field = 'file'): array
    {
        $source = $this->open($file, $field);
        $extension = $this->extensionFor($file);

        $plan = [
            'thumb' => [200, 200, true],
            'medium' => [600, 600, true],
            'full' => [2000, 2000, false],
        ];

        $variants = [];

        foreach ($plan as $name => [$width, $height, $crop]) {
            $image = $crop
                ? $this->coverCrop($source, $width, $height)
                : $this->fitInside($source, $width, $height);

            $relative = trim($directory, '/').'/'.$name.'-'.Str::random(28).'.'.$extension;
            $absolute = Storage::disk('public')->path($relative);

            if (! is_dir(dirname($absolute))) {
                mkdir(dirname($absolute), 0755, true);
            }

            $saved = match ($extension) {
                'jpg' => imagejpeg($image, $absolute, 85),
                'png' => imagepng($image, $absolute, 6),
                'webp' => imagewebp($image, $absolute, 85),
            };

            if ($saved === false) {
                imagedestroy($image);

                throw ValidationException::withMessages([$field => 'تعذّر حفظ الصورة.']);
            }

            $variants[$name] = [
                'path' => $relative,
                'width' => imagesx($image),
                'height' => imagesy($image),
                'size_bytes' => (int) (filesize($absolute) ?: 0),
            ];

            imagedestroy($image);
        }

        imagedestroy($source);

        return $variants;
    }

    /**
     * Store the image on the public disk and return its path.
     */
    public function store(UploadedFile $file, string $directory = 'uploads', string $field = 'file'): string
    {
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => 'أقصى حجم للصورة ٤ ميجابايت.']);
        }

        $path = $file->getRealPath();

        if ($path === false) {
            throw ValidationException::withMessages([$field => 'الملف غير مقروء.']);
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        if (! isset(self::ALLOWED[$mime])) {
            throw ValidationException::withMessages([$field => 'الصور المسموحة: JPG أو PNG أو WebP فقط.']);
        }

        $size = @getimagesize($path);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::withMessages([$field => 'هذا الملف ليس صورة صالحة.']);
        }

        if ($size[0] > self::MAX_DIMENSION || $size[1] > self::MAX_DIMENSION) {
            throw ValidationException::withMessages([$field => 'أقصى أبعاد للصورة ٤٠٠٠ بكسل.']);
        }

        $contents = (string) file_get_contents($path);
        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            throw ValidationException::withMessages([$field => 'تعذّرت قراءة الصورة.']);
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
            throw ValidationException::withMessages([$field => 'تعذّر حفظ الصورة.']);
        }

        return $relative;
    }

    /**
     * Validate an upload for real and hand back its pixels.
     */
    private function open(UploadedFile $file, string $field): \GdImage
    {
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => 'أقصى حجم للصورة ٤ ميجابايت.']);
        }

        $path = $file->getRealPath();

        if ($path === false) {
            throw ValidationException::withMessages([$field => 'الملف غير مقروء.']);
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        if (! isset(self::ALLOWED[$mime])) {
            throw ValidationException::withMessages([$field => 'الصور المسموحة: JPG أو PNG أو WebP فقط.']);
        }

        $size = @getimagesize($path);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw ValidationException::withMessages([$field => 'هذا الملف ليس صورة صالحة.']);
        }

        if ($size[0] > self::MAX_DIMENSION || $size[1] > self::MAX_DIMENSION) {
            throw ValidationException::withMessages([$field => 'أقصى أبعاد للصورة ٤٠٠٠ بكسل.']);
        }

        $image = @imagecreatefromstring((string) file_get_contents($path));

        if ($image === false) {
            throw ValidationException::withMessages([$field => 'تعذّرت قراءة الصورة.']);
        }

        return $image;
    }

    private function extensionFor(UploadedFile $file): string
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath());

        return self::ALLOWED[$mime] ?? 'jpg';
    }

    /**
     * Scale to fit inside the box without distorting, then fill the rest by
     * cropping the centre — the shape cards expect.
     */
    private function coverCrop(\GdImage $source, int $width, int $height): \GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        $scale = max($width / $sourceWidth, $height / $sourceHeight);
        $scaledWidth = (int) ceil($sourceWidth * $scale);
        $scaledHeight = (int) ceil($sourceHeight * $scale);

        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $transparent);

        imagecopyresampled(
            $canvas,
            $source,
            (int) (($width - $scaledWidth) / 2),
            (int) (($height - $scaledHeight) / 2),
            0,
            0,
            $scaledWidth,
            $scaledHeight,
            $sourceWidth,
            $sourceHeight,
        );

        return $canvas;
    }

    private function fitInside(\GdImage $source, int $maxWidth, int $maxHeight): \GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        $scale = min($maxWidth / $sourceWidth, $maxHeight / $sourceHeight, 1.0);
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));

        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $width, $height, $transparent);

        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        return $canvas;
    }
}
