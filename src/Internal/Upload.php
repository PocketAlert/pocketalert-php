<?php

declare(strict_types=1);

namespace PocketAlert\Internal;

use GuzzleHttp\Psr7\CachingStream;
use GuzzleHttp\Psr7\LazyOpenStream;
use GuzzleHttp\Psr7\MimeType;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

/**
 * @internal
 */
final class Upload
{
    private const SIGNATURES = [
        "\xFF\xD8\xFF" => ['image/jpeg', 'jpg'],
        "\x89PNG" => ['image/png', 'png'],
        'GIF8' => ['image/gif', 'gif'],
    ];

    /**
     * Builds the multipart file part. The API stores the part's filename and
     * Content-Type as the attachment metadata, and ignores a part without a
     * filename, so both are always set.
     *
     * @param mixed $file string path, stream resource, \SplFileInfo or PSR-7 stream
     * @return array{name: string, contents: StreamInterface, filename: string, headers: array<string, string>}
     */
    public static function part(string $name, mixed $file, ?string $filename = null): array
    {
        [$stream, $guessedName] = self::open($file);
        if (!$stream->isSeekable()) {
            $stream = new CachingStream($stream);
        }

        $filename = $filename !== null && $filename !== '' ? $filename : $guessedName;
        $contentType = $filename !== null ? MimeType::fromFilename($filename) : null;

        if ($contentType === null) {
            $sniffed = self::sniff($stream);
            $contentType = $sniffed[0] ?? 'application/octet-stream';
            $filename ??= $sniffed !== null ? 'image.' . $sniffed[1] : 'image';
        }

        return [
            'name' => $name,
            'contents' => $stream,
            'filename' => $filename,
            'headers' => ['Content-Type' => $contentType],
        ];
    }

    /**
     * @return array{StreamInterface, string|null}
     */
    private static function open(mixed $file): array
    {
        if ($file instanceof StreamInterface) {
            return [$file, self::nameFromUri($file->getMetadata('uri'))];
        }
        if ($file instanceof \SplFileInfo) {
            return [self::openPath($file->getPathname()), $file->getFilename()];
        }
        if (is_string($file)) {
            return [self::openPath($file), basename($file)];
        }
        if (is_resource($file)) {
            $stream = Utils::streamFor($file);

            return [$stream, self::nameFromUri($stream->getMetadata('uri'))];
        }

        throw new \InvalidArgumentException(sprintf(
            'imageFile must be a file path, a stream resource, an SplFileInfo or a PSR-7 stream, got %s',
            get_debug_type($file),
        ));
    }

    private static function openPath(string $path): StreamInterface
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \InvalidArgumentException(sprintf('Image file "%s" does not exist or is not readable', $path));
        }

        return new LazyOpenStream($path, 'rb');
    }

    private static function nameFromUri(mixed $uri): ?string
    {
        if (!is_string($uri) || $uri === '' || str_starts_with($uri, 'php://') || str_starts_with($uri, 'data:')) {
            return null;
        }

        $name = basename($uri);

        return $name !== '' ? $name : null;
    }

    /**
     * @return array{string, string}|null MIME type and file extension
     */
    private static function sniff(StreamInterface $stream): ?array
    {
        $head = $stream->read(12);
        $stream->rewind();

        foreach (self::SIGNATURES as $signature => $type) {
            if (str_starts_with($head, $signature)) {
                return $type;
            }
        }
        if (strlen($head) >= 12 && str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') {
            return ['image/webp', 'webp'];
        }

        return null;
    }
}
