<?php

namespace Ijed\FilamentMediaLibrary\Conversions;

use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\Conversions\Conversion;

/**
 * Helpers that read and rewrite a Spatie conversion's protected state.
 *
 * Library conversions are named after a hash of what they produce, so two
 * consumers that ask for the same output share one generated file.
 */
final class LibraryConversion extends Conversion
{
    public const PREFIX = 'lib-';

    public static function renamed(Conversion $conversion, string $name): Conversion
    {
        $copy = clone $conversion;
        $copy->name = $name;
        $copy->performOnCollections = [];

        return $copy;
    }

    /**
     * The same conversion, cropping around a point (percent of the original's
     * width and height, as spatie/image's focalCropAndResize expects) instead
     * of the centre. Conversions that do not crop are returned as they are.
     */
    public static function focusedOn(Conversion $conversion, int $x, int $y): Conversion
    {
        $fit = $conversion->manipulations->getManipulationArgument('fit');

        if (! is_array($fit) || ($fit[0] ?? null) !== Fit::Crop || ! isset($fit[1], $fit[2])) {
            return $conversion;
        }

        $copy = clone $conversion;
        $copy->manipulations = clone $conversion->manipulations;
        $copy->manipulations->removeManipulation('fit');
        $copy->manipulations->addManipulation('focalCropAndResize', [(int) $fit[1], (int) $fit[2], $x, $y]);

        return $copy;
    }

    public static function crops(Conversion $conversion): bool
    {
        $fit = $conversion->manipulations->getManipulationArgument('fit');

        return is_array($fit) && ($fit[0] ?? null) === Fit::Crop;
    }

    /**
     * The name of a conversion cropped around a point for one use (see
     * Attachment focal points): the point is part of the name, so each crop
     * has its own file and moving the point gives a new URL.
     */
    public static function variantName(string $libraryName, int $x, int $y): string
    {
        return "{$libraryName}-f{$x}-{$y}";
    }

    public static function hashedName(Conversion $conversion): string
    {
        return self::PREFIX.substr(hash('sha256', self::signature($conversion)), 0, 10);
    }

    public static function signature(Conversion $conversion): string
    {
        return json_encode([
            'manipulations' => self::normalise($conversion->manipulations->toArray()),
            'keep_format' => $conversion->keepOriginalImageFormat,
            'responsive' => $conversion->generateResponsiveImages,
            'video_frame' => $conversion->extractVideoFrameAtSecond,
            'pdf_page' => $conversion->pdfPageNumber,
        ], JSON_THROW_ON_ERROR);
    }

    private static function normalise(mixed $value): mixed
    {
        if (is_array($value)) {
            ksort($value);

            return array_map(self::normalise(...), $value);
        }

        if ($value instanceof \BackedEnum) {
            return $value::class.':'.$value->value;
        }

        if ($value instanceof \UnitEnum) {
            return $value::class.':'.$value->name;
        }

        // Optimizer chains and similar services: their configuration comes
        // from the app config, not the conversion, so the class is enough.
        if (is_object($value)) {
            return $value::class;
        }

        return $value;
    }
}
