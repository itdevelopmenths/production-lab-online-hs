@props([
    'name',
    'id',
    'label' => 'Evidence',
    'maxMb' => 5,
    'notice' => null,
])

{{-- Upload satu file (foto / PDF): klik atau tarik, dengan pratinjau, ganti, dan hapus. --}}
<div x-data="{
        file: null,
        preview: null,
        dragging: false,
        error: '',
        types: ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
        get size() {
            if (! this.file) return '';
            return this.file.size >= 1048576
                ? (this.file.size / 1048576).toFixed(1).replace('.', ',') + ' MB'
                : Math.max(1, Math.round(this.file.size / 1024)) + ' KB';
        },
        take(file) {
            this.clear();
            if (! file) return;
            if (! this.types.includes(file.type)) {
                this.error = 'Format tidak didukung. Pilih foto (JPG, PNG, WEBP) atau PDF.';
                return;
            }
            if (file.size > {{ (int) $maxMb }} * 1048576) {
                this.error = 'File lebih dari {{ (int) $maxMb }} MB. Perkecil lalu pilih lagi.';
                return;
            }
            const box = new DataTransfer();
            box.items.add(file);
            this.$refs.input.files = box.files;
            this.file = file;
            this.preview = file.type.startsWith('image/') ? URL.createObjectURL(file) : null;
        },
        clear() {
            if (this.preview) URL.revokeObjectURL(this.preview);
            this.$refs.input.value = '';
            this.file = null;
            this.preview = null;
            this.error = '';
        }
     }"
     {{ $attributes->merge(['class' => 'relative']) }}>
    <div class="mb-1 text-xs font-medium text-text-active">
        {{ $label }} <span class="font-normal text-text-muted">(opsional)</span>
    </div>

    <input x-ref="input" id="{{ $id }}" type="file" name="{{ $name }}"
           accept="image/jpeg,image/png,image/webp,application/pdf"
           aria-describedby="{{ $id }}-hint"
           :tabindex="file ? -1 : 0"
           @change="take($event.target.files[0])"
           class="peer sr-only">

    <label for="{{ $id }}" x-show="! file"
           @dragover.prevent="dragging = true"
           @dragleave.prevent="dragging = false"
           @drop.prevent="dragging = false; take($event.dataTransfer.files[0])"
           :class="dragging ? 'border-[#111111] dark:border-white bg-gray-50 dark:bg-gray-800' : 'border-gray-300 dark:border-gray-700'"
           class="flex items-center gap-3 p-3 border border-dashed border-gray-300 dark:border-gray-700 rounded-[8px] cursor-pointer transition-colors hover:bg-gray-50 dark:hover:bg-gray-800 peer-focus-visible:ring-2 peer-focus-visible:ring-gray-900/30 dark:peer-focus-visible:ring-white/40">
        <span class="size-10 shrink-0 flex items-center justify-center rounded-[6px] border border-[#E8E8E8] dark:border-border text-text-muted pointer-events-none">
            <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 15V4m0 0L8 8m4-4l4 4"/></svg>
        </span>
        <span class="min-w-0 pointer-events-none">
            <span class="block text-xs text-text-active">
                <span class="font-medium underline underline-offset-2">Pilih file</span>
                <span class="hidden sm:inline">atau tarik ke sini</span>
            </span>
            <span id="{{ $id }}-hint" class="block mt-0.5 text-[11px] text-text-muted">Foto (JPG, PNG, WEBP) atau PDF, maks {{ (int) $maxMb }} MB</span>
        </span>
    </label>

    <div x-show="file" x-cloak class="flex items-center gap-3 p-3 border border-[#E8E8E8] dark:border-border rounded-[8px]">
        <template x-if="preview">
            <img :src="preview" alt="Pratinjau evidence" class="size-10 shrink-0 object-cover rounded-[6px] border border-[#E8E8E8] dark:border-border">
        </template>
        <template x-if="! preview">
            <span class="size-10 shrink-0 flex items-center justify-center rounded-[6px] border border-[#E8E8E8] dark:border-border text-text-muted">
                <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8m-5-5l5 5m-5-5v5h5M9 13h6m-6 4h4"/></svg>
            </span>
        </template>
        <div class="min-w-0 flex-1" aria-live="polite">
            <div class="truncate text-xs font-medium text-text-active" x-text="file?.name" :title="file?.name"></div>
            <div class="mt-0.5 text-[11px] tabular-nums text-text-muted" x-text="size"></div>
        </div>
        <button type="button" @click="$refs.input.click()" class="shrink-0 px-2.5 py-1.5 text-xs font-medium border border-[#E8E8E8] dark:border-border rounded-[6px] text-text-active hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-900/30 dark:focus-visible:ring-white/40">Ganti</button>
        <button type="button" @click="clear(); $nextTick(() => $refs.input.focus())" class="shrink-0 px-2.5 py-1.5 text-xs font-medium rounded-[6px] text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-600/40">Hapus</button>
    </div>

    <p x-show="error" x-cloak x-text="error" role="alert" class="mt-1 text-[11px] font-medium text-rose-600 dark:text-rose-400"></p>
    @error($name)<p x-show="! error && ! file" class="mt-1 text-[11px] font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
    @if($notice)<p x-show="! file" class="mt-1 text-[11px] text-text-muted">{{ $notice }}</p>@endif
</div>
