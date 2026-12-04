@php
    $asset = $getRecord();
    $large = ($size ?? null) === 'large';
    $preview = $asset->previewUrl();
@endphp

<div @class([
    'relative flex items-center justify-center overflow-hidden rounded-lg bg-gray-100 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10',
    'aspect-square w-full' => $large,
    'h-14 w-14' => ! $large,
])>
    @if ($preview)
        {{-- Absolutely positioned so the image's own size never sets the tile's. --}}
        <img src="{{ $preview }}" alt="{{ $asset->alt }}" loading="lazy" class="absolute inset-0 size-full object-contain p-1" />
    @else
        <span class="text-gray-400 dark:text-gray-500">
            @svg($asset->type->icon(), $large ? 'h-16 w-16' : 'h-7 w-7')
        </span>
    @endif
</div>
