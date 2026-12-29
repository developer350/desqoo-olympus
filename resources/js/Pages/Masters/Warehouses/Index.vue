<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Download,
    Package,
    PauseCircle,
    Plus,
    Upload,
    Warehouse as WarehouseIcon,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import PageHeader from '@/Components/PageHeader.vue';
import WarehouseDetailDrawer from '@/Components/Warehouses/WarehouseDetailDrawer.vue';
import WarehouseFilters from '@/Components/Warehouses/WarehouseFilters.vue';
import WarehouseFormModal from '@/Components/Warehouses/WarehouseFormModal.vue';
import WarehouseImportModal from '@/Components/Warehouses/WarehouseImportModal.vue';
import WarehouseTable from '@/Components/Warehouses/WarehouseTable.vue';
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
    PaginatedWarehouses,
    WarehouseBulkAction,
    WarehouseFiltersState,
    WarehouseRecord,
    WarehouseSummary,
    WarehouseTypeOption,
} from '@/types/warehouses';

interface Props {
    warehouses: PaginatedWarehouses;
    filters: WarehouseFiltersState;
    summary: WarehouseSummary;
    warehouseTypes: WarehouseTypeOption[];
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
    { label: 'Warehouse Master' },
];

const search = ref(props.filters.search);
const warehouseType = ref<string>(props.filters.warehouse_type);
const status = ref(props.filters.status);
const sort = ref(props.filters.sort);
const direction = ref(props.filters.direction);
const perPage = ref(props.filters.per_page);
const isLoading = ref(false);
const processingId = ref<number | null>(null);
const isBulkProcessing = ref(false);
const activeBulkAction = ref<WarehouseBulkAction | null>(null);
const selectedIds = ref<number[]>([]);
const selectedWarehouse = ref<WarehouseRecord | null>(null);
const isImportModalOpen = ref(false);
const isFormModalOpen = ref(false);
const formModalMode = ref<'create' | 'edit'>('create');
const editingWarehouse = ref<WarehouseRecord | undefined>(undefined);

const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canBulkToggleStatus = computed(() =>
    permissions.value.includes('warehouses.toggle_status')
);
const canBulkDelete = computed(() =>
    permissions.value.includes('warehouses.delete')
);

const currentPageIds = computed(() => props.warehouses.data.map((w) => w.id));
const allSelected = computed(
    () =>
        currentPageIds.value.length > 0 &&
        currentPageIds.value.every((id) => selectedIds.value.includes(id))
);
const someSelected = computed(() =>
    currentPageIds.value.some((id) => selectedIds.value.includes(id))
);

watch(
    () => props.warehouses.data,
    () => {
        selectedIds.value = [];
    }
);

watch(
    () => props.filters,
    (next) => {
        search.value = next.search;
        warehouseType.value = next.warehouse_type;
        status.value = next.status;
        sort.value = next.sort;
        direction.value = next.direction;
        perPage.value = next.per_page;
    }
);

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        warehouseType.value !== 'all' ||
        status.value !== 'all' ||
        perPage.value !== 15
);

let searchTimer: ReturnType<typeof setTimeout> | null = null;

function buildQueryParams(): Record<string, string | number> {
    const params: Record<string, string | number> = {};
    if (search.value.trim() !== '') params.search = search.value.trim();
    if (warehouseType.value !== 'all') params.warehouse_type = warehouseType.value;
    if (status.value !== 'all') params.status = status.value;
    if (sort.value !== 'display_order') params.sort = sort.value;
    if (direction.value !== 'asc') params.direction = direction.value;
    if (perPage.value !== 15) params.per_page = perPage.value;
    return params;
}

