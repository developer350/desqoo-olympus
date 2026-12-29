<script setup lang="ts">
import { onMounted, onUnmounted } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Edit3, ExternalLink, X } from 'lucide-vue-next';
import StorageLocationStatusBadge from '@/Components/StorageLocations/StorageLocationStatusBadge.vue';
import StorageLocationTypeBadge from '@/Components/StorageLocations/StorageLocationTypeBadge.vue';
import { routes } from '@/lib/routes';
import type { StorageLocationRecord } from '@/types/storage-locations';

const props = defineProps<{
    location: StorageLocationRecord | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.location) {
        emit('close');
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div
        v-if="location"
        class="fixed inset-0 z-50 flex justify-end bg-slate-900/40 backdrop-blur-[1px]"
        @click.self="emit('close')"
    >
        <aside
            class="flex h-full w-full max-w-md flex-col bg-white shadow-xl"
            role="dialog"
            aria-modal="true"
            :aria-label="`Details for ${location.location_name}`"
        >
            <div class="flex items-start justify-between border-b border-slate-200 px-5 py-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-xs font-semibold text-blue-700">
                            {{ location.location_code }}
                        </span>
                        <StorageLocationStatusBadge :status="location.status" />
                    </div>
                    <h2 class="mt-1 text-base font-bold text-slate-900">
                        {{ location.location_name }}
                    </h2>
                </div>
                <button
                    type="button"
                    aria-label="Close detail drawer"
                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                    @click="emit('close')"
                >
                    <X class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <div class="flex-1 space-y-5 overflow-y-auto p-5 text-sm">
                <div class="flex flex-wrap items-center gap-2">
                    <StorageLocationTypeBadge
                        :type="location.location_type"
                        :label="location.location_type_label"
                    />
                    <span
                        v-if="location.warehouse"
                        class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700"
                    >
                        {{ location.warehouse.warehouse_code }} — {{ location.warehouse.warehouse_name }}
                    </span>
                </div>

                <dl class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 text-xs">
                    <div>
                        <dt class="text-slate-500">Parent Location</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">
                            {{ location.parent ? `${location.parent.location_code} — ${location.parent.location_name}` : 'Root' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Zone / Aisle / Row</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">
                            {{ [location.zone_code, location.aisle, location.row].filter(Boolean).join(' / ') || '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Area Name</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">
                            {{ location.area_name || '—' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Racks / Children</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums text-slate-900">
                            {{ location.racks_count }} racks · {{ location.children_count }} child(ren)
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Capacity</dt>
                        <dd class="mt-0.5 font-semibold tabular-nums text-slate-900">
                            {{
                                location.capacity_tracking && location.maximum_capacity
                                    ? `${location.maximum_capacity} ${location.capacity_unit?.unit_symbol ?? ''}`
                                    : 'Not tracked'
                            }}
                        </dd>
                    </div>
                </dl>

                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-500">
                        Storage Rules
                    </h3>
                    <div class="mt-2 grid grid-cols-2 gap-2 text-xs">
                        <div class="rounded-lg border border-slate-200 px-2.5 py-1.5">
                            Receipt: <span class="font-semibold">{{ location.allow_stock_receipt ? 'Allowed' : 'No' }}</span>
                        </div>
                        <div class="rounded-lg border border-slate-200 px-2.5 py-1.5">
                            Issue: <span class="font-semibold">{{ location.allow_stock_issue ? 'Allowed' : 'No' }}</span>
                        </div>
                        <div class="rounded-lg border border-slate-200 px-2.5 py-1.5">
                            Transfer: <span class="font-semibold">{{ location.allow_stock_transfer ? 'Allowed' : 'No' }}</span>
                        </div>
                        <div class="rounded-lg border border-slate-200 px-2.5 py-1.5">
                            Prod Issue: <span class="font-semibold">{{ location.allow_production_issue ? 'Allowed' : 'No' }}</span>
                        </div>
                        <div class="rounded-lg border border-slate-200 px-2.5 py-1.5">
                            Finished Goods: <span class="font-semibold">{{ location.allow_finished_goods ? 'Allowed' : 'No' }}</span>
                        </div>
                        <div class="rounded-lg border border-slate-200 px-2.5 py-1.5">
                            Mixed Items: <span class="font-semibold">{{ location.allow_mixed_items ? 'Allowed' : 'No' }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3.5">
                <Link
                    v-if="location.can.update"
                    :href="routes.storageLocationEdit(location.id)"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                >
                    <Edit3 class="h-3.5 w-3.5" aria-hidden="true" />
                    Edit
                </Link>
                <Link
                    :href="routes.storageLocationShow(location.id)"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                >
                    View Full Details
                    <ExternalLink class="h-3.5 w-3.5" aria-hidden="true" />
                </Link>
            </div>
        </aside>
    </div>
</template>
