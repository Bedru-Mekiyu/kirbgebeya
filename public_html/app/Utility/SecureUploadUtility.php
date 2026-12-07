<?php

namespace App\Utility;

use App\Models\Upload;
use enshrined\svgSanitize\Sanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SecureUploadUtility
{
    public const IMAGE_TYPES = [
        'jpg' => 'image',
        'jpeg' => 'image',
        'png' => 'image',
        'svg' => 'image',
        'webp' => 'image',
        'gif' => 'image',
    ];

    public static function sanitizeSvgContent(string $rawSvg): ?string
    {
        $sanitizer = new Sanitizer();
        $clean = $sanitizer->sanitize($rawSvg);
        if (!is_string($clean) || trim($clean) === '') {
            return null;
        }

        return $clean;
    }

    public static function sanitizeUploadedSvgFile(UploadedFile $file): bool
    {
        $dirty = @file_get_contents($file->getRealPath());
        if (!is_string($dirty)) {
            return false;
        }

        $clean = self::sanitizeSvgContent($dirty);
        if ($clean === null) {
            return false;
        }

        return @file_put_contents($file->getRealPath(), $clean) !== false;
    }

    /**
     * Validate filename, extension, and image bytes in memory before writing
     * once to a generated random filename inside public/uploads/all.
     *
     * @return array{ok:bool, upload?:Upload, message:string}
     */
    public static function storeBase64Image(int $userId, ?string $rawFilename, ?string $base64Image): array
    {
        $filename = (string) $rawFilename;
        if (
            $filename === '' ||
            str_contains($filename, '..') ||
            str_contains($filename, '/') ||
            str_contains($filename, '\\') ||
            str_contains($filename, "\0")
        ) {
            return ['ok' => false, 'message' => 'Invalid filename'];
        }

        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        if ($extension === '' || !isset(self::IMAGE_TYPES[$extension])) {
            return ['ok' => false, 'message' => 'Only image can be uploaded'];
        }

        $payload = trim((string) $base64Image);
        if (preg_match('/^data:image\/[a-z0-9.+-]+;base64,/i', $payload)) {
            $payload = (string) preg_replace('/^data:image\/[a-z0-9.+-]+;base64,/i', '', $payload);
        }

        $realImage = base64_decode($payload, true);
        if ($realImage === false || $realImage === '') {
            return ['ok' => false, 'message' => 'File uploading error'];
        }

        if ($extension === 'svg') {
            $cleanSvg = self::sanitizeSvgContent($realImage);
            if ($cleanSvg === null) {
                return ['ok' => false, 'message' => 'Only image can be uploaded'];
            }
            $realImage = $cleanSvg;
        } elseif (@getimagesizefromstring($realImage) === false) {
            return ['ok' => false, 'message' => 'Only image can be uploaded'];
        }

        $dir = public_path('uploads/all');
        File::ensureDirectoryExists($dir);

        $newFileName = Str::random(16) . date('YmdHis') . '.' . $extension;
        $newFullPath = $dir . DIRECTORY_SEPARATOR . $newFileName;

        if (@file_put_contents($newFullPath, $realImage) === false) {
            return ['ok' => false, 'message' => 'Uploading error'];
        }

        $size = File::size($newFullPath);
        $newPath = 'uploads/all/' . $newFileName;

        if (config('filesystems.default') == 's3') {
            $options = $extension === 'svg'
                ? ['visibility' => 'public', 'ContentType' => 'image/svg+xml']
                : ['visibility' => 'public'];
            Storage::disk('s3')->put($newPath, file_get_contents($newFullPath), $options);
            @unlink($newFullPath);
        }

        $baseOriginal = pathinfo($filename, PATHINFO_FILENAME);

        $upload = new Upload();
        $upload->file_original_name = $baseOriginal !== '' ? $baseOriginal : null;
        $upload->extension = $extension;
        $upload->file_name = $newPath;
        $upload->user_id = $userId;
        $upload->type = self::IMAGE_TYPES[$extension];
        $upload->file_size = $size;
        $upload->save();

        return [
            'ok' => true,
            'upload' => $upload,
            'message' => translate('Image updated'),
        ];
    }
}
