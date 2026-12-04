<?php

namespace Ijed\FilamentMediaLibrary\Support;

enum AssetType: string
{
    case Image = 'image';
    case Document = 'document';
    case Video = 'video';
    case Audio = 'audio';
    case Other = 'other';

    private const DOCUMENT_MIME_TYPES = [
        'application/pdf',
        'application/msword',
        'application/rtf',
        'text/plain',
        'text/csv',
    ];

    public static function fromMimeType(?string $mimeType): self
    {
        $mimeType = strtolower((string) $mimeType);

        return match (true) {
            str_starts_with($mimeType, 'image/') => self::Image,
            str_starts_with($mimeType, 'video/') => self::Video,
            str_starts_with($mimeType, 'audio/') => self::Audio,
            in_array($mimeType, self::DOCUMENT_MIME_TYPES, true),
            str_starts_with($mimeType, 'application/vnd.openxmlformats-officedocument'),
            str_starts_with($mimeType, 'application/vnd.ms-'),
            str_starts_with($mimeType, 'application/vnd.oasis.opendocument') => self::Document,
            default => self::Other,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Image => 'Image',
            self::Document => 'Document',
            self::Video => 'Video',
            self::Audio => 'Audio',
            self::Other => 'Other',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Image => 'heroicon-o-photo',
            self::Document => 'heroicon-o-document-text',
            self::Video => 'heroicon-o-film',
            self::Audio => 'heroicon-o-musical-note',
            self::Other => 'heroicon-o-paper-clip',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $type): array => [$type->value => $type->label()])->all();
    }
}
