<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Edit3,
    Eye,
    Power,
    Star,
    Trash2,
} from 'lucide-vue-next';
import WarehouseStatusBadge from '@/Components/Warehouses/WarehouseStatusBadge.vue';
import WarehouseTypeBadge from '@/Components/Warehouses/WarehouseTypeBadge.vue';
import { routes } from '@/lib/routes';
import type {
    PaginatedWarehouses,
    WarehouseBulkAction,
    WarehouseRecord,
} from '@/types/warehouses';

interface Props {
    warehouses: PaginatedWarehouses;
    selectedIds: number[];
    allSelected: boolean;
    someSelected: boolean;
    sort: string;
    direction: string;
    isLoading: boolean;
    processingId: number | null;
    isBulkProcessing: boolean;
    activeBulkAction: WarehouseBulkAction | null;
    canBulkToggleStatus: boolean;
    canBulkDelete: boolean;
    canCreate: boolean;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    toggleAll: [];
    toggleSelect: [id: number];
    sort: [column: string];
    view: [warehouse: WarehouseRecord];
    edit: [warehouse: WarehouseRecord];
    toggleStatus: [warehouse: WarehouseRecord];
    delete: [warehouse: WarehouseRecord];
    bulkAction: [action: WarehouseBulkAction];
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

function formatLinkLabel(label: string): string {
    return label
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/<[^>]*>/g, '')
        .trim();
}
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <!-- Bulk actions bar -->
        <div
            v-if="selectedIds.length > 0 && (canBulkToggleStatus || canBulkDelete)"
            class="flex flex-wrap items-center justify-between gap-3 border-b border-blue-200 bg-blue-50 px-4 py-2.5"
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
                <thead class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-600 uppercase">
                    <tr>
                        <th v-if="canBulkToggleStatus || canBulkDelete" class="w-10 px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="allSelected"
                                :indeterminate="someSelected && !allSelected"
                                aria-label="Select all warehouses on page"
                                class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                                @change="emit('toggleAll')"
                            />
                        </th>
                        <th :aria-sort="ariaSort('warehouse_code')" class="px-4 py-3">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'warehouse_code')"
                            >
                                Code
                                <component :is="sortIcon('warehouse_code')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th :aria-sort="ariaSort('warehouse_name')" class="px-4 py-3">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'warehouse_name')"
                            >
                                Warehouse Name
                                <component :is="sortIcon('warehouse_name')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th :aria-sort="ariaSort('warehouse_type')" class="px-4 py-3">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'warehouse_type')"
                            >
                                Type
                                <component :is="sortIcon('warehouse_type')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th :aria-sort="ariaSort('city')" class="px-4 py-3">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'city')"
                            >
                                City / State
                                <component :is="sortIcon('city')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3">Locations / Racks</th>
                        <th :aria-sort="ariaSort('status')" class="px-4 py-3">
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
                <tbody
                    class="divide-y divide-slate-100 bg-white transition-opacity"
                    :class="{ 'opacity-60': isLoading }"
                >
                    <tr v-if="warehouses.data.length === 0">
                        <td
                            :colspan="canBulkToggleStatus || canBulkDelete ? 8 : 7"
                            class="px-6 py-12 text-center"
                        >
                            <p class="text-sm font-semibold text-slate-900">No warehouses found</p>
                            <p class="mt-1 text-xs text-slate-500">
                                Try adjusting your search or filter criteria, or create a new warehouse.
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
                                    New Warehouse
                                </button>
                            </div>
                        </td>
                    </tr>

                    <tr
                        v-for="wh in warehouses.data"
                        :key="wh.id"
                        class="hover:bg-slate-50/70"
                    >
                        <td v-if="canBulkToggleStatus || canBulkDelete" class="px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="isSelected(wh.id)"
                                :aria-label="`Select ${wh.warehouse_name}`"
                                class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                                @change="emit('toggleSelect', wh.id)"
                            />
                        </td>
                        <td class="px-4 py-3 font-mono text-xs font-semibold text-blue-700 whitespace-nowrap">
                            <Link :href="routes.warehouseShow(wh.id)" class="hover:underline">
                                {{ wh.warehouse_code }}
                            </Link>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <Link
                                    :href="routes.warehouseShow(wh.id)"
                                    class="font-semibold text-slate-900 hover:text-blue-700 hover:underline"
                                >
                                    {{ wh.warehouse_name }}
                                </Link>
                                <span
                                    v-if="wh.is_default"
                                    class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700"
                                    title="Default Warehouse"
                                >
                                    <Star class="h-3 w-3 fill-blue-600 text-blue-600" aria-hidden="true" />
                                    Default
                                </span>
                            </div>
                            <p v-if="wh.contact_person" class="mt-0.5 text-xs text-slate-500">
                                Contact: {{ wh.contact_person }}
                            </p>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <WarehouseTypeBadge
                                :type="wh.warehouse_type"
                                :label="wh.warehouse_type_label"
                            />
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600">
                            <span v-if="wh.city || wh.state">
                                {{ [wh.city, wh.state].filter(Boolean).join(', ') }}
                            </span>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600 whitespace-nowrap">
                            <span>{{ wh.storage_locations_count }} loc</span>
                            <span class="mx-1 text-slate-300">·</span>
                            <span>{{ wh.racks_count }} racks</span>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <WarehouseStatusBadge :status="wh.status" />
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1">
                                <button
                                    type="button"
                                    title="Quick View"
                                    aria-label="Quick view warehouse"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                    @click="emit('view', wh)"
                                >
                                    <Eye class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="wh.can.update"
                                    type="button"
                                    title="Edit"
                                    aria-label="Edit warehouse"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-blue-50 hover:text-blue-700"
                                    @click="emit('edit', wh)"
                                >
                                    <Edit3 class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="wh.can.toggle_status"
                                    type="button"
                                    :disabled="processingId === wh.id"
                                    :title="wh.status === 'active' ? 'Deactivate' : 'Activate'"
                                    :aria-label="wh.status === 'active' ? 'Deactivate warehouse' : 'Activate warehouse'"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-amber-50 hover:text-amber-700 disabled:opacity-40"
                                    @click="emit('toggleStatus', wh)"
                                >
                                    <Power class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="wh.can.delete"
                                    type="button"
                                    :disabled="processingId === wh.id"
                                    title="Delete"
                                    aria-label="Delete warehouse"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-700 disabled:opacity-40"
                                    @click="emit('delete', wh)"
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
            v-if="warehouses.meta.last_page > 1"
            class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:flex-row"
        >
            <p class="text-xs text-slate-600">
                Showing
                <span class="font-semibold text-slate-900">{{ warehouses.meta.from ?? 0 }}</span>
                to
                <span class="font-semibold text-slate-900">{{ warehouses.meta.to ?? 0 }}</span>
                of
                <span class="font-semibold text-slate-900">{{ warehouses.meta.total }}</span>
                warehouses
            </p>
            <nav class="flex flex-wrap items-center gap-1" aria-label="Pagination">
                <button
                    v-for="link in warehouses.meta.links"
                    :key="link.label"
                    type="button"
                    :disabled="!link.url || link.active"
                    class="rounded-lg px-2.5 py-1 text-xs font-semibold transition-colors"
                    :class="
                        link.active
                            ? 'bg-blue-700 text-white'
                            : link.url
                                ? 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                : 'text-slate-400 cursor-not-allowed'
                    "
                    @click="link.url && emit('paginate', link.url)"
                >
                    {{ formatLinkLabel(link.label) }}
                </button>
            </nav>
        </div>
    </div>
</template>