function reloadList(): void {
    isLoading.value = true;
    router.get(routes.warehouses, buildQueryParams(), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

function onSearchUpdate(val: string): void {
    search.value = val;
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => reloadList(), 300);
}

function onWarehouseTypeUpdate(val: string): void {
    warehouseType.value = val;
    reloadList();
}

function onStatusUpdate(val: string): void {
    status.value = val;
    reloadList();
}

function onPerPageUpdate(val: number): void {
    perPage.value = val;
    reloadList();
}

function resetFilters(): void {
    search.value = '';
    warehouseType.value = 'all';
    status.value = 'all';
    sort.value = 'display_order';
    direction.value = 'asc';
    perPage.value = 15;
    reloadList();
}

function onSort(column: string): void {
    if (sort.value === column) {
        direction.value = direction.value === 'asc' ? 'desc' : 'asc';
    } else {
        sort.value = column;
        direction.value = 'asc';
    }
    reloadList();
}

function toggleAll(): void {
    if (allSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = [...currentPageIds.value];
    }
}

function toggleSelect(id: number): void {
    if (selectedIds.value.includes(id)) {
        selectedIds.value = selectedIds.value.filter((item) => item !== id);
    } else {
        selectedIds.value = [...selectedIds.value, id];
    }
}

function openCreateModal(): void {
    formModalMode.value = 'create';
    editingWarehouse.value = undefined;
    isFormModalOpen.value = true;
}

function openEditModal(wh: WarehouseRecord): void {
    selectedWarehouse.value = null;
    formModalMode.value = 'edit';
    editingWarehouse.value = wh;
    isFormModalOpen.value = true;
}

function handleModalSaved(): void {
    isFormModalOpen.value = false;
    reloadList();
}

async function handleToggleStatus(wh: WarehouseRecord): Promise<void> {
    const nextStatus = wh.status === 'active' ? 'inactive' : 'active';
    const verb = nextStatus === 'active' ? 'Activate' : 'Deactivate';

    const confirmed = await confirmAction({
        title: `${verb} warehouse?`,
        text: `Are you sure you want to ${verb.toLowerCase()} "${wh.warehouse_name}" (${wh.warehouse_code})?`,
        confirmButtonText: verb,
        icon: 'question',
    });
    if (!confirmed) return;

    processingId.value = wh.id;
    router.patch(
        routes.warehouseToggleStatus(wh.id),
        { status: nextStatus },
        {
            preserveScroll: true,
            onFinish: () => {
                processingId.value = null;
            },
        }
    );
}

async function handleDelete(wh: WarehouseRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Delete warehouse?',
        text: `Delete "${wh.warehouse_name}" (${wh.warehouse_code})? This cannot be undone.`,
        confirmButtonText: 'Delete',
        icon: 'warning',
    });
    if (!confirmed) return;

    processingId.value = wh.id;
    router.delete(routes.warehouseDelete(wh.id), {
        preserveScroll: true,
        onFinish: () => {
            processingId.value = null;
        },
    });
}

async function handleBulkAction(action: WarehouseBulkAction): Promise<void> {
    if (selectedIds.value.length === 0) return;

    const label = action === 'activate' ? 'Activate' : action === 'deactivate' ? 'Deactivate' : 'Delete';
    const confirmed = await confirmAction({
        title: `${label} ${selectedIds.value.length} warehouse(s)?`,
        text:
            action === 'delete'
                ? 'Selected warehouses without linked stock or transactions will be deleted.'
                : `Selected warehouses will be marked as ${action === 'activate' ? 'active' : 'inactive'}.`,
        confirmButtonText: label,
        icon: action === 'delete' ? 'warning' : 'question',
    });
    if (!confirmed) return;

    isBulkProcessing.value = true;
    activeBulkAction.value = action;
    router.post(
        routes.warehousesBulk,
        {
            action,
            ids: selectedIds.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = [];
            },
            onFinish: () => {
                isBulkProcessing.value = false;
                activeBulkAction.value = null;
            },
        }
    );
}

