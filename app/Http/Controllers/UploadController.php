<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\MaintenanceRequest;
use App\Services\FileUploadService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\Mime\MimeTypes;

/** Hands out the files under public/uploads. The web server sends every address there to this page, except the logo. */
class UploadController extends Controller
{
    private const IMAGES = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    private const SHOWN_IN_BROWSER = [...self::IMAGES, 'pdf', 'txt'];

    public function __invoke(Request $request, string $path): BinaryFileResponse|RedirectResponse
    {
        $isSigned = $request->hasValidRelativeSignature();
        throw_unless($isSigned || $request->user(), AuthenticationException::class);

        $uploads = realpath(public_path('uploads')).DIRECTORY_SEPARATOR;
        $file = realpath($uploads.$path);
        abort_unless($file !== false && str_starts_with($file, $uploads) && is_file($file), 404);
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        if (! $isSigned) {
            $this->authorizeFile(str_replace('\\', '/', Str::after($file, $uploads)));
            /* The phone app hands documents to another app, which is not signed in. */
            if (str_contains((string) $request->userAgent(), '; wv)') && ! in_array($extension, self::IMAGES, true)) {
                return redirect(FileUploadService::signedUrl('/uploads/'.$path));
            }
        }

        /* The type comes from the name: guessed from the content, a text file could be shown as a web page. Private keeps the file out of shared caches. */
        return response()->file($file, [
            'Content-Type' => MimeTypes::getDefault()->getMimeTypes($extension)[0] ?? 'application/octet-stream',
            'Content-Disposition' => in_array($extension, self::SHOWN_IN_BROWSER, true) ? 'inline' : 'attachment',
        ])->setPrivate()->setMaxAge(3600);
    }

    /** Files of a request are for those who can see the request, delivery invoices for those who see purchases; the rest is about equipment and parts. */
    private function authorizeFile(string $file): void
    {
        [$folder, $id] = explode('/', $file.'/');
        match ($folder) {
            'requests' => Gate::authorize('view-request', MaintenanceRequest::query()->findOrFail($id)),
            'receipts' => Gate::authorize(Permission::PmManage),
            default => null,
        };
    }
}
