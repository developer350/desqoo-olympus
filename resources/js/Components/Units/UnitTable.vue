<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Edit3,
    Eye,
    Power,
    Trash2,
} from 'lucide-vue-next';
import UnitStatusBadge from '@/Components/Units/UnitStatusBadge.vue';
import { routes } from '@/lib/routes';
import type { PaginatedUnits, UnitBulkAction, UnitRecord } from '@/types/units';

interface Props {
    units: PaginatedUnits;
    selectedIds: number[];
    allSelected: boolean;
    someSelected: boolean;
    sort: string;
    direction: string;
    isLoading: boolean;
    processingId: number | null;
    isBulkProcessing: boolean;
    activeBulkAction: UnitBulkAction | null;
    canBulkToggleStatus: boolean;
    canBulkDelete: boolean;
    canCreate: boolean;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    toggleAll: [];
    toggleSelect: [id: number];
    sort: [column: string];
    view: [unit: UnitRecord];
    edit: [unit: UnitRecord];
    toggleStatus: [unit: UnitRecord];
    delete: [unit: UnitRecord];
    bulkAction: [action: UnitBulkAction];
    clearSelection: [];
    paginate: [url: string];
    resetFilters: [];
    create: [];
}>();

function isSelected(id: number): boolean {
    return props.selectedIds.includes(id);
}

function sortIcon(column: string) {
    if (props.sort !== column) {
        return ArrowUpDown;
    }
    return props.direction === 'asc' ? ArrowUp : ArrowDown;
}

function ariaSort(column: string): 'ascending' | 'descending' | 'none' {
    if (props.sort !== column) {
        return 'none';
    }
    return props.direction === 'asc' ? 'ascending' : 'descending';
}

