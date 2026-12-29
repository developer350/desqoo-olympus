<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Edit3,
    Eye,
    Layers,
    Power,
    Trash2,
} from 'lucide-vue-next';
import RackStatusBadge from '@/Components/Racks/RackStatusBadge.vue';
import RackTypeBadge from '@/Components/Racks/RackTypeBadge.vue';
import { routes } from '@/lib/routes';
import type {
    PaginatedRacks,
    RackBulkAction,
    RackRecord,
} from '@/types/racks';

const props = defineProps<{
    racks: PaginatedRacks;
    selectedIds: number[];
    sort: string;
    direction: 'asc' | 'desc';
    isLoading: boolean;
    processingId: number | null;
    isBulkProcessing: boolean;
    activeBulkAction: RackBulkAction | null;
    canBulkToggleStatus: boolean;
    canBulkDelete: boolean;
    hasActiveFilters: boolean;
    canCreate: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:selectedIds', ids: number[]): void;
    (e: 'sort', column: string): void;
    (e: 'create'): void;
    (e: 'edit', rack: RackRecord): void;
    (e: 'view', rack: RackRecord): void;
    (e: 'toggleStatus', rack: RackRecord): void;
    (e: 'delete', rack: RackRecord): void;
    (e: 'bulkAction', action: RackBulkAction): void;
    (e: 'resetFilters'): void;
}>();

const rows = computed(() => props.racks.data);
const showBulkCheckboxes = computed(
    () => props.canBulkToggleStatus || props.canBulkDelete
);

const allSelected = computed(
    () =>
        rows.value.length > 0 &&
        rows.value.every((r) => props.selectedIds.includes(r.id))
);

const someSelected = computed(
    () =>
        rows.value.some((r) => props.selectedIds.includes(r.id)) &&
        !allSelected.value
);

function toggleAll(): void {
    if (allSelected.value) {
        emit('update:selectedIds', []);
    } else {
        emit(
            'update:selectedIds',
            rows.value.map((r) => r.id)
        );
    }
}

function toggleRow(id: number): void {
    if (props.selectedIds.includes(id)) {
        emit(
            'update:selectedIds',
            props.selectedIds.filter((item) => item !== id)
        );
    } else {
        emit('update:selectedIds', [...props.selectedIds, id]);
    }
}

