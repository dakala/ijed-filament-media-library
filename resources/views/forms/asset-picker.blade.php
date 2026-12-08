@php
    use Ijed\FilamentMediaLibrary\Support\AssetType;

    $typeOptions = $getTypeOptions();
    $tagOptions = $getTagOptions();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.$entangle(@js($getStatePath())),
            multiple: @js($isMultiple()),
            items: [],
            search: '',
            type: '',
            tag: '',
            page: 1,
            hasMore: false,
            loading: false,
            requestId: 0,
            selected: {},
            // A reset (first open, new search or type) always runs and wins;
            // a later page only loads when none is in flight.
            async load(reset = false) {
                if (! reset && (this.loading || ! this.hasMore)) return
                const request = ++this.requestId
                const page = reset ? 1 : this.page
                this.loading = true
                try {
                    const result = await $wire.callSchemaComponentMethod(@js($getKey()), 'getLibraryPage', {
                        search: this.search,
                        type: this.type || null,
                        tag: this.tag || null,
                        page,
                    })
                    if (request !== this.requestId) return
                    const known = new Set(reset ? [] : this.items.map((item) => item.id))
                    const fresh = result.items.filter((item) => ! known.has(item.id))
                    this.items = reset ? fresh : [...this.items, ...fresh]
                    this.hasMore = result.hasMore
                    this.page = page + 1
                } finally {
                    if (request === this.requestId) this.loading = false
                }
                if (reset) this.$refs.scroller.scrollTop = 0
                this.$nextTick(() => this.fill())
            },
            // Load the next page when the grid is scrolled near its end, or is
            // not yet tall enough to scroll.
            fill() {
                const scroller = this.$refs.scroller
                if (scroller && scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 300) {
                    this.load()
                }
            },
            ids() {
                return Array.isArray(this.state) ? this.state.map(Number) : []
            },
            isSelected(id) {
                return this.ids().includes(id)
            },
            toggle(item) {
                this.selected[item.id] = item
                if (! this.multiple) {
                    this.state = this.isSelected(item.id) ? [] : [item.id]
                    return
                }
                this.state = this.isSelected(item.id)
                    ? this.ids().filter((id) => id !== item.id)
                    : [...this.ids(), item.id]
            },
        }"
        x-init="load(true); $watch('search', () => load(true)); $watch('type', () => load(true)); $watch('tag', () => load(true))"
        class="flex flex-col gap-4"
    >
        <div class="flex flex-wrap items-center gap-3">
            <div class="min-w-48 flex-1">
                <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                    <x-filament::input
                        type="search"
                        placeholder="Search by name, alt text, caption or tag"
                        x-model.debounce.400ms="search"
                    />
                </x-filament::input.wrapper>
            </div>

            @if (count($typeOptions) > 1)
                <div class="w-44">
                    <x-filament::input.wrapper>
                        <x-filament::input.select x-model="type">
                            <option value="">All types</option>
                            @foreach ($typeOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            @endif

            @if (count($tagOptions) > 0)
                <div class="w-48">
                    <x-filament::input.wrapper>
                        <x-filament::input.select x-model="tag">
                            <option value="">All tags</option>
                            @foreach ($tagOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            @endif

            <p class="text-sm text-gray-500 dark:text-gray-400" x-show="ids().length" x-cloak>
                <span x-text="ids().length"></span> selected
            </p>
        </div>

        <div x-ref="scroller" x-on:scroll.throttle.150ms="fill()" class="max-h-[60vh] overflow-y-auto pr-1">
            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6" role="listbox" :aria-multiselectable="multiple">
                <template x-for="item in items" :key="item.id">
                    <li>
                        <button
                            type="button"
                            role="option"
                            :aria-selected="isSelected(item.id)"
                            x-on:click="toggle(item)"
                            class="group relative flex w-full cursor-pointer flex-col overflow-hidden rounded-lg bg-white text-left ring-1 ring-gray-950/10 transition hover:ring-gray-950/25 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:bg-white/5 dark:ring-white/10 dark:hover:ring-white/25"
                            :class="isSelected(item.id) && 'ring-2! ring-primary-600! dark:ring-primary-500!'"
                        >
                            <span class="flex aspect-square w-full items-center justify-center bg-gray-100 dark:bg-white/5">
                                <template x-if="item.preview">
                                    <img :src="item.preview" :alt="item.name" loading="lazy" class="h-full w-full object-cover" :style="`object-position: ${item.position}`" />
                                </template>
                                <template x-if="! item.preview">
                                    <span class="text-gray-400 dark:text-gray-500">
                                        @foreach (AssetType::cases() as $assetType)
                                            <span x-show="item.type === @js($assetType->value)">
                                                @svg($assetType->icon(), 'h-12 w-12')
                                            </span>
                                        @endforeach
                                    </span>
                                </template>
                            </span>
                            <span class="block px-2 py-1.5">
                                <span class="block truncate text-xs font-medium text-gray-950 dark:text-white" x-text="item.name"></span>
                                <span class="block truncate text-xs text-gray-500 dark:text-gray-400" x-text="item.meta"></span>
                            </span>
                            <span
                                x-show="isSelected(item.id)"
                                x-cloak
                                class="absolute right-2 top-2 flex h-6 w-6 items-center justify-center rounded-full bg-primary-600 text-white shadow"
                            >
                                @svg('heroicon-m-check', 'h-4 w-4')
                            </span>
                        </button>
                    </li>
                </template>
            </ul>

            <p x-show="! loading && items.length === 0" x-cloak class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                No media found.
            </p>

            <div x-show="hasMore && ! loading" x-cloak class="flex justify-center py-4">
                <x-filament::button color="gray" size="sm" x-on:click="load()">Load more</x-filament::button>
            </div>

            <div x-show="loading" x-cloak class="flex justify-center py-4">
                <x-filament::loading-indicator class="h-6 w-6 text-gray-400" />
            </div>
        </div>
    </div>
</x-dynamic-component>
