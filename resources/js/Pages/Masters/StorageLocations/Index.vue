<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Download,
    MapPin,
    Package,
    PauseCircle,
    Plus,
    Upload,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import PageHeader from '@/Components/PageHeader.vue';
import StorageLocationDetailDrawer from '@/Components/StorageLocations/StorageLocationDetailDrawer.vue';
import StorageLocationFilters from '@/Components/StorageLocations/StorageLocationFilters.vue';
import StorageLocationFormModal from '@/Components/StorageLocations/StorageLocationFormModal.vue';
import StorageLocationImportModal from '@/Components/StorageLocations/StorageLocationImportModal.vue';
import StorageLocationTable from '@/Components/StorageLocations/StorageLocationTable.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    confirmAction,
    showErrorToast,
    showSuccessToast,
    showWarningToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    PaginatedStorageLocations,
    StorageLocationBulkAction,
    StorageLocationFiltersState,
    StorageLocationParentRef,
    StorageLocationRecord,
    StorageLocationSummary,
    StorageLocationTypeOption,
    StorageLocationUnitRef,
    StorageLocationWarehouseRef,
} from '@/types/storage-locations';

interface Props {
    storageLocations: PaginatedStorageLocations;
    filters: StorageLocationFiltersState;
    summary: StorageLocationSummary;
    locationTypes: StorageLocationTypeOption[];
    warehouses: StorageLocationWarehouseRef[];
    parentOptions: StorageLocationParentRef[];
    zoneOptions: string[];
    units: StorageLocationUnitRef[];
    nextCodePreview: string;
    can: {
        create: boolean;
        import: boolean;
        export: boolean;
    };
}

const props = defineProps<Props>();

const page = usePage();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Storage Location Master' },
];

const search = ref(props.filters.search);
const warehouseId = ref(props.filters.warehouse_id);
const locationType = ref(props.filters.location_type);
const status = ref(props.filters.status);
const zoneCode = ref(props.filters.zone_code);
const sort = ref(props.filters.sort);
const direction = ref<'asc' | 'desc'>(props.filters.direction);
const perPage = ref(props.filters.per_page);

const isLoading = ref(false);
const processingId = ref<number | null>(null);
const isBulkProcessing = ref(false);
const activeBulkAction = ref<StorageLocationBulkAction | null>(null);
const selectedIds = ref<number[]>([]);
const selectedLocation = ref<StorageLocationRecord | null>(null);
const isImportModalOpen = ref(false);
const isFormModalOpen = ref(false);
const formModalMode = ref<'create' | 'edit'>('create');
const editingLocation = ref<StorageLocationRecord | undefined>(undefined);

function openCreateModal(): void {
    formModalMode.value = 'create';
    editingLocation.value = undefined;
    isFormModalOpen.value = true;
}

function openEditModal(location: StorageLocationRecord): void {
    formModalMode.value = 'edit';
    editingLocation.value = location;
    isFormModalOpen.value = true;
}

const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canBulkToggleStatus = computed(() =>
    permissions.value.includes('storage_locations.toggle_status')
);
const canBulkDelete = computed(() =>
    permissions.value.includes('storage_locations.delete')
);

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        warehouseId.value !== '' ||
        locationType.value !== '' ||
        status.value !== '' ||
        zoneCode.value !== ''
);

let searchTimer: ReturnType<typeof setTimeout> | null = null;

function buildQueryParams(): Record<string, string | number> {
    const params: Record<string, string | number> = {
        sort: sort.value,
        direction: direction.value,
        per_page: perPage.value,
    };
    if (search.value.trim()) params.search = search.value.trim();
    if (warehouseId.value) params.warehouse_id = warehouseId.value;
    if (locationType.value) params.location_type = locationType.value;
    if (status.value) params.status = status.value;
    if (zoneCode.value) params.zone_code = zoneCode.value;
    return params;
}

