<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Stores uploads under public/uploads, where they always were. UploadController hands them out to people who are signed in.
 */
class FileUploadService
{
    /** @return array{url: string, name: string}|null */
    public function save(?UploadedFile $file, string $folder): ?array
    {
        if ($file === null) {
            return null;
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if (! $file->isValid() || ! in_array($ext, config('cmms.upload_extensions'), true)
            || $file->getSize() > config('cmms.upload_max_kb') * 1024) {
            return null;
        }

        $original = $file->getClientOriginalName();
        $folder = trim($folder, '/');
        $name = Str::uuid()->toString().'.'.$ext;
        File::ensureDirectoryExists(public_path('uploads/'.$folder));
        $file->move(public_path('uploads/'.$folder), $name);

        return ['url' => '/uploads/'.$folder.'/'.$name, 'name' => mb_strlen($original) > 200 ? mb_substr($original, 0, 199 - strlen($ext)).'.'.$ext : $original];
    }

    public function url(?UploadedFile $file, string $folder): ?string
    {
        return $this->save($file, $folder)['url'] ?? null;
    }

    /** A link that opens without signing in for one day: the phone app gives it to the browser or a document viewer. */
    public static function signedUrl(string $url): string
    {
        return url(str_starts_with($url, '/uploads/')
            ? URL::temporarySignedRoute('uploads.show', now()->addDay(), ['path' => Str::after($url, '/uploads/')], absolute: false)
            : $url);
    }

    /** @return list<string> validation rules shared by every upload field (spread into the field's rule array) */
    public static function rules(): array
    {
        return ['file', 'max:'.config('cmms.upload_max_kb'), 'extensions:'.implode(',', config('cmms.upload_extensions'))];
    }
}