function formatPaginationLabel(label: string): string {
    return label
        .replace(/&laquo;\s*/g, '')
        .replace(/\s*&raquo;/g, '')
        .replace(/«\s*/g, '')
        .replace(/\s*»/g, '')
        .trim();
}
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <!-- Bulk Action Bar -->
        <div
            v-if="selectedIds.length > 0 && (canBulkToggleStatus || canBulkDelete)"
            class="flex flex-wrap items-center justify-between gap-3 border-b border-blue-200 bg-blue-50/80 px-4 py-2.5"
        >
            <div class="flex items-center gap-2 text-xs font-semibold text-blue-900">
                <span>{{ selectedIds.length }} selected</span>
                <button
                    type="button"
                    class="text-blue-700 underline hover:text-blue-900"
                    @click="emit('clearSelection')"
                >
                    Clear
                </button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="canBulkToggleStatus"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="rounded-lg border border-emerald-300 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-50"
                    @click="emit('bulkAction', 'activate')"
                >
                    {{ isBulkProcessing && activeBulkAction === 'activate' ? 'Activating...' : 'Activate' }}
                </button>
                <button
                    v-if="canBulkToggleStatus"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-700 hover:bg-amber-50 disabled:opacity-50"
                    @click="emit('bulkAction', 'deactivate')"
                >
                    {{ isBulkProcessing && activeBulkAction === 'deactivate' ? 'Deactivating...' : 'Deactivate' }}
                </button>
                <button
                    v-if="canBulkDelete"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-50"
                    @click="emit('bulkAction', 'delete')"
                >
                    {{ isBulkProcessing && activeBulkAction === 'delete' ? 'Deleting...' : 'Delete' }}
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50/80 text-xs font-semibold text-slate-600 uppercase tracking-wider">
                    <tr>
                        <th v-if="canBulkToggleStatus || canBulkDelete" class="w-10 px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="allSelected"
                                :indeterminate="someSelected && !allSelected"
                                aria-label="Select all units on page"
                                class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                                @change="emit('toggleAll')"
                            />
                        </th>
                        <th class="px-4 py-3" :aria-sort="ariaSort('unit_code')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'unit_code')"
                            >
                                Unit Code
                                <component :is="sortIcon('unit_code')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3" :aria-sort="ariaSort('unit_name')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'unit_name')"
                            >
                                Unit Name
                                <component :is="sortIcon('unit_name')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3" :aria-sort="ariaSort('unit_symbol')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'unit_symbol')"
                            >
                                Symbol
                                <component :is="sortIcon('unit_symbol')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3">Base Unit</th>
                        <th class="px-4 py-3" :aria-sort="ariaSort('conversion_factor')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'conversion_factor')"
                            >
                                Factor
                                <component :is="sortIcon('conversion_factor')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3" :aria-sort="ariaSort('decimal_precision')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'decimal_precision')"
                            >
                                Precision
                                <component :is="sortIcon('decimal_precision')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3" :aria-sort="ariaSort('status')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'status')"
                            >
                                Status
                                <component :is="sortIcon('status')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white" :class="{ 'opacity-60': isLoading }">
                    <tr v-if="units.data.length === 0">
                        <td :colspan="canBulkToggleStatus || canBulkDelete ? 9 : 8" class="px-6 py-12 text-center">
                            <p class="text-sm font-semibold text-slate-700">No units found</p>
                            <p class="mt-1 text-xs text-slate-500">
                                Try adjusting your search or filter criteria.
                            </p>
                            <div class="mt-4 flex items-center justify-center gap-2">
                                <button
                                    type="button"
                                    class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                    @click="emit('resetFilters')"
                                >
                                    Reset Filters
                                </button>
                                <button
                                    v-if="canCreate"
                                    type="button"
                                    class="rounded-lg bg-blue-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-800"
                                    @click="emit('create')"
                                >
                                    New Unit
                                </button>
                            </div>
                        </td>
                    </tr>

                    <tr
                        v-for="unit in units.data"
                        :key="unit.id"
                        class="hover:bg-slate-50/70 transition-colors"
                    >
                        <td v-if="canBulkToggleStatus || canBulkDelete" class="px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="isSelected(unit.id)"
                                :aria-label="`Select ${unit.unit_name}`"
                                class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                                @change="emit('toggleSelect', unit.id)"
                            />
                        </td>
                        <td class="px-4 py-3 font-mono text-xs font-semibold text-blue-700 whitespace-nowrap">
                            <Link :href="routes.unitShow(unit.id)" class="hover:underline">
                                {{ unit.unit_code }}
                            </Link>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    class="font-semibold text-slate-900 hover:text-blue-700 text-left"
                                    @click="emit('view', unit)"
                                >
                                    {{ unit.unit_name }}
                                </button>
                                <span
                                    v-if="unit.is_base_unit"
                                    class="inline-flex items-center rounded-md bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-700 border border-indigo-200"
                                >
                                    Base
                                </span>
                            </div>
                        </td>
                        <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-800 whitespace-nowrap">
                            {{ unit.unit_symbol }}
                        </td>
                        <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                            <span v-if="unit.is_base_unit" class="text-xs text-slate-500">Self (Base)</span>
                            <span v-else-if="unit.base_unit">
                                {{ unit.base_unit.unit_name }} ({{ unit.base_unit.unit_symbol }})
                            </span>
                            <span v-else class="text-slate-500">—</span>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <div class="font-mono text-xs text-slate-800">
                                {{ unit.conversion_factor }}
                            </div>
                            <div
                                v-if="!unit.is_base_unit && unit.base_unit"
                                class="text-[11px] text-slate-500"
                            >
                                1 {{ unit.unit_symbol }} = {{ unit.conversion_factor }} {{ unit.base_unit.unit_symbol }}
                                <span v-if="unit.is_variable_factor" class="text-amber-700 font-medium">(Variable)</span>
                            </div>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-700 whitespace-nowrap">
                            {{ unit.allow_decimal_quantity ? `${unit.decimal_precision} dp` : '0 (Integer)' }}
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <UnitStatusBadge :status="unit.status" />
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1">
                                <button
                                    type="button"
                                    title="View details"
                                    aria-label="View unit details"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                    @click="emit('view', unit)"
                                >
                                    <Eye class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="unit.can.update"
                                    type="button"
                                    title="Edit unit"
                                    aria-label="Edit unit"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-blue-50 hover:text-blue-700"
                                    @click="emit('edit', unit)"
                                >
                                    <Edit3 class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="unit.can.toggle_status"
                                    type="button"
                                    :disabled="processingId === unit.id"
                                    :title="unit.status === 'active' ? 'Deactivate' : 'Activate'"
                                    :aria-label="unit.status === 'active' ? 'Deactivate unit' : 'Activate unit'"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-amber-50 hover:text-amber-700 disabled:opacity-40"
                                    @click="emit('toggleStatus', unit)"
                                >
                                    <Power class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="unit.can.delete"
                                    type="button"
                                    :disabled="processingId === unit.id"
                                    title="Delete unit"
                                    aria-label="Delete unit"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-700 disabled:opacity-40"
                                    @click="emit('delete', unit)"
                                >
                                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div
            v-if="units.meta.last_page > 1"
            class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:flex-row"
        >
            <p class="text-xs text-slate-600">
                Showing <span class="font-semibold">{{ units.meta.from ?? 0 }}</span> to
                <span class="font-semibold">{{ units.meta.to ?? 0 }}</span> of
                <span class="font-semibold">{{ units.meta.total }}</span> units
            </p>
            <div class="flex flex-wrap items-center gap-1">
                <template v-for="(link, idx) in units.meta.links ?? []" :key="idx">
                    <button
                        v-if="link.url"
                        type="button"
                        class="rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors"
                        :class="
                            link.active
                                ? 'bg-blue-700 text-white'
                                : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                        "
                        @click="emit('paginate', link.url)"
                    >
                        {{ formatPaginationLabel(link.label) }}
                    </button>
                    <span
                        v-else
                        class="px-2 py-1 text-xs text-slate-500"
                    >
                        {{ formatPaginationLabel(link.label) }}
                    </span>
                </template>
            </div>
        </div>
    </div>
</template>
