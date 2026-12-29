<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Edit3, ExternalLink, X } from 'lucide-vue-next';
import RackStatusBadge from '@/Components/Racks/RackStatusBadge.vue';
import RackTypeBadge from '@/Components/Racks/RackTypeBadge.vue';
import { routes } from '@/lib/routes';
import type { RackRecord } from '@/types/racks';

defineProps<{
    rack: RackRecord | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'edit', rack: RackRecord): void;
}>();
</script>

<template>
    <Teleport to="body">
        <div
            v-if="rack"
            class="fixed inset-0 z-50 flex justify-end bg-slate-900/40 backdrop-blur-[1px]"
            role="dialog"
            aria-modal="true"
            aria-label="Rack quick details"
            @click.self="emit('close')"
        >
            <div class="flex h-full w-full max-w-md flex-col bg-white shadow-2xl">
                <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-4">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700">
                                {{ rack.rack_code }}
                            </span>
                            <RackStatusBadge :status="rack.status" />
                        </div>
                        <h2 class="mt-1.5 text-lg font-semibold text-slate-900">
                            {{ rack.rack_name }}
                        </h2>
                        <div class="mt-1">
                            <RackTypeBadge :type="rack.rack_type" :label="rack.rack_type_label" />
                        </div>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                        aria-label="Close drawer"
                        @click="emit('close')"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5 text-sm">
                    <div class="grid grid-cols-2 gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                        <div>
                            <p class="text-xs text-slate-500">Warehouse</p>
                            <p class="mt-0.5 font-medium text-slate-900">
                                {{ rack.warehouse?.warehouse_name ?? '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500">Storage Location</p>
                            <p class="mt-0.5 font-medium text-slate-900">
                                {{ rack.storage_location?.location_name ?? '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500">Zone / Aisle / Row</p>
                            <p class="mt-0.5 font-medium text-slate-900">
                                {{ [rack.zone_code, rack.aisle, rack.row].filter(Boolean).join(' / ') || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500">Rack Number</p>
                            <p class="mt-0.5 font-mono font-medium text-slate-900">
                                {{ rack.rack_number || '—' }}
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500">Shelves / Levels</p>
                            <p class="mt-0.5 font-semibold text-slate-900">
                                {{ rack.shelf_count }}
                                <span class="text-xs font-normal text-slate-500">({{ rack.shelves_count }} defined)</span>
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500">Bins</p>
                            <p class="mt-0.5 font-semibold text-slate-900">
                                {{ rack.bin_count }}
                                <span class="text-xs font-normal text-slate-500">({{ rack.bins_count }} defined)</span>
                            </p>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            Capacity Configuration
                        </h3>
                        <div class="mt-2 space-y-2 rounded-xl border border-slate-200 p-4">
                            <div class="flex justify-between">
                                <span class="text-slate-500">Capacity Tracking</span>
                                <span class="font-medium text-slate-900">
                                    {{ rack.capacity_tracking ? 'Enabled' : 'Disabled' }}
                                </span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Maximum Capacity</span>
                                <span class="font-medium text-slate-900">
                                    {{
                                        rack.maximum_capacity
                                            ? `${rack.maximum_capacity} ${rack.capacity_unit?.unit_symbol ?? ''}`
                                            : '—'
                                    }}
                                </span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-500">Max Weight / Shelf</span>
                                <span class="font-medium text-slate-900">
                                    {{ rack.max_weight_per_shelf ?? '—' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div v-if="rack.description">
                        <h3 class="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            Description
                        </h3>
                        <p class="mt-1.5 text-slate-700">{{ rack.description }}</p>
                    </div>

                    <div v-if="rack.remarks">
                        <h3 class="text-xs font-semibold tracking-wide text-slate-500 uppercase">
                            Remarks
                        </h3>
                        <p class="mt-1.5 text-slate-700">{{ rack.remarks }}</p>
                    </div>
                </div>

                <div class="flex items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-6 py-3.5">
                    <button
                        v-if="rack.can.update"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-sm font-medium text-slate-700 shadow-xs transition hover:bg-slate-50"
                        @click="emit('edit', rack)"
                    >
                        <Edit3 class="h-4 w-4" aria-hidden="true" />
                        Edit
                    </button>
                    <Link
                        :href="routes.rackShow(rack.id)"
                        class="ml-auto inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white shadow-xs transition hover:bg-blue-700"
                    >
                        Open Full Details
                        <ExternalLink class="h-4 w-4" aria-hidden="true" />
                    </Link>
                </div>
            </div>
        </div>
    </Teleport>
</template>
