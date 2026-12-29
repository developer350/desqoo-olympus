<script setup lang="ts">
import { computed } from 'vue';
import { RotateCcw, Search } from 'lucide-vue-next';
import type {
    RackStorageLocationRef,
    RackTypeOption,
    RackWarehouseRef,
} from '@/types/racks';

const props = defineProps<{
    search: string;
    warehouseId: string;
    storageLocationId: string;
    rackType: string;
    zoneCode: string;
    status: string;
    perPage: number;
    warehouses: RackWarehouseRef[];
    storageLocations: RackStorageLocationRef[];
    rackTypes: RackTypeOption[];
    zoneOptions: string[];
    hasActiveFilters: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:search', value: string): void;
    (e: 'update:warehouseId', value: string): void;
    (e: 'update:storageLocationId', value: string): void;
    (e: 'update:rackType', value: string): void;
    (e: 'update:zoneCode', value: string): void;
    (e: 'update:status', value: string): void;
    (e: 'update:perPage', value: number): void;
    (e: 'reset'): void;
}>();

const filteredLocations = computed(() => {
    if (!props.warehouseId) return props.storageLocations;
    const wid = Number(props.warehouseId);
    return props.storageLocations.filter((l) => l.warehouse_id === wid);
});
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    aria-hidden="true"
                />
                <input
                    :value="search"
                    type="text"
                    placeholder="Search code, name, rack #, zone..."
                    aria-label="Search racks"
                    class="w-full rounded-lg border border-slate-200 bg-white py-2 pr-3 pl-9 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    @input="emit('update:search', ($event.target as HTMLInputElement).value)"
                />
            </div>

            <select
                :value="warehouseId"
                aria-label="Filter by warehouse"
                class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                @change="emit('update:warehouseId', ($event.target as HTMLSelectElement).value)"
            >
                <option value="">All Warehouses</option>
                <option
                    v-for="wh in warehouses"
                    :key="wh.id"
                    :value="String(wh.id)"
                >
                    {{ wh.warehouse_code }} — {{ wh.warehouse_name }}
                </option>
            </select>

            <select
                :value="storageLocationId"
                aria-label="Filter by storage location"
                class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                @change="emit('update:storageLocationId', ($event.target as HTMLSelectElement).value)"
            >
                <option value="">All Storage Locations</option>
                <option
                    v-for="loc in filteredLocations"
                    :key="loc.id"
                    :value="String(loc.id)"
                >
                    {{ loc.location_code }} — {{ loc.location_name }}
                </option>
            </select>

            <select
                :value="rackType"
                aria-label="Filter by rack type"
                class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                @change="emit('update:rackType', ($event.target as HTMLSelectElement).value)"
            >
                <option value="">All Rack Types</option>
                <option
                    v-for="opt in rackTypes"
                    :key="opt.value"
                    :value="opt.value"
                >
                    {{ opt.label }}
                </option>
            </select>

            <select
                :value="zoneCode"
                aria-label="Filter by zone"
                class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                @change="emit('update:zoneCode', ($event.target as HTMLSelectElement).value)"
            >
                <option value="">All Zones</option>
                <option v-for="z in zoneOptions" :key="z" :value="z">
                    Zone {{ z }}
                </option>
            </select>

            <select
                :value="status"
                aria-label="Filter by status"
                class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                @change="emit('update:status', ($event.target as HTMLSelectElement).value)"
            >
                <option value="">All Statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>

        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
            <div class="flex items-center gap-2 text-xs text-slate-500">
                <span>Rows per page:</span>
                <select
                    :value="perPage"
                    aria-label="Rows per page"
                    class="rounded-md border border-slate-200 bg-white px-2 py-1 text-xs font-medium text-slate-700 focus:border-blue-600 focus:outline-none"
                    @change="emit('update:perPage', Number(($event.target as HTMLSelectElement).value))"
                >
                    <option :value="10">10</option>
                    <option :value="15">15</option>
                    <option :value="25">25</option>
                    <option :value="50">50</option>
                    <option :value="100">100</option>
                </select>
            </div>

            <button
                v-if="hasActiveFilters"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                @click="emit('reset')"
            >
                <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
                Reset filters
            </button>
        </div>
    </div>
</template>
