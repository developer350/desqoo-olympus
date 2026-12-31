<script setup lang="ts">
import { computed } from 'vue';
import { RotateCcw, Search } from 'lucide-vue-next';
import type { SerialLifecycleStatusOption } from '@/types/serialNumbers';

interface Props {
    search: string;
    itemId: string;
    warehouseId: string;
    storageLocationId: string;
    lifecycleStatus: string;
    perPage: number;
    items: Array<{ id: number; item_code: string; item_name: string }>;
    warehouses: Array<{ id: number; warehouse_code: string; warehouse_name: string }>;
    storageLocations: Array<{ id: number; warehouse_id: number; location_code: string; location_name: string }>;
    lifecycleStatuses: SerialLifecycleStatusOption[];
    hasActiveFilters: boolean;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'update:search', val: string): void;
    (e: 'update:itemId', val: string): void;
    (e: 'update:warehouseId', val: string): void;
    (e: 'update:storageLocationId', val: string): void;
    (e: 'update:lifecycleStatus', val: string): void;
    (e: 'update:perPage', val: number): void;
    (e: 'reset'): void;
}>();

const filteredLocations = computed(() => {
    if (!props.warehouseId) return props.storageLocations;
    const whId = Number(props.warehouseId);
    return props.storageLocations.filter((loc) => loc.warehouse_id === whId);
});

function onWarehouseChange(val: string): void {
    emit('update:warehouseId', val);
    emit('update:storageLocationId', '');
}
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6">
            <div class="sm:col-span-2">
                <label for="sn-filter-search" class="sr-only">Search serial numbers</label>
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        aria-hidden="true"
                    />
                    <input
                        id="sn-filter-search"
                        type="text"
                        :value="search"
                        placeholder="Search serial, ref, or item..."
                        class="w-full rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                        @input="emit('update:search', ($event.target as HTMLInputElement).value)"
                    />
                </div>
            </div>

            <div>
                <label for="sn-filter-item" class="sr-only">Item</label>
                <select
                    id="sn-filter-item"
                    :value="itemId"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                    @change="emit('update:itemId', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">All Items</option>
                    <option v-for="item in items" :key="item.id" :value="String(item.id)">
                        {{ item.item_code }} — {{ item.item_name }}
                    </option>
                </select>
            </div>

            <div>
                <label for="sn-filter-warehouse" class="sr-only">Warehouse</label>
                <select
                    id="sn-filter-warehouse"
                    :value="warehouseId"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                    @change="onWarehouseChange(($event.target as HTMLSelectElement).value)"
                >
                    <option value="">All Warehouses</option>
                    <option v-for="wh in warehouses" :key="wh.id" :value="String(wh.id)">
                        {{ wh.warehouse_name }}
                    </option>
                </select>
            </div>

            <div>
                <label for="sn-filter-location" class="sr-only">Storage Location</label>
                <select
                    id="sn-filter-location"
                    :value="storageLocationId"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                    @change="emit('update:storageLocationId', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">All Locations</option>
                    <option v-for="loc in filteredLocations" :key="loc.id" :value="String(loc.id)">
                        {{ loc.location_name }}
                    </option>
                </select>
            </div>

            <div class="flex items-center gap-2">
                <label for="sn-filter-lifecycle" class="sr-only">Lifecycle Status</label>
                <select
                    id="sn-filter-lifecycle"
                    :value="lifecycleStatus"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                    @change="emit('update:lifecycleStatus', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">Lifecycle: All</option>
                    <option v-for="opt in lifecycleStatuses" :key="opt.value" :value="opt.value">
                        {{ opt.label }}
                    </option>
                </select>

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    title="Reset filters"
                    class="inline-flex shrink-0 items-center justify-center rounded-lg border border-slate-300 bg-white p-2 text-slate-600 hover:bg-slate-50"
                    @click="emit('reset')"
                >
                    <RotateCcw class="h-4 w-4" aria-hidden="true" />
                    <span class="sr-only">Reset filters</span>
                </button>
            </div>
        </div>

        <div class="mt-3 flex items-center justify-end gap-2 border-t border-slate-100 pt-2.5 text-xs text-slate-500">
            <label for="sn-per-page">Rows per page:</label>
            <select
                id="sn-per-page"
                :value="perPage"
                class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-700 focus:border-blue-500 focus:outline-none"
                @change="emit('update:perPage', Number(($event.target as HTMLSelectElement).value))"
            >
                <option :value="10">10</option>
                <option :value="15">15</option>
                <option :value="25">25</option>
                <option :value="50">50</option>
                <option :value="100">100</option>
            </select>
        </div>
    </div>
</template>
