<?php

namespace App\Support;

class HospitalLogo
{
    private static ?string $cachedDataUri = null;

    private static ?string $cachedPath = null;

    /**
     * Resolve the absolute filesystem path to the primary official hospital logo.
     */
    public static function publicPath(): string
    {
        $relative = ltrim((string) config('department_data.hospital_logo_path', 'images/official/hospital-logo.jpg'), '/\\');

        return public_path($relative);
    }

    /**
     * Return a cached base64 data URI for Dompdf and inline HTML/Blade rendering.
     */
    public static function dataUri(): ?string
    {
        $path = self::publicPath();

        if (self::$cachedDataUri !== null && self::$cachedPath === $path) {
            return self::$cachedDataUri;
        }

        if (! is_file($path)) {
            return null;
        }

        $contents = @file_get_contents($path);
        if ($contents === false || $contents === '') {
            return null;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            default => 'image/jpeg',
        };

        self::$cachedPath = $path;
        self::$cachedDataUri = 'data:'.$mime.';base64,'.base64_encode($contents);

        return self::$cachedDataUri;
    }

    /**
     * Return a Dompdf-safe file:// URI for the primary hospital logo.
     */
    public static function fileUri(): ?string
    {
        $path = self::publicPath();
        if (! is_file($path)) {
            return null;
        }

        return 'file://'.str_replace('\\', '/', realpath($path) ?: $path);
    }

    /**
     * Return the public URL path for web/React rendering.
     */
    public static function assetPath(): string
    {
        return '/'.ltrim((string) config('department_data.hospital_logo_path', 'images/official/hospital-logo.jpg'), '/\\');
    }
}
