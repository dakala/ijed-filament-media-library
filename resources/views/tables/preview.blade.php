@php
    $asset = $getRecord();
    $large = ($size ?? null) === 'large';
    // Grid tiles are filled (cropped around the focal point) unless asked to show the whole image.
    $whole = $large && ($fit ?? 'cover') === 'contain';
    $preview = $asset->previewUrl();
@endphp

<div @class([
    'relative flex items-center justify-center overflow-hidden rounded-lg bg-gray-100 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10',
    'aspect-square w-full' => $large,
    'h-14 w-14' => ! $large,
])>
    @if ($preview)
        {{-- Absolutely positioned so the image's own size never sets the tile's. --}}
        <img
            src="{{ $preview }}"
            alt="{{ $asset->alt }}"
            loading="lazy"
            @class([
                'absolute inset-0 size-full',
                'object-contain p-1' => $whole,
                'object-cover' => ! $whole,
            ])
            @unless ($whole) style="object-position: {{ $asset->objectPosition() }}" @endunless
        />

        @if ($large && $asset->orientation())
            <span class="pointer-events-none absolute bottom-1.5 left-1.5 rounded bg-gray-950/60 px-1.5 py-0.5 text-[0.65rem] font-medium leading-4 text-white tabular-nums">
                {{ $asset->width }} × {{ $asset->height }}
            </span>
        @endif
    @else
        <span class="text-gray-400 dark:text-gray-500">
            @svg($asset->type->icon(), $large ? 'h-16 w-16' : 'h-7 w-7')
        </span>
    @endif
</div>
