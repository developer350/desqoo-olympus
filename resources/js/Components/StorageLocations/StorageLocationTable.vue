<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Edit3,
    Eye,
    MapPin,
    Power,
    Trash2,
} from 'lucide-vue-next';
import StorageLocationStatusBadge from '@/Components/StorageLocations/StorageLocationStatusBadge.vue';
import StorageLocationTypeBadge from '@/Components/StorageLocations/StorageLocationTypeBadge.vue';
import { routes } from '@/lib/routes';
import type {
    PaginatedStorageLocations,
    StorageLocationBulkAction,
    StorageLocationRecord,
} from '@/types/storage-locations';

const props = defineProps<{
    storageLocations: PaginatedStorageLocations;
    selectedIds: number[];
    sort: string;
    direction: 'asc' | 'desc';
    isLoading: boolean;
    processingId: number | null;
    isBulkProcessing: boolean;
    activeBulkAction: StorageLocationBulkAction | null;
    canBulkToggleStatus: boolean;
    canBulkDelete: boolean;
    hasActiveFilters: boolean;
    canCreate: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:selectedIds', ids: number[]): void;
    (e: 'sort', column: string): void;
    (e: 'create'): void;
    (e: 'edit', location: StorageLocationRecord): void;
    (e: 'view', location: StorageLocationRecord): void;
    (e: 'toggleStatus', location: StorageLocationRecord): void;
    (e: 'delete', location: StorageLocationRecord): void;
    (e: 'bulkAction', action: StorageLocationBulkAction): void;
    (e: 'resetFilters'): void;
}>();

