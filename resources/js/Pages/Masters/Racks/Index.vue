<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import {
    Building2,
    CheckCircle2,
    Download,
    Layers,
    PauseCircle,
    Plus,
    Upload,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import PageHeader from '@/Components/PageHeader.vue';
import RackDetailDrawer from '@/Components/Racks/RackDetailDrawer.vue';
import RackFilters from '@/Components/Racks/RackFilters.vue';
import RackFormModal from '@/Components/Racks/RackFormModal.vue';
import RackImportModal from '@/Components/Racks/RackImportModal.vue';
import RackTable from '@/Components/Racks/RackTable.vue';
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
    PaginatedRacks,
    RackBulkAction,
    RackFiltersState,
    RackRecord,
    RackStorageLocationRef,
    RackSummary,
    RackTypeOption,
    RackUnitRef,
    RackWarehouseRef,
} from '@/types/racks';

interface Props {
    racks: PaginatedRacks;
    filters: RackFiltersState;
    summary: RackSummary;
    rackTypes: RackTypeOption[];
    warehouses: RackWarehouseRef[];
    storageLocations: RackStorageLocationRef[];
    zoneOptions: string[];
    units: RackUnitRef[];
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
    { label: 'Rack Management Master' },
];

const search = ref(props.filters.search);
const warehouseId = ref(props.filters.warehouse_id);
const storageLocationId = ref(props.filters.storage_location_id);
const rackType = ref(props.filters.rack_type);
const zoneCode = ref(props.filters.zone_code);
const status = ref(props.filters.status);
const sort = ref(props.filters.sort);
const direction = ref<'asc' | 'desc'>(props.filters.direction);
const perPage = ref(props.filters.per_page);

const isLoading = ref(false);
const processingId = ref<number | null>(null);
const isBulkProcessing = ref(false);
const activeBulkAction = ref<RackBulkAction | null>(null);
const selectedIds = ref<number[]>([]);
const selectedRack = ref<RackRecord | null>(null);
const isImportModalOpen = ref(false);
const isFormModalOpen = ref(false);
const formModalMode = ref<'create' | 'edit'>('create');
const editingRack = ref<RackRecord | undefined>(undefined);

function openCreateModal(): void {
    formModalMode.value = 'create';
    editingRack.value = undefined;
    isFormModalOpen.value = true;
}

function openEditModal(rack: RackRecord): void {
    formModalMode.value = 'edit';
    editingRack.value = rack;
    isFormModalOpen.value = true;
}

const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canBulkToggleStatus = computed(() =>
    permissions.value.includes('racks.toggle_status')
);
const canBulkDelete = computed(() =>
    permissions.value.includes('racks.delete')
);

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        warehouseId.value !== '' ||
        storageLocationId.value !== '' ||
        rackType.value !== '' ||
        zoneCode.value !== '' ||
        status.value !== ''
);

let searchTimer: ReturnType<typeof setTimeout> | null = null;

function buildQueryParams(): Record<string, string | number> {
    const params: Record<string, string | number> = {
        sort: sort.value,
        direction: direction.value,
        per_page: perPage.value,
    };

    if (search.value.trim() !== '') params.search = search.value.trim();
    if (warehouseId.value !== '') params.warehouse_id = warehouseId.value;
    if (storageLocationId.value !== '') params.storage_location_id = storageLocationId.value;
    if (rackType.value !== '') params.rack_type = rackType.value;
    if (zoneCode.value !== '') params.zone_code = zoneCode.value;
    if (status.value !== '') params.status = status.value;

    return params;
}

function applyFilters(): void {
    isLoading.value = true;
    selectedIds.value = [];

    router.get(routes.racks, buildQueryParams(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

function resetFilters(): void {
    search.value = '';
    warehouseId.value = '';
    storageLocationId.value = '';
    rackType.value = '';
    zoneCode.value = '';
    status.value = '';
    sort.value = 'display_order';
    direction.value = 'asc';
    perPage.value = 15;
    applyFilters();
}

function handleSort(column: string): void {
    if (sort.value === column) {
        direction.value = direction.value === 'asc' ? 'desc' : 'asc';
    } else {
        sort.value = column;
        direction.value = 'asc';
    }
    applyFilters();
}

function exportUrl(format: 'xlsx' | 'csv'): string {
    const params = buildQueryParams();
    const query = new URLSearchParams();
    query.set('format', format);
    Object.entries(params).forEach(([k, v]) => query.set(k, String(v)));
    return `${routes.racksExport}?${query.toString()}`;
}

watch(search, () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => applyFilters(), 300);
});

watch(warehouseId, (newWh) => {
    if (storageLocationId.value) {
        const loc = props.storageLocations.find(
            (l) => String(l.id) === storageLocationId.value
        );
        if (!loc || String(loc.warehouse_id) !== newWh) {
            storageLocationId.value = '';
        }
    }
    applyFilters();
});

watch([storageLocationId, rackType, zoneCode, status, perPage], () => {
    applyFilters();
});

async function handleToggleStatus(rack: RackRecord): Promise<void> {
    const nextStatus = rack.status === 'active' ? 'inactive' : 'active';
    const confirmed = await confirmAction({
        title: `${nextStatus === 'active' ? 'Activate' : 'Deactivate'} Rack?`,
        text:
            nextStatus === 'inactive'
                ? `Deactivating "${rack.rack_name}" (${rack.rack_code}) will prevent it from being selected for new stock put-away.`
                : `Activate "${rack.rack_name}" (${rack.rack_code}) for warehouse operations?`,
        confirmButtonText: nextStatus === 'active' ? 'Activate' : 'Deactivate',
        tone: nextStatus === 'active' ? 'primary' : 'warning',
    });

    if (!confirmed) return;

    processingId.value = rack.id;
    router.patch(
        routes.rackToggleStatus(rack.id),
        { status: nextStatus },
        {
            preserveScroll: true,
            onSuccess: () => showSuccessToast(`Rack status updated to ${nextStatus}.`),
            onError: (errors) =>
                showErrorToast(Object.values(errors)[0] ?? 'Unable to update status.'),
            onFinish: () => {
                processingId.value = null;
            },
        }
    );
}

async function handleDelete(rack: RackRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Delete Rack?',
        text: `Permanently delete "${rack.rack_name}" (${rack.rack_code})? This cannot be undone.`,
        confirmButtonText: 'Delete',
        tone: 'danger',
    });

    if (!confirmed) return;

    processingId.value = rack.id;
    router.delete(routes.rackDelete(rack.id), {
        preserveScroll: true,
        onSuccess: () => showSuccessToast('Rack deleted successfully.'),
        onError: (errors) =>
            showErrorToast(Object.values(errors)[0] ?? 'Unable to delete rack.'),
        onFinish: () => {
            processingId.value = null;
        },
    });
}

