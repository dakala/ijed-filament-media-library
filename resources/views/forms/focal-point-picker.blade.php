<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            x: $wire.$entangle(@js($getSiblingStatePath('focal_x'))),
            y: $wire.$entangle(@js($getSiblingStatePath('focal_y'))),
            set(event) {
                const box = event.currentTarget.getBoundingClientRect()
                this.x = Math.round(Math.min(100, Math.max(0, (event.clientX - box.left) / box.width * 100)) * 100) / 100
                this.y = Math.round(Math.min(100, Math.max(0, (event.clientY - box.top) / box.height * 100)) * 100) / 100
            },
            defaultPoint: @js($getDefaultPoint()),
            reset() { this.x = null; this.y = null },
            px() { return this.x ?? this.defaultPoint[0] },
            py() { return this.y ?? this.defaultPoint[1] },
            position() { return `${this.px()}% ${this.py()}%` },
        }"
        class="flex flex-col gap-3"
    >
        <div class="relative cursor-crosshair overflow-hidden rounded-lg ring-1 ring-gray-950/10 dark:ring-white/10" x-on:click="set($event)">
            {{-- The original, not the small preview: this is shown at the full form width. --}}
            <img src="{{ $getImageUrl() }}" alt="" class="block w-full select-none" draggable="false" />
            <span
                class="pointer-events-none absolute size-6 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white shadow-[0_0_0_2px_rgba(0,0,0,0.45)]"
                x-bind:style="`left: ${px()}%; top: ${py()}%`"
            ></span>
        </div>

        <div class="flex items-end gap-3">
            <figure class="w-20">
                <div class="aspect-square overflow-hidden rounded ring-1 ring-gray-950/10 dark:ring-white/10">
                    <img src="{{ $getImageUrl() }}" alt="" class="size-full object-cover" x-bind:style="`object-position: ${position()}`" />
                </div>
                <figcaption class="mt-1 text-xs text-gray-500 dark:text-gray-400">Square</figcaption>
            </figure>
            <figure class="w-36">
                <div class="aspect-video overflow-hidden rounded ring-1 ring-gray-950/10 dark:ring-white/10">
                    <img src="{{ $getImageUrl() }}" alt="" class="size-full object-cover" x-bind:style="`object-position: ${position()}`" />
                </div>
                <figcaption class="mt-1 text-xs text-gray-500 dark:text-gray-400">Wide</figcaption>
            </figure>
            <div class="ml-auto">
                <x-filament::link tag="button" type="button" size="sm" color="gray" x-on:click="reset()" x-show="x !== null" x-cloak>
                    {{ $getResetLabel() }}
                </x-filament::link>
            </div>
        </div>
    </div>
</x-dynamic-component>
