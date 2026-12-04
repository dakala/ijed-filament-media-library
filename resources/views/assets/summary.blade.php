@php($asset ??= null)
@if ($asset)

    <div class="flex flex-col gap-4">
        <a href="{{ $asset->url() }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg bg-gray-100 ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/10">
            @if ($asset->type === \Ijed\FilamentMediaLibrary\Support\AssetType::Image && $asset->url())
                <img src="{{ $asset->url() }}" alt="{{ $asset->alt }}" class="max-h-80 w-full object-contain" />
            @else
                <span class="flex aspect-video items-center justify-center text-gray-400 dark:text-gray-500">
                    @svg($asset->type->icon(), 'h-16 w-16')
                </span>
            @endif
        </a>

        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            <dt class="text-gray-500 dark:text-gray-400">Type</dt>
            <dd class="text-gray-950 dark:text-white">{{ $asset->type->label() }} <span class="text-gray-500 dark:text-gray-400">({{ $asset->mime_type }})</span></dd>

            <dt class="text-gray-500 dark:text-gray-400">Size</dt>
            <dd class="text-gray-950 dark:text-white">{{ $asset->humanSize() }}</dd>

            @if ($asset->width && $asset->height)
                <dt class="text-gray-500 dark:text-gray-400">Dimensions</dt>
                <dd class="text-gray-950 dark:text-white">{{ $asset->width }} × {{ $asset->height }} px</dd>
            @endif

            <dt class="text-gray-500 dark:text-gray-400">File name</dt>
            <dd class="truncate text-gray-950 dark:text-white" title="{{ $asset->file()?->file_name }}">{{ $asset->file()?->file_name }}</dd>

            <dt class="text-gray-500 dark:text-gray-400">Added</dt>
            <dd class="text-gray-950 dark:text-white">{{ $asset->created_at?->format('j M Y, H:i') }}</dd>
        </dl>

        <div>
            <h3 class="text-sm font-medium text-gray-950 dark:text-white">Used in</h3>

            @if (($usages ?? []) === [])
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Not used anywhere yet.</p>
            @else
                <ul class="mt-2 divide-y divide-gray-950/5 text-sm dark:divide-white/10">
                    @foreach ($usages as $usage)
                        <li class="flex items-baseline justify-between gap-3 py-1.5">
                            <span class="min-w-0">
                                @if ($usage['url'])
                                    <a href="{{ $usage['url'] }}" class="truncate font-medium text-primary-600 hover:underline dark:text-primary-400">{{ $usage['label'] }}</a>
                                @else
                                    <span class="truncate font-medium text-gray-950 dark:text-white">{{ $usage['label'] }}</span>
                                @endif
                                <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $usage['type'] }} · {{ $usage['collection'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
@endif