function sortAria(column: string): 'ascending' | 'descending' | 'none' {
    if (props.sort !== column) return 'none';
    return props.direction === 'asc' ? 'ascending' : 'descending';
}
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div
            v-if="selectedIds.length > 0"
            class="flex flex-wrap items-center justify-between gap-3 border-b border-blue-100 bg-blue-50/80 px-4 py-2.5"
        >
            <div class="flex items-center gap-2 text-xs font-medium text-blue-900">
                <span>{{ selectedIds.length }} selected</span>
                <button
                    type="button"
                    class="text-blue-700 underline hover:text-blue-900"
                    @click="emit('update:selectedIds', [])"
                >
                    Clear
                </button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="canBulkToggleStatus"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="rounded-lg border border-emerald-200 bg-white px-2.5 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50 disabled:opacity-50"
                    @click="emit('bulkAction', 'activate')"
                >
                    {{ isBulkProcessing && activeBulkAction === 'activate' ? 'Activating...' : 'Activate' }}
                </button>
                <button
                    v-if="canBulkToggleStatus"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="rounded-lg border border-amber-200 bg-white px-2.5 py-1 text-xs font-medium text-amber-700 hover:bg-amber-50 disabled:opacity-50"
                    @click="emit('bulkAction', 'deactivate')"
                >
                    {{ isBulkProcessing && activeBulkAction === 'deactivate' ? 'Deactivating...' : 'Deactivate' }}
                </button>
                <button
                    v-if="canBulkDelete"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="rounded-lg border border-rose-200 bg-white px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50 disabled:opacity-50"
                    @click="emit('bulkAction', 'delete')"
                >
                    {{ isBulkProcessing && activeBulkAction === 'delete' ? 'Deleting...' : 'Delete' }}
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50/80 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                    <tr>
                        <th v-if="showBulkCheckboxes" class="w-10 px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="allSelected"
                                :indeterminate="someSelected"
                                aria-label="Select all racks"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600"
                                @change="toggleAll"
                            />
                        </th>
                        <th :aria-sort="sortAria('rack_code')" class="px-4 py-3 whitespace-nowrap">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'rack_code')"
                            >
                                Rack Code
                                <ArrowUp v-if="sort === 'rack_code' && direction === 'asc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowDown v-else-if="sort === 'rack_code' && direction === 'desc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </th>
                        <th :aria-sort="sortAria('rack_name')" class="px-4 py-3 whitespace-nowrap">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'rack_name')"
                            >
                                Rack Name
                                <ArrowUp v-if="sort === 'rack_name' && direction === 'asc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowDown v-else-if="sort === 'rack_name' && direction === 'desc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </th>
                        <th class="px-4 py-3 whitespace-nowrap">Warehouse</th>
                        <th class="px-4 py-3 whitespace-nowrap">Storage Location</th>
                        <th :aria-sort="sortAria('rack_type')" class="px-4 py-3 whitespace-nowrap">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'rack_type')"
                            >
                                Rack Type
                                <ArrowUp v-if="sort === 'rack_type' && direction === 'asc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowDown v-else-if="sort === 'rack_type' && direction === 'desc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </th>
                        <th :aria-sort="sortAria('zone_code')" class="px-4 py-3 whitespace-nowrap">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'zone_code')"
                            >
                                Zone
                                <ArrowUp v-if="sort === 'zone_code' && direction === 'asc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowDown v-else-if="sort === 'zone_code' && direction === 'desc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </th>
                        <th class="px-4 py-3 whitespace-nowrap">Aisle</th>
                        <th class="px-4 py-3 whitespace-nowrap">Rack Number</th>
                        <th :aria-sort="sortAria('shelf_count')" class="px-4 py-3 text-right whitespace-nowrap">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'shelf_count')"
                            >
                                Shelf Count
                                <ArrowUp v-if="sort === 'shelf_count' && direction === 'asc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowDown v-else-if="sort === 'shelf_count' && direction === 'desc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </th>
                        <th :aria-sort="sortAria('bin_count')" class="px-4 py-3 text-right whitespace-nowrap">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'bin_count')"
                            >
                                Bin Count
                                <ArrowUp v-if="sort === 'bin_count' && direction === 'asc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowDown v-else-if="sort === 'bin_count' && direction === 'desc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </th>
                        <th class="px-4 py-3 whitespace-nowrap">Capacity</th>
                        <th :aria-sort="sortAria('status')" class="px-4 py-3 whitespace-nowrap">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'status')"
                            >
                                Status
                                <ArrowUp v-if="sort === 'status' && direction === 'asc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowDown v-else-if="sort === 'status' && direction === 'desc'" class="h-3.5 w-3.5 text-blue-600" />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </th>
                        <th class="px-4 py-3 text-right whitespace-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    <tr v-if="isLoading">
                        <td :colspan="showBulkCheckboxes ? 14 : 13" class="px-4 py-12 text-center text-sm text-slate-500">
                            Loading racks...
                        </td>
                    </tr>
                    <tr v-else-if="rows.length === 0">
                        <td :colspan="showBulkCheckboxes ? 14 : 13" class="px-6 py-14 text-center">
                            <Layers class="mx-auto h-10 w-10 text-slate-300" aria-hidden="true" />
                            <p class="mt-3 text-sm font-medium text-slate-900">
                                {{ hasActiveFilters ? 'No racks match your filters' : 'No racks configured yet' }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{
                                    hasActiveFilters
                                        ? 'Try adjusting or resetting your search and filter criteria.'
                                        : 'Create your first rack under a warehouse and storage location.'
                                }}
                            </p>
                            <div class="mt-4 flex justify-center gap-2">
                                <button
                                    v-if="hasActiveFilters"
                                    type="button"
                                    class="rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                    @click="emit('resetFilters')"
                                >
                                    Reset filters
                                </button>
                                <button
                                    v-if="canCreate && !hasActiveFilters"
                                    type="button"
                                    class="rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-medium text-white hover:bg-blue-700"
                                    @click="emit('create')"
                                >
                                    Add Rack
                                </button>
                            </div>
                        </td>
                    </tr>
                    <tr
                        v-for="rack in rows"
                        v-else
                        :key="rack.id"
                        class="transition hover:bg-slate-50/70"
                    >
                        <td v-if="showBulkCheckboxes" class="px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="selectedIds.includes(rack.id)"
                                :aria-label="`Select ${rack.rack_name}`"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-600"
                                @change="toggleRow(rack.id)"
                            />
                        </td>
                        <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-800 whitespace-nowrap">
                            <Link
                                :href="routes.rackShow(rack.id)"
                                class="hover:text-blue-600 hover:underline"
                            >
                                {{ rack.rack_code }}
                            </Link>
                        </td>
                        <td class="px-4 py-3 font-medium text-slate-900">
                            <button
                                type="button"
                                class="text-left hover:text-blue-600"
                                @click="emit('view', rack)"
                            >
                                {{ rack.rack_name }}
                            </button>
                        </td>
                        <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                            {{ rack.warehouse ? `${rack.warehouse.warehouse_code} — ${rack.warehouse.warehouse_name}` : '—' }}
                        </td>
                        <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                            {{ rack.storage_location ? `${rack.storage_location.location_code} — ${rack.storage_location.location_name}` : '—' }}
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <RackTypeBadge :type="rack.rack_type" :label="rack.rack_type_label" />
                        </td>
                        <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                            {{ rack.zone_code || '—' }}
                        </td>
                        <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                            {{ rack.aisle || '—' }}
                        </td>
                        <td class="px-4 py-3 font-mono text-xs text-slate-700 whitespace-nowrap">
                            {{ rack.rack_number || '—' }}
                        </td>
                        <td class="px-4 py-3 text-right font-medium text-slate-900 tabular-nums">
                            {{ rack.shelf_count }}
                        </td>
                        <td class="px-4 py-3 text-right font-medium text-slate-900 tabular-nums">
                            {{ rack.bin_count }}
                        </td>
                        <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                            <span v-if="rack.capacity_tracking && rack.maximum_capacity">
                                {{ rack.maximum_capacity }} {{ rack.capacity_unit?.unit_symbol ?? '' }}
                            </span>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <RackStatusBadge :status="rack.status" />
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1">
                                <Link
                                    :href="routes.rackShow(rack.id)"
                                    title="View details"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-blue-600"
                                >
                                    <Eye class="h-4 w-4" />
                                </Link>
                                <button
                                    v-if="rack.can.update"
                                    type="button"
                                    title="Edit rack"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-blue-600"
                                    @click="emit('edit', rack)"
                                >
                                    <Edit3 class="h-4 w-4" />
                                </button>
                                <button
                                    v-if="rack.can.toggle_status"
                                    type="button"
                                    :disabled="processingId === rack.id"
                                    :title="rack.status === 'active' ? 'Deactivate' : 'Activate'"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-amber-600 disabled:opacity-50"
                                    @click="emit('toggleStatus', rack)"
                                >
                                    <Power class="h-4 w-4" />
                                </button>
                                <button
                                    v-if="rack.can.delete"
                                    type="button"
                                    :disabled="processingId === rack.id"
                                    title="Delete rack"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600 disabled:opacity-50"
                                    @click="emit('delete', rack)"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="racks.meta.total > 0"
            class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/50 px-4 py-3 text-xs text-slate-600"
        >
            <div>
                Showing
                <span class="font-semibold text-slate-900">{{ racks.meta.from ?? 0 }}</span>
                to
                <span class="font-semibold text-slate-900">{{ racks.meta.to ?? 0 }}</span>
                of
                <span class="font-semibold text-slate-900">{{ racks.meta.total }}</span>
                racks
            </div>
            <div class="flex flex-wrap items-center gap-1">
                <template v-for="(link, idx) in racks.meta.links" :key="idx">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        class="rounded-lg px-2.5 py-1 text-xs font-medium transition"
                        :class="
                            link.active
                                ? 'bg-blue-600 text-white'
                                : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                        "
                    >
                        <span v-html="link.label" />
                    </Link>
                    <span
                        v-else
                        class="rounded-lg px-2.5 py-1 text-xs text-slate-400"
                        v-html="link.label"
                    />
                </template>
            </div>
        </div>
    </div>
</template>
