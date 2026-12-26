<?php

declare(strict_types=1);

namespace PocketAlert\Internal;

use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

/**
 * A request body that can be materialized again for every retry attempt.
 *
 * @internal
 *
 * @phpstan-type Part array{name: string, contents: string|StreamInterface, filename?: string, headers?: array<string, string>}
 */
final class RequestBody
{
    /**
     * @param list<Part> $parts
     */
    private function __construct(
        private readonly ?string $json,
        private readonly array $parts,
        private readonly string $boundary,
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function json(array $data): self
    {
        try {
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Request parameters cannot be encoded as JSON: ' . $e->getMessage(), 0, $e);
        }

        return new self($json, [], '');
    }

    /**
     * @param list<Part> $parts
     */
    public static function multipart(array $parts): self
    {
        return new self(null, $parts, bin2hex(random_bytes(16)));
    }

    public function contentType(): string
    {
        return $this->json !== null ? 'application/json' : 'multipart/form-data; boundary=' . $this->boundary;
    }

    public function stream(): StreamInterface
    {
        if ($this->json !== null) {
            return Utils::streamFor($this->json);
        }

        foreach ($this->parts as $part) {
            if ($part['contents'] instanceof StreamInterface && $part['contents']->isSeekable()) {
                $part['contents']->rewind();
            }
        }

        return new MultipartStream($this->parts, $this->boundary);
    }
}
