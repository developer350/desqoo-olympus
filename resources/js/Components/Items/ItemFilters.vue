<script setup lang="ts">
import { RotateCcw, Search } from 'lucide-vue-next';

interface Props {
    search: string;
    itemCategoryId: string;
    itemTypeId: string;
    stockUomId: string;
    status: string;
    trackBatchLot: string;
    trackSerialNumber: string;
    stockAvailability: string;
    allowPurchase: string;
    productionAllowed: string;
    hasActiveFilters: boolean;
    categories: Array<{ id: number; category_name: string; category_code: string }>;
    itemTypes: Array<{ id: number; item_type_name: string; item_type_code: string }>;
    uoms: Array<{ id: number; unit_name: string; unit_symbol: string }>;
}

defineProps<Props>();

const emit = defineEmits<{
    (e: 'update:search', val: string): void;
    (e: 'update:itemCategoryId', val: string): void;
    (e: 'update:itemTypeId', val: string): void;
    (e: 'update:stockUomId', val: string): void;
    (e: 'update:status', val: string): void;
    (e: 'update:trackBatchLot', val: string): void;
    (e: 'update:trackSerialNumber', val: string): void;
    (e: 'update:stockAvailability', val: string): void;
    (e: 'update:allowPurchase', val: string): void;
    (e: 'update:productionAllowed', val: string): void;
    (e: 'clear'): void;
}>();
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-5">
            <!-- Search -->
            <div class="lg:col-span-2">
                <label for="item-search" class="sr-only">Search items</label>
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                        aria-hidden="true"
                    />
                    <input
                        id="item-search"
                        type="search"
                        :value="search"
                        placeholder="Search by code, name, short name, HSN, reference..."
                        class="block w-full rounded-lg border border-slate-300 bg-white py-2 pr-3 pl-9 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                        @input="emit('update:search', ($event.target as HTMLInputElement).value)"
                    />
                </div>
            </div>

            <!-- Category -->
            <div>
                <label for="filter-category" class="sr-only">Category</label>
                <select
                    id="filter-category"
                    :value="itemCategoryId"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="emit('update:itemCategoryId', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">All Categories</option>
                    <option v-for="cat in categories" :key="cat.id" :value="String(cat.id)">
                        {{ cat.category_name }}
                    </option>
                </select>
            </div>

            <!-- Item Type -->
            <div>
                <label for="filter-item-type" class="sr-only">Item Type</label>
                <select
                    id="filter-item-type"
                    :value="itemTypeId"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="emit('update:itemTypeId', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">All Item Types</option>
                    <option v-for="type in itemTypes" :key="type.id" :value="String(type.id)">
                        {{ type.item_type_name }}
                    </option>
                </select>
            </div>

            <!-- Stock UOM -->
            <div>
                <label for="filter-uom" class="sr-only">Stock UOM</label>
                <select
                    id="filter-uom"
                    :value="stockUomId"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="emit('update:stockUomId', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">All Stock UOMs</option>
                    <option v-for="uom in uoms" :key="uom.id" :value="String(uom.id)">
                        {{ uom.unit_name }} ({{ uom.unit_symbol }})
                    </option>
                </select>
            </div>

            <!-- Status -->
            <div>
                <label for="filter-status" class="sr-only">Status</label>
                <select
                    id="filter-status"
                    :value="status"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="emit('update:status', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>

            <!-- Batch Tracking -->
            <div>
                <label for="filter-batch" class="sr-only">Batch Tracking</label>
                <select
                    id="filter-batch"
                    :value="trackBatchLot"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="emit('update:trackBatchLot', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">Batch Tracking: All</option>
                    <option value="yes">Batch Tracked: Yes</option>
                    <option value="no">Batch Tracked: No</option>
                </select>
            </div>

            <!-- Serial Tracking -->
            <div>
                <label for="filter-serial" class="sr-only">Serial Tracking</label>
                <select
                    id="filter-serial"
                    :value="trackSerialNumber"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="emit('update:trackSerialNumber', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">Serial Tracking: All</option>
                    <option value="yes">Serial Tracked: Yes</option>
                    <option value="no">Serial Tracked: No</option>
                </select>
            </div>

            <!-- Purchase Allowed -->
            <div>
                <label for="filter-purchase" class="sr-only">Purchase Allowed</label>
                <select
                    id="filter-purchase"
                    :value="allowPurchase"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="emit('update:allowPurchase', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">Purchase: All</option>
                    <option value="yes">Purchase Allowed</option>
                    <option value="no">Purchase Disabled</option>
                </select>
            </div>

            <!-- Production Allowed & Clear -->
            <div class="flex items-center gap-2">
                <label for="filter-production" class="sr-only">Production Allowed</label>
                <select
                    id="filter-production"
                    :value="productionAllowed"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="emit('update:productionAllowed', ($event.target as HTMLSelectElement).value)"
                >
                    <option value="">Production: All</option>
                    <option value="yes">Production Allowed</option>
                    <option value="no">Production Disabled</option>
                </select>

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    title="Clear all filters"
                    @click="emit('clear')"
                >
                    <RotateCcw class="h-4 w-4" aria-hidden="true" />
                    Clear
                </button>
            </div>
        </div>
    </div>
</template>