function reloadList(): void {
    isLoading.value = true;
    router.get(routes.storageLocations, buildQueryParams(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

watch(search, () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        selectedIds.value = [];
        reloadList();
    }, 300);
});

watch([warehouseId, locationType, status, zoneCode, perPage], () => {
    selectedIds.value = [];
    reloadList();
});

function handleSort(column: string): void {
    if (sort.value === column) {
        direction.value = direction.value === 'asc' ? 'desc' : 'asc';
    } else {
        sort.value = column;
        direction.value = 'asc';
    }
    reloadList();
}

function resetFilters(): void {
    search.value = '';
    warehouseId.value = '';
    locationType.value = '';
    status.value = '';
    zoneCode.value = '';
    sort.value = 'display_order';
    direction.value = 'asc';
    perPage.value = 15;
}

function exportUrl(format: 'xlsx' | 'csv'): string {
    const query = new URLSearchParams();
    Object.entries(buildQueryParams()).forEach(([k, v]) => {
        query.set(k, String(v));
    });
    query.set('format', format);
    return `${routes.storageLocationsExport}?${query.toString()}`;
}

async function handleToggleStatus(location: StorageLocationRecord): Promise<void> {
    const nextStatus = location.status === 'active' ? 'inactive' : 'active';
    const ok = await confirmAction({
        title: `${nextStatus === 'active' ? 'Activate' : 'Deactivate'} Storage Location?`,
        text: `Are you sure you want to set "${location.location_name}" (${location.location_code}) to ${nextStatus}?`,
        confirmButtonText: nextStatus === 'active' ? 'Activate' : 'Deactivate',
        tone: nextStatus === 'active' ? 'primary' : 'warning',
    });
    if (!ok) return;

    processingId.value = location.id;
    router.patch(
        routes.storageLocationToggleStatus(location.id),
        { status: nextStatus },
        {
            preserveScroll: true,
            onSuccess: () => {
                showSuccessToast(
                    `Storage location "${location.location_name}" ${nextStatus === 'active' ? 'activated' : 'deactivated'}.`
                );
            },
            onError: (errors) => {
                showErrorToast(
                    Object.values(errors)[0] ?? 'Failed to update status.'
                );
            },
            onFinish: () => {
                processingId.value = null;
            },
        }
    );
}

async function handleDelete(location: StorageLocationRecord): Promise<void> {
    const ok = await confirmAction({
        title: 'Delete Storage Location?',
        text: `Delete "${location.location_name}" (${location.location_code})? This cannot be undone.`,
        confirmButtonText: 'Delete',
        tone: 'danger',
    });
    if (!ok) return;

    processingId.value = location.id;
    router.delete(routes.storageLocationDelete(location.id), {
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value = selectedIds.value.filter((id) => id !== location.id);
            showSuccessToast(`Storage location "${location.location_name}" deleted.`);
        },
        onError: (errors) => {
            showErrorToast(
                Object.values(errors)[0] ?? 'Cannot delete this storage location.'
            );
        },
        onFinish: () => {
            processingId.value = null;
        },
    });
}

async function handleBulkAction(action: StorageLocationBulkAction): Promise<void> {
    if (selectedIds.value.length === 0) return;

    const labelMap: Record<StorageLocationBulkAction, string> = {
        activate: 'Activate',
        deactivate: 'Deactivate',
        delete: 'Delete',
    };

    const ok = await confirmAction({
        title: `${labelMap[action]} ${selectedIds.value.length} Storage Location(s)?`,
        text: `Proceed to ${action} the selected storage locations?`,
        confirmButtonText: labelMap[action],
        tone: action === 'delete' ? 'danger' : action === 'deactivate' ? 'warning' : 'primary',
    });
    if (!ok) return;

    isBulkProcessing.value = true;
    activeBulkAction.value = action;
    router.post(
        routes.storageLocationsBulk,
        { action, ids: selectedIds.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = [];
                const flashSuccess = page.props.flash?.success;
                if (flashSuccess) {
                    showSuccessToast(flashSuccess);
                } else {
                    showWarningToast('Bulk action completed.');
                }
            },
            onError: (errors) => {
                showErrorToast(Object.values(errors)[0] ?? 'Bulk action failed.');
            },
            onFinish: () => {
                isBulkProcessing.value = false;
                activeBulkAction.value = null;
            },
        }
    );
}
</script>