function paginate(url: string): void {
    isLoading.value = true;
    router.visit(url, {
        preserveState: true,
        preserveScroll: true,
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

function exportUrl(format: 'xlsx' | 'csv'): string {
    const params = new URLSearchParams();
    params.set('format', format);
    if (search.value.trim() !== '') params.set('search', search.value.trim());
    if (warehouseType.value !== 'all') params.set('warehouse_type', warehouseType.value);
    if (status.value !== 'all') params.set('status', status.value);
    return `${routes.warehousesExport}?${params.toString()}`;
}

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) showSuccessToast(flash.success);
        if (flash?.warning) showWarningToast(flash.warning);
        if (flash?.error) showErrorToast(flash.error);
    },
    { deep: true }
);
</script>

<template>
    <AppLayout title="Warehouse Master" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Warehouse Master"
                badge="MAST-005"
                description="Manage warehouses, stores, storage locations, racks, and inventory rules."
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            v-if="can.export"
                            :href="exportUrl('xlsx')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            Export XLSX
                        </a>
                        <a
                            v-if="can.export"
                            :href="exportUrl('csv')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            Export CSV
                        </a>
                        <button
                            v-if="can.import"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            @click="isImportModalOpen = true"
                        >
                            <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                            Import
                        </button>
                        <button
                            v-if="can.create"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                            @click="openCreateModal"
                        >
                            <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                            New Warehouse
                        </button>
                    </div>
                </template>
            </PageHeader>

            <!-- Summary Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <DashboardStatCard
                    label="Total Warehouses"
                    :value="summary.total"
                    accent="blue"
                >
                    <template #icon>
                        <WarehouseIcon class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Active Warehouses"
                    :value="summary.active"
                    accent="emerald"
                >
                    <template #icon>
                        <CheckCircle2 class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Inactive Warehouses"
                    :value="summary.inactive"
                    accent="slate"
                >
                    <template #icon>
                        <PauseCircle class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Stored Items"
                    :value="summary.stored_items"
                    accent="indigo"
                >
                    <template #icon>
                        <Package class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
            </div>

            <!-- Filters -->
            <WarehouseFilters
                :search="search"
                :warehouse-type="warehouseType"
                :status="status"
                :per-page="perPage"
                :has-active-filters="hasActiveFilters"
                :warehouse-types="warehouseTypes"
                @update:search="onSearchUpdate"
                @update:warehouse-type="onWarehouseTypeUpdate"
                @update:status="onStatusUpdate"
                @update:per-page="onPerPageUpdate"
                @reset="resetFilters"
            />

            <!-- Table -->
            <WarehouseTable
                :warehouses="warehouses"
                :selected-ids="selectedIds"
                :all-selected="allSelected"
                :some-selected="someSelected"
                :sort="sort"
                :direction="direction"
                :is-loading="isLoading"
                :processing-id="processingId"
                :is-bulk-processing="isBulkProcessing"
                :active-bulk-action="activeBulkAction"
                :can-bulk-toggle-status="canBulkToggleStatus"
                :can-bulk-delete="canBulkDelete"
                :can-create="can.create"
                @toggle-all="toggleAll"
                @toggle-select="toggleSelect"
                @sort="onSort"
                @view="(wh) => (selectedWarehouse = wh)"
                @edit="openEditModal"
                @toggle-status="handleToggleStatus"
                @delete="handleDelete"
                @bulk-action="handleBulkAction"
                @clear-selection="selectedIds = []"
                @paginate="paginate"
                @reset-filters="resetFilters"
                @create="openCreateModal"
            />
        </div>

        <WarehouseDetailDrawer
            :warehouse="selectedWarehouse"
            @close="selectedWarehouse = null"
            @edit="openEditModal"
        />

        <WarehouseFormModal
            :open="isFormModalOpen"
            :mode="formModalMode"
            :warehouse="editingWarehouse"
            :next-code-preview="nextCodePreview"
            :warehouse-types="warehouseTypes"
            @close="isFormModalOpen = false"
            @saved="handleModalSaved"
        />

        <WarehouseImportModal
            :open="isImportModalOpen"
            @close="isImportModalOpen = false"
            @imported="reloadList"
        />
    </AppLayout>
</template>
