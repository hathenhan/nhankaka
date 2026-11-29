<?php

namespace App\Http\Controllers\Perf;

use App\Http\Controllers\Controller;
use App\Services\Perf\ImageDeriver;
use App\Services\Perf\ImagePath;
use App\Support\Media\ImageUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /img/{width}/{path} (`perf.image`): a WebP derivative of a file on the public
 * disk, at most `width` pixels wide (one of ImageUrl::ALLOWED_WIDTHS, never upscaled).
 * SVG and GIF files are passed through unchanged. Generation (not serving an existing
 * derivative) is throttled per IP. Answers are immutable for a year, carry ETag and
 * Last-Modified, and conditional requests get a 304.
 */
class ImageController extends Controller
{
    private const MEDIA_TYPES = [
        'svg' => 'image/svg+xml',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
    ];

    public function __invoke(Request $request, ImageDeriver $deriver, string $width, string $path): Response
    {
        // Canonical digits only: "0640" would be a second URL (and derivative key) for 640.
        $width = ctype_digit($width) && strlen($width) <= 5 && (string) (int) $width === $width ? (int) $width : 0;
        $relative = ImagePath::normalise($path);

        if (! ImageUrl::isAllowedWidth($width) || $relative === null) {
            return $this->missing();
        }

        $source = $deriver->sourcePath($relative);

        if ($source === null) {
            return $this->missing();
        }

        if (ImagePath::isPassThrough($relative)) {
            return $this->file($request, $source, self::MEDIA_TYPES[ImagePath::extension($relative)]);
        }

        $target = $deriver->derivedPath($width, $relative);

        if (! $deriver->isFresh($source, $target)) {
            $limited = ! RateLimiter::attempt(
                'perf-image|'.$request->ip(),
                max(1, (int) config('perf.images.generate_per_minute', 60)),
                static fn (): bool => true,
            );

            if ($limited) {
                return response('Quá nhiều yêu cầu tạo ảnh. Vui lòng thử lại sau.', 429, [
                    'Content-Type' => 'text/plain; charset=UTF-8',
                    'Retry-After' => (string) RateLimiter::availableIn('perf-image|'.$request->ip()),
                    'Cache-Control' => 'no-store',
                ]);
            }

            try {
                $deriver->generate($source, $target, $width);
            } catch (RuntimeException $e) {
                logger()->warning('Image derivative could not be generated.', ['path' => $relative, 'width' => $width, 'error' => $e->getMessage()]);

                return $this->missing();
            }
        }

        return $this->file($request, $target, self::MEDIA_TYPES['webp']);
    }

    private function file(Request $request, string $file, string $mediaType): Response
    {
        clearstatcache(true, $file);
        $mtime = (int) filemtime($file);

        $response = new BinaryFileResponse($file, 200, ['Content-Type' => $mediaType], true, null, false, false);
        $response->setEtag(hash('xxh3', $file.'|'.$mtime.'|'.filesize($file)));
        $response->setLastModified((new \DateTimeImmutable)->setTimestamp($mtime));
        $response->setPublic();
        $response->setMaxAge((int) config('perf.images.max_age', 31_536_000));
        $response->setImmutable();

        if ($mediaType === self::MEDIA_TYPES['svg']) {
            // An SVG opened directly must not run scripts in our origin.
            $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox");
        }

        $response->isNotModified($request);

        return $response;
    }

    private function missing(): Response
    {
        return response('Không tìm thấy ảnh.', 404, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age='.max(0, (int) config('perf.images.missing_max_age', 60)),
        ]);
    }
}