<template>
    <AppLayout title="Storage Location Master" :breadcrumbs="breadcrumbs">
        <div class="space-y-5">
            <PageHeader
                title="Storage Location Master"
                badge="MAST-006"
                subtitle="Manage warehouse zones, aisles, bays, bins, capacity rules, and QR identification."
            >
                <template #actions>
                    <a
                        v-if="can.export"
                        :href="exportUrl('xlsx')"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        <Download class="h-3.5 w-3.5" aria-hidden="true" />
                        Export XLSX
                    </a>
                    <a
                        v-if="can.export"
                        :href="exportUrl('csv')"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                    >
                        <Download class="h-3.5 w-3.5" aria-hidden="true" />
                        Export CSV
                    </a>
                    <button
                        v-if="can.import"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                        @click="isImportModalOpen = true"
                    >
                        <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                        Import
                    </button>
                    <button
                        v-if="can.create"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-blue-800"
                        @click="openCreateModal"
                    >
                        <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                        New Storage Location
                    </button>
                </template>
            </PageHeader>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <DashboardStatCard
                    label="Total Locations"
                    :value="summary.total"
                    accent="blue"
                >
                    <template #icon>
                        <MapPin class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Active Locations"
                    :value="summary.active"
                    accent="emerald"
                >
                    <template #icon>
                        <CheckCircle2 class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Inactive Locations"
                    :value="summary.inactive"
                    accent="slate"
                >
                    <template #icon>
                        <PauseCircle class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Occupied Locations"
                    :value="summary.occupied"
                    accent="indigo"
                >
                    <template #icon>
                        <Package class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
            </div>

            <StorageLocationFilters
                v-model:search="search"
                v-model:warehouse-id="warehouseId"
                v-model:location-type="locationType"
                v-model:status="status"
                v-model:zone-code="zoneCode"
                v-model:per-page="perPage"
                :warehouses="warehouses"
                :location-types="locationTypes"
                :zone-options="zoneOptions"
                :parent-locations="parentOptions"
                :has-active-filters="hasActiveFilters"
                @reset="resetFilters"
            />

            <StorageLocationTable
                v-model:selected-ids="selectedIds"
                :storage-locations="storageLocations"
                :sort="sort"
                :direction="direction"
                :is-loading="isLoading"
                :processing-id="processingId"
                :is-bulk-processing="isBulkProcessing"
                :active-bulk-action="activeBulkAction"
                :can-bulk-toggle-status="canBulkToggleStatus"
                :can-bulk-delete="canBulkDelete"
                :has-active-filters="hasActiveFilters"
                :can-create="can.create"
                @sort="handleSort"
                @create="openCreateModal"
                @edit="openEditModal"
                @view="selectedLocation = $event"
                @toggle-status="handleToggleStatus"
                @delete="handleDelete"
                @bulk-action="handleBulkAction"
                @reset-filters="resetFilters"
            />
        </div>

        <StorageLocationDetailDrawer
            :location="selectedLocation"
            @close="selectedLocation = null"
        />

        <StorageLocationImportModal
            :open="isImportModalOpen"
            @close="isImportModalOpen = false"
            @imported="reloadList"
        />

        <StorageLocationFormModal
            :open="isFormModalOpen"
            :mode="formModalMode"
            :location="editingLocation"
            :next-code-preview="nextCodePreview"
            :warehouses="warehouses"
            :location-types="locationTypes"
            :parent-locations="parentOptions"
            :units="units"
            @close="isFormModalOpen = false"
            @saved="isFormModalOpen = false"
        />
    </AppLayout>
</template>
