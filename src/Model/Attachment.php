<?php

declare(strict_types=1);

namespace PocketAlert\Model;

use PocketAlert\Internal\Data;

final class Attachment
{
    /**
     * @param string|null $link download URL; returned when reading messages, not on send
     * @param array<string, mixed> $raw the decoded JSON object, including fields this SDK version does not know
     */
    public function __construct(
        public readonly string $tid,
        public readonly string $fileName,
        public readonly string $contentType,
        public readonly int $fileSize,
        public readonly ?string $link,
        public readonly array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            tid: Data::string($data, 'tid'),
            fileName: Data::string($data, 'file_name'),
            contentType: Data::string($data, 'content_type'),
            fileSize: Data::int($data, 'file_size'),
            link: Data::nullableString($data, 'link'),
            raw: $data,
        );
    }
}
