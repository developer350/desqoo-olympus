<script setup lang="ts">
import { RotateCcw, Search } from 'lucide-vue-next';

defineProps<{
    search: string;
    status: string;
    maintainStock: string;
    perPage: number;
    hasActiveFilters: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:search', value: string): void;
    (e: 'update:status', value: string): void;
    (e: 'update:maintainStock', value: string): void;
    (e: 'update:perPage', value: number): void;
    (e: 'reset'): void;
}>();
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
            <div class="lg:col-span-5">
                <label class="sr-only" for="item-type-search">
                    Search item types
                </label>
                <div class="relative">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400"
                    />
                    <input
                        id="item-type-search"
                        type="text"
                        :value="search"
                        placeholder="Search by type code or name..."
                        class="w-full rounded-lg border border-slate-300 bg-white py-2 pr-3 pl-9 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                        @input="
                            emit(
                                'update:search',
                                ($event.target as HTMLInputElement).value
                            )
                        "
                    />
                </div>
            </div>

            <div class="lg:col-span-3">
                <label class="sr-only" for="item-type-state-filter">
                    Filter by status
                </label>
                <select
                    id="item-type-state-filter"
                    :value="status"
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="
                        emit(
                            'update:status',
                            ($event.target as HTMLSelectElement).value
                        )
                    "
                >
                    <option value="">All Statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>

            <div class="lg:col-span-2">
                <label class="sr-only" for="item-type-stock-filter">
                    Filter by maintain stock
                </label>
                <select
                    id="item-type-stock-filter"
                    :value="maintainStock"
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="
                        emit(
                            'update:maintainStock',
                            ($event.target as HTMLSelectElement).value
                        )
                    "
                >
                    <option value="">All Stock Modes</option>
                    <option value="yes">Stock Maintained</option>
                    <option value="no">Non-Stock</option>
                </select>
            </div>

            <div class="flex items-center justify-end gap-2 lg:col-span-2">
                <select
                    aria-label="Rows per page"
                    :value="perPage"
                    class="rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-sm text-slate-700 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    @change="
                        emit(
                            'update:perPage',
                            Number(($event.target as HTMLSelectElement).value)
                        )
                    "
                >
                    <option :value="10">10 / page</option>
                    <option :value="15">15 / page</option>
                    <option :value="25">25 / page</option>
                    <option :value="50">50 / page</option>
                    <option :value="100">100 / page</option>
                </select>

                <button
                    v-if="hasActiveFilters"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    title="Reset filters"
                    @click="emit('reset')"
                >
                    <RotateCcw class="h-3.5 w-3.5" />
                    Reset
                </button>
            </div>
        </div>
    </div>
</template>
