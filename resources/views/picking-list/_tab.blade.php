<div class="mb-3">
    <x-status-tabs :items="[
        ['key' => 'permintaan', 'label' => 'Permintaan', 'href' => route('requests.index')],
        ['key' => 'picking', 'label' => 'Picking List', 'href' => route('picking-list.index')],
    ]" :active="$aktif" />
</div>
