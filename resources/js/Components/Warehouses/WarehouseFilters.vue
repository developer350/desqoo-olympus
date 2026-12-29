<script setup lang="ts">
import { RotateCcw, Search } from 'lucide-vue-next';
import type { WarehouseTypeOption } from '@/types/warehouses';

interface Props {
    search: string;
    warehouseType: string;
    status: string;
    perPage: number;
    hasActiveFilters: boolean;
    warehouseTypes: WarehouseTypeOption[];
}

defineProps<Props>();

const emit = defineEmits<{
    'update:search': [value: string];
    'update:warehouseType': [value: string];
    'update:status': [value: string];
    'update:perPage': [value: number];
    reset: [];
}>();
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-3">
                <!-- Search -->
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        aria-hidden="true"
                    />
                    <input
                        type="search"
                        :value="search"
                        placeholder="Search code, name, city, contact..."
                        aria-label="Search warehouses"
                        class="w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        @input="emit('update:search', ($event.target as HTMLInputElement).value)"
                    />
                </div>

                <!-- Warehouse Type Filter -->
                <div>
                    <select
                        :value="warehouseType"
                        aria-label="Filter by warehouse type"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        @change="emit('update:warehouseType', ($event.target as HTMLSelectElement).value)"
                    >
                        <option value="all">All Warehouse Types</option>
                        <option
                            v-for="opt in warehouseTypes"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </option>
                    </select>
                </div>

                <!-- Status Filter -->
                <div>
                    <select
                        :value="status"
                        aria-label="Filter by status"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        @change="emit('update:status', ($event.target as HTMLSelectElement).value)"
                    >
                        <option value="all">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2.5 lg:justify-end">
                <div class="flex items-center gap-2">
                    <label for="warehouse-per-page" class="text-xs font-medium text-slate-500">
                        Rows:
                    </label>
                    <select
                        id="warehouse-per-page"
                        :value="perPage"
                        class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-700 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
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
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    @click="emit('reset')"
                >
                    <RotateCcw class="h-3.5 w-3.5" aria-hidden="true" />
                    Reset
                </button>
            </div>
        </div>
    </div>
</template>