const rows = computed(() => props.storageLocations.data);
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
            <div class="flex items-center gap-3 text-xs font-semibold text-blue-900">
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
                    class="rounded-lg border border-emerald-200 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-50 disabled:opacity-50"
                    @click="emit('bulkAction', 'activate')"
                >
                    {{
                        isBulkProcessing && activeBulkAction === 'activate'
                            ? 'Activating...'
                            : 'Activate'
                    }}
                </button>
                <button
                    v-if="canBulkToggleStatus"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="rounded-lg border border-amber-200 bg-white px-3 py-1.5 text-xs font-semibold text-amber-700 transition hover:bg-amber-50 disabled:opacity-50"
                    @click="emit('bulkAction', 'deactivate')"
                >
                    {{
                        isBulkProcessing && activeBulkAction === 'deactivate'
                            ? 'Deactivating...'
                            : 'Deactivate'
                    }}
                </button>
                <button
                    v-if="canBulkDelete"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-50 disabled:opacity-50"
                    @click="emit('bulkAction', 'delete')"
                >
                    {{
                        isBulkProcessing && activeBulkAction === 'delete'
                            ? 'Deleting...'
                            : 'Delete'
                    }}
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50/90 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th v-if="showBulkCheckboxes" class="w-10 px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="allSelected"
                                :indeterminate="someSelected"
                                aria-label="Select all storage locations on page"
                                class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                                @change="toggleAll"
                            />
                        </th>
                        <th class="px-4 py-3" :aria-sort="sortAria('location_code')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 font-semibold hover:text-slate-800"
                                @click="emit('sort', 'location_code')"
                            >
                                Code
                                <ArrowUp
                                    v-if="sort === 'location_code' && direction === 'asc'"
                                    class="h-3.5 w-3.5 text-blue-600"
                                    aria-hidden="true"
                                />
                                <ArrowDown
                                    v-else-if="sort === 'location_code' && direction === 'desc'"
                                    class="h-3.5 w-3.5 text-blue-600"
                                    aria-hidden="true"
                                />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3" :aria-sort="sortAria('location_name')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 font-semibold hover:text-slate-800"
                                @click="emit('sort', 'location_name')"
                            >
                                Location Name
                                <ArrowUp
                                    v-if="sort === 'location_name' && direction === 'asc'"
                                    class="h-3.5 w-3.5 text-blue-600"
                                    aria-hidden="true"
                                />
                                <ArrowDown
                                    v-else-if="sort === 'location_name' && direction === 'desc'"
                                    class="h-3.5 w-3.5 text-blue-600"
                                    aria-hidden="true"
                                />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3">Warehouse</th>
                        <th class="px-4 py-3" :aria-sort="sortAria('location_type')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 font-semibold hover:text-slate-800"
                                @click="emit('sort', 'location_type')"
                            >
                                Type
                                <ArrowUp
                                    v-if="sort === 'location_type' && direction === 'asc'"
                                    class="h-3.5 w-3.5 text-blue-600"
                                    aria-hidden="true"
                                />
                                <ArrowDown
                                    v-else-if="sort === 'location_type' && direction === 'desc'"
                                    class="h-3.5 w-3.5 text-blue-600"
                                    aria-hidden="true"
                                />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3">Parent</th>
                        <th class="px-4 py-3" :aria-sort="sortAria('zone_code')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 font-semibold hover:text-slate-800"
                                @click="emit('sort', 'zone_code')"
                            >
                                Zone
                                <ArrowUp
                                    v-if="sort === 'zone_code' && direction === 'asc'"
                                    class="h-3.5 w-3.5 text-blue-600"
                                    aria-hidden="true"
                                />
                                <ArrowDown
                                    v-else-if="sort === 'zone_code' && direction === 'desc'"
                                    class="h-3.5 w-3.5 text-blue-600"
                                    aria-hidden="true"
                                />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3 text-right">Racks</th>
                        <th class="px-4 py-3 text-right">Items</th>
                        <th class="px-4 py-3" :aria-sort="sortAria('status')">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 font-semibold hover:text-slate-800"
                                @click="emit('sort', 'status')"
                            >
                                Status
                                <ArrowUp
                                    v-if="sort === 'status' && direction === 'asc'"
                                    class="h-3.5 w-3.5 text-blue-600"
                                    aria-hidden="true"
                                />
                                <ArrowDown
                                    v-else-if="sort === 'status' && direction === 'desc'"
                                    class="h-3.5 w-3.5 text-blue-600"
                                    aria-hidden="true"
                                />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>

                <tbody
                    class="divide-y divide-slate-100 transition-opacity"
                    :class="isLoading ? 'opacity-60' : 'opacity-100'"
                    :aria-busy="isLoading"
                >
                    <tr v-if="rows.length === 0">
                        <td
                            :colspan="showBulkCheckboxes ? 11 : 10"
                            class="px-6 py-12 text-center"
                        >
                            <div class="mx-auto flex max-w-sm flex-col items-center">
                                <div class="flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                                    <MapPin class="h-6 w-6" aria-hidden="true" />
                                </div>
                                <h3 class="mt-3 text-sm font-semibold text-slate-900">
                                    {{
                                        hasActiveFilters
                                            ? 'No storage locations match your filters'
                                            : 'No storage locations yet'
                                    }}
                                </h3>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{
                                        hasActiveFilters
                                            ? 'Try adjusting or resetting your search and filter criteria.'
                                            : 'Create your first storage location to organize warehouse zones, aisles, and racks.'
                                    }}
                                </p>
                                <div class="mt-4">
                                    <button
                                        v-if="hasActiveFilters"
                                        type="button"
                                        class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                        @click="emit('resetFilters')"
                                    >
                                        Reset Filters
                                    </button>
                                    <button
                                        v-else-if="canCreate"
                                        type="button"
                                        class="inline-flex items-center rounded-lg bg-blue-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                                        @click="emit('create')"
                                    >
                                        New Storage Location
                                    </button>
                                </div>
                            </div>
                        </td>
                    </tr>

                    <tr
                        v-for="loc in rows"
                        :key="loc.id"
                        class="transition hover:bg-slate-50/70"
                    >
                        <td v-if="showBulkCheckboxes" class="px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="selectedIds.includes(loc.id)"
                                :aria-label="`Select ${loc.location_name}`"
                                class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                                @change="toggleRow(loc.id)"
                            />
                        </td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <Link
                                :href="routes.storageLocationShow(loc.id)"
                                class="font-mono text-xs font-semibold text-blue-700 hover:underline"
                            >
                                {{ loc.location_code }}
                            </Link>
                        </td>
                        <td class="px-4 py-3">
                            <Link
                                :href="routes.storageLocationShow(loc.id)"
                                class="font-medium text-slate-900 hover:text-blue-700"
                            >
                                {{ loc.location_name }}
                            </Link>
                            <div v-if="loc.area_name" class="text-xs text-slate-500">
                                {{ loc.area_name }}
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div v-if="loc.warehouse" class="text-xs">
                                <div class="font-medium text-slate-800">
                                    {{ loc.warehouse.warehouse_name }}
                                </div>
                                <div class="font-mono text-[11px] text-slate-500">
                                    {{ loc.warehouse.warehouse_code }}
                                </div>
                            </div>
                            <span v-else class="text-xs text-slate-400">—</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <StorageLocationTypeBadge
                                :type="loc.location_type"
                                :label="loc.location_type_label"
                            />
                        </td>
                        <td class="px-4 py-3 text-xs">
                            <Link
                                v-if="loc.parent"
                                :href="routes.storageLocationShow(loc.parent.id)"
                                class="text-slate-700 hover:text-blue-700 hover:underline"
                            >
                                {{ loc.parent.location_name }}
                            </Link>
                            <span v-else class="text-slate-400">Root</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                            <div v-if="loc.zone_code" class="font-medium">
                                {{ loc.zone_code }}
                            </div>
                            <div v-if="loc.aisle || loc.row" class="text-[11px] text-slate-500">
                                {{ [loc.aisle, loc.row].filter(Boolean).join(' / ') }}
                            </div>
                            <span v-if="!loc.zone_code && !loc.aisle && !loc.row" class="text-slate-400">—</span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums text-slate-700">
                            {{ loc.racks_count }}
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular-nums text-slate-700">
                            {{ loc.items_count }}
                        </td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <StorageLocationStatusBadge :status="loc.status" />
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <div class="inline-flex items-center justify-end gap-1">
                                <button
                                    type="button"
                                    title="Quick View"
                                    :aria-label="`Quick view ${loc.location_name}`"
                                    class="rounded-md p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-blue-700"
                                    @click="emit('view', loc)"
                                >
                                    <Eye class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="loc.can.update"
                                    type="button"
                                    title="Edit"
                                    :aria-label="`Edit ${loc.location_name}`"
                                    class="rounded-md p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-blue-700"
                                    @click="emit('edit', loc)"
                                >
                                    <Edit3 class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="loc.can.toggle_status"
                                    type="button"
                                    :disabled="processingId === loc.id"
                                    :title="loc.status === 'active' ? 'Deactivate' : 'Activate'"
                                    :aria-label="`${loc.status === 'active' ? 'Deactivate' : 'Activate'} ${loc.location_name}`"
                                    class="rounded-md p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-amber-700 disabled:opacity-40"
                                    @click="emit('toggleStatus', loc)"
                                >
                                    <Power class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="loc.can.delete"
                                    type="button"
                                    :disabled="processingId === loc.id"
                                    title="Delete"
                                    :aria-label="`Delete ${loc.location_name}`"
                                    class="rounded-md p-1.5 text-slate-500 transition hover:bg-rose-50 hover:text-rose-700 disabled:opacity-40"
                                    @click="emit('delete', loc)"
                                >
                                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="storageLocations.meta.total > 0"
            class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/50 px-4 py-3 text-xs text-slate-600"
        >
            <div>
                Showing
                <span class="font-semibold text-slate-900">{{ storageLocations.meta.from ?? 0 }}</span>
                to
                <span class="font-semibold text-slate-900">{{ storageLocations.meta.to ?? 0 }}</span>
                of
                <span class="font-semibold text-slate-900">{{ storageLocations.meta.total }}</span>
                storage locations
            </div>
            <div class="flex flex-wrap items-center gap-1">
                <template v-for="(link, idx) in storageLocations.meta.links" :key="idx">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        class="rounded-md border px-2.5 py-1 text-xs font-medium transition"
                        :class="
                            link.active
                                ? 'border-blue-700 bg-blue-700 text-white'
                                : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                        "
                        v-html="link.label"
                    />
                    <span
                        v-else
                        class="rounded-md border border-slate-200 bg-slate-100 px-2.5 py-1 text-xs text-slate-400"
                        v-html="link.label"
                    />
                </template>
            </div>
        </div>
    </div>
</template>