async function handleBulkAction(action: RackBulkAction): Promise<void> {
    if (selectedIds.value.length === 0) return;

    const label =
        action === 'activate'
            ? 'Activate'
            : action === 'deactivate'
              ? 'Deactivate'
              : 'Delete';

    const confirmed = await confirmAction({
        title: `${label} ${selectedIds.value.length} rack(s)?`,
        text:
            action === 'delete'
                ? 'Selected racks without linked stock or transactions will be permanently deleted.'
                : `Selected racks will be ${action}d.`,
        confirmButtonText: label,
        tone: action === 'delete' ? 'danger' : action === 'deactivate' ? 'warning' : 'primary',
    });

    if (!confirmed) return;

    isBulkProcessing.value = true;
    activeBulkAction.value = action;

    router.post(
        routes.racksBulk,
        { action, ids: selectedIds.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = [];
                showSuccessToast(`Bulk ${action} completed.`);
            },
            onError: (errors) =>
                showWarningToast(Object.values(errors)[0] ?? 'Bulk action failed.'),
            onFinish: () => {
                isBulkProcessing.value = false;
                activeBulkAction.value = null;
            },
        }
    );
}
</script>

<template>
    <AppLayout title="Rack Management Master" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Rack Management Master"
                description="Configure warehouse racks, shelf levels, bins, and storage capacity across storage locations."
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            v-if="can.export"
                            :href="exportUrl('xlsx')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 shadow-xs transition hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            Export XLSX
                        </a>
                        <a
                            v-if="can.export"
                            :href="exportUrl('csv')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 shadow-xs transition hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            Export CSV
                        </a>
                        <button
                            v-if="can.import"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 shadow-xs transition hover:bg-slate-50"
                            @click="isImportModalOpen = true"
                        >
                            <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                            Import
                        </button>
                        <button
                            v-if="can.create"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-blue-700"
                            @click="openCreateModal"
                        >
                            <Plus class="h-4 w-4" aria-hidden="true" />
                            Add Rack
                        </button>
                    </div>
                </template>
            </PageHeader>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <DashboardStatCard
                    label="Total Racks"
                    :value="summary.total"
                    accent="blue"
                >
                    <template #icon>
                        <Layers class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Active Racks"
                    :value="summary.active"
                    accent="emerald"
                >
                    <template #icon>
                        <CheckCircle2 class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Inactive Racks"
                    :value="summary.inactive"
                    accent="slate"
                >
                    <template #icon>
                        <PauseCircle class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Warehouses with Racks"
                    :value="summary.warehouses_with_racks"
                    accent="indigo"
                >
                    <template #icon>
                        <Building2 class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
            </div>

            <RackFilters
                v-model:search="search"
                v-model:warehouse-id="warehouseId"
                v-model:storage-location-id="storageLocationId"
                v-model:rack-type="rackType"
                v-model:zone-code="zoneCode"
                v-model:status="status"
                v-model:per-page="perPage"
                :warehouses="warehouses"
                :storage-locations="storageLocations"
                :rack-types="rackTypes"
                :zone-options="zoneOptions"
                :has-active-filters="hasActiveFilters"
                @reset="resetFilters"
            />

            <RackTable
                v-model:selected-ids="selectedIds"
                :racks="racks"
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
                @view="(r) => (selectedRack = r)"
                @toggle-status="handleToggleStatus"
                @delete="handleDelete"
                @bulk-action="handleBulkAction"
                @reset-filters="resetFilters"
            />
        </div>

        <RackDetailDrawer
            :rack="selectedRack"
            @close="selectedRack = null"
            @edit="(r) => { selectedRack = null; openEditModal(r); }"
        />

        <RackFormModal
            :open="isFormModalOpen"
            :mode="formModalMode"
            :rack="editingRack"
            :next-code-preview="nextCodePreview"
            :warehouses="warehouses"
            :storage-locations="storageLocations"
            :rack-types="rackTypes"
            :units="units"
            @close="isFormModalOpen = false"
            @saved="() => router.reload({ only: ['racks', 'summary', 'zoneOptions', 'nextCodePreview'] })"
        />

        <RackImportModal
            :open="isImportModalOpen"
            @close="isImportModalOpen = false"
            @imported="() => router.reload({ only: ['racks', 'summary', 'zoneOptions', 'nextCodePreview'] })"
        />
    </AppLayout>
</template>
