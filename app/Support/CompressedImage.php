<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores an uploaded photo as a JPEG of at most 100KB, whatever size the
 * camera made it. The browser already shrinks photos before upload; this
 * is the guarantee for when it could not (old phone, odd format, script
 * not loaded). Files that aren't a picture GD can read are stored as they
 * came.
 */
class CompressedImage
{
    public const MAX_KB = 100;

    private const MAX_SIDE = 1600;

    private const MIN_SIDE = 320;

    public static function store(UploadedFile $file, string $dir, string $disk = 'public', int $maxKb = self::MAX_KB): string
    {
        $target = $maxKb * 1024;

        // Already small (the browser usually sees to that): keep it as is.
        if ($file->getSize() <= $target) {
            return $file->store($dir, $disk);
        }

        $source = self::read($file);

        if (! $source) {
            return $file->store($dir, $disk);
        }

        $best = null;
        $side = min(self::MAX_SIDE, max(imagesx($source), imagesy($source)));

        while ($side >= self::MIN_SIDE) {
            $canvas = self::resize($source, $side);
            foreach ([82, 70, 60, 50, 42] as $quality) {
                $jpeg = self::jpeg($canvas, $quality);
                if ($best === null || strlen($jpeg) < strlen($best)) {
                    $best = $jpeg;
                }
                if (strlen($jpeg) <= $target) {
                    break 2;
                }
            }
            imagedestroy($canvas);
            $side = (int) round($side * 0.75);
        }
        imagedestroy($source);

        $path = trim($dir, '/').'/'.Str::random(40).'.jpg';
        Storage::disk($disk)->put($path, $best);

        return $path;
    }

    private static function read(UploadedFile $file): ?\GdImage
    {
        $data = @file_get_contents($file->getRealPath());
        if ($data === false || ! function_exists('imagecreatefromstring')) {
            return null;
        }
        $image = @imagecreatefromstring($data);
        if (! $image) {
            return null;
        }

        // Phone photos are stored sideways with an EXIF turn flag.
        if (function_exists('exif_read_data') && $file->getMimeType() === 'image/jpeg') {
            $orientation = @exif_read_data($file->getRealPath())['Orientation'] ?? 1;
            $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
            if ($angle) {
                $image = imagerotate($image, $angle, 0) ?: $image;
            }
        }

        return $image;
    }

    private static function resize(\GdImage $source, int $maxSide): \GdImage
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $canvas = imagecreatetruecolor($nw, $nh);
        // JPEG has no transparency — paint white so PNG cut-outs don't go black.
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $canvas;
    }

    private static function jpeg(\GdImage $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }
}
