<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Download,
    PauseCircle,
    Plus,
    Ruler,
    Scale,
    Upload,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import PageHeader from '@/Components/PageHeader.vue';
import UnitDetailDrawer from '@/Components/Units/UnitDetailDrawer.vue';
import UnitFilters from '@/Components/Units/UnitFilters.vue';
import UnitFormModal from '@/Components/Units/UnitFormModal.vue';
import UnitImportModal from '@/Components/Units/UnitImportModal.vue';
import UnitTable from '@/Components/Units/UnitTable.vue';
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
    BaseUnitOption,
    PaginatedUnits,
    UnitBulkAction,
    UnitFiltersState,
    UnitRecord,
    UnitSummary,
} from '@/types/units';

interface Props {
    units: PaginatedUnits;
    filters: UnitFiltersState;
    summary: UnitSummary;
    baseUnitOptions: BaseUnitOption[];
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
    { label: 'Unit of Measurement' },
];

const search = ref(props.filters.search);
const unitType = ref<string>(props.filters.unit_type);
const status = ref(props.filters.status);
const sort = ref(props.filters.sort);
const direction = ref(props.filters.direction);
const perPage = ref(props.filters.per_page);
const isLoading = ref(false);
const processingId = ref<number | null>(null);
const isBulkProcessing = ref(false);
const activeBulkAction = ref<UnitBulkAction | null>(null);
const selectedIds = ref<number[]>([]);
const selectedUnit = ref<UnitRecord | null>(null);
const isImportModalOpen = ref(false);
const isFormModalOpen = ref(false);
const formModalMode = ref<'create' | 'edit'>('create');
const editingUnit = ref<UnitRecord | undefined>(undefined);

const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canBulkToggleStatus = computed(() =>
    permissions.value.includes('units.toggle_status')
);
const canBulkDelete = computed(() =>
    permissions.value.includes('units.delete')
);

const currentPageIds = computed(() => props.units.data.map((u) => u.id));
const allSelected = computed(
    () =>
        currentPageIds.value.length > 0 &&
        currentPageIds.value.every((id) => selectedIds.value.includes(id))
);
const someSelected = computed(() =>
    currentPageIds.value.some((id) => selectedIds.value.includes(id))
);

watch(
    () => props.units.data,
    () => {
        selectedIds.value = [];
    }
);

watch(
    () => props.filters,
    (next) => {
        search.value = next.search;
        unitType.value = next.unit_type;
        status.value = next.status;
        sort.value = next.sort;
        direction.value = next.direction;
        perPage.value = next.per_page;
    }
);

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        unitType.value !== 'all' ||
        status.value !== 'all' ||
        perPage.value !== 15
);

let searchTimer: ReturnType<typeof setTimeout> | null = null;

function buildQueryParams(): Record<string, string | number> {
    const params: Record<string, string | number> = {};
    if (search.value.trim() !== '') params.search = search.value.trim();
    if (unitType.value !== 'all') params.unit_type = unitType.value;
    if (status.value !== 'all') params.status = status.value;
    if (sort.value !== 'display_order') params.sort = sort.value;
    if (direction.value !== 'asc') params.direction = direction.value;
    if (perPage.value !== 15) params.per_page = perPage.value;
    return params;
}

function reloadList(): void {
    isLoading.value = true;
    router.get(routes.units, buildQueryParams(), {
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

function onUnitTypeUpdate(val: string): void {
    unitType.value = val;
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
    unitType.value = 'all';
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
    editingUnit.value = undefined;
    isFormModalOpen.value = true;
}

function openEdit(unit: UnitRecord): void {
    selectedUnit.value = null;
    formModalMode.value = 'edit';
    editingUnit.value = unit;
    isFormModalOpen.value = true;
}

function handleFormSaved(_mode: 'create' | 'edit'): void {
    isFormModalOpen.value = false;
    const flash = page.props.flash;
    if (flash?.success) {
        showSuccessToast(flash.success);
    }
}

async function handleToggleStatus(unit: UnitRecord): Promise<void> {
    const nextStatus = unit.status === 'active' ? 'inactive' : 'active';
    const confirmed = await confirmAction({
        title: `${nextStatus === 'active' ? 'Activate' : 'Deactivate'} "${unit.unit_name}"?`,
        text:
            nextStatus === 'inactive'
                ? 'Inactive units cannot be selected for new transactions or item categories.'
                : 'This unit will become available across masters and transactions.',
        confirmButtonText: nextStatus === 'active' ? 'Activate' : 'Deactivate',
        tone: nextStatus === 'active' ? 'primary' : 'warning',
    });

    if (!confirmed) return;

    processingId.value = unit.id;
    router.patch(
        routes.unitToggleStatus(unit.id),
        { status: nextStatus },
        {
            preserveScroll: true,
            onSuccess: () => {
                const flash = page.props.flash;
                if (flash?.success) showSuccessToast(flash.success);
                if (flash?.error) showErrorToast(flash.error);
            },
            onError: (errors) => {
                const msg = Object.values(errors)[0];
                if (msg) showErrorToast(String(msg));
            },
            onFinish: () => {
                processingId.value = null;
            },
        }
    );
}

async function handleDelete(unit: UnitRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: `Delete "${unit.unit_name}"?`,
        text: 'Units referenced by derived units or item categories cannot be deleted.',
        confirmButtonText: 'Delete Unit',
        tone: 'danger',
    });

    if (!confirmed) return;

    processingId.value = unit.id;
    router.delete(routes.unitDelete(unit.id), {
        preserveScroll: true,
        onSuccess: () => {
            const flash = page.props.flash;
            if (flash?.success) showSuccessToast(flash.success);
            if (flash?.error) showErrorToast(flash.error);
        },
        onFinish: () => {
            processingId.value = null;
        },
    });
}

async function handleBulkAction(action: UnitBulkAction): Promise<void> {
    if (selectedIds.value.length === 0) return;

    const label = action === 'activate' ? 'Activate' : action === 'deactivate' ? 'Deactivate' : 'Delete';
    const confirmed = await confirmAction({
        title: `${label} ${selectedIds.value.length} selected unit(s)?`,
        text: 'Any units with dependency restrictions will be skipped automatically.',
        confirmButtonText: label,
        tone: action === 'delete' ? 'danger' : action === 'deactivate' ? 'warning' : 'primary',
    });

    if (!confirmed) return;

    isBulkProcessing.value = true;
    activeBulkAction.value = action;
    router.post(
        routes.unitsBulk,
        { action, ids: selectedIds.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = [];
                const flash = page.props.flash;
                if (flash?.success) showSuccessToast(flash.success);
                if (flash?.warning) showWarningToast(flash.warning);
                if (flash?.error) showErrorToast(flash.error);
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
    for (const [k, v] of Object.entries(buildQueryParams())) {
        params.set(k, String(v));
    }
    return `${routes.unitsExport}?${params.toString()}`;
}
</script>

<template>
    <AppLayout title="Unit of Measurement" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Unit of Measurement Master"
                badge="MAST-002"
                description="Standardise measurement units, base-unit conversions, and decimal precision rules."
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="can.import"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            @click="isImportModalOpen = true"
                        >
                            <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                            Import
                        </button>
                        <a
                            v-if="can.export"
                            :href="exportUrl('xlsx')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            Export XLSX
                        </a>
                        <a
                            v-if="can.export"
                            :href="exportUrl('csv')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            CSV
                        </a>
                        <button
                            v-if="can.create"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white shadow-xs hover:bg-blue-800"
                            @click="openCreateModal"
                        >
                            <Plus class="h-4 w-4" aria-hidden="true" />
                            New Unit
                        </button>
                    </div>
                </template>
            </PageHeader>

            <!-- 4 KPI Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <DashboardStatCard
                    label="Total Units"
                    :value="summary.total"
                    accent="blue"
                >
                    <template #icon>
                        <Ruler class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Active Units"
                    :value="summary.active"
                    accent="emerald"
                >
                    <template #icon>
                        <CheckCircle2 class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Inactive Units"
                    :value="summary.inactive"
                    accent="amber"
                >
                    <template #icon>
                        <PauseCircle class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Base Units"
                    :value="summary.base_units"
                    accent="blue"
                >
                    <template #icon>
                        <Scale class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
            </div>

            <UnitFilters
                :search="search"
                :unit-type="unitType"
                :status="status"
                :per-page="perPage"
                :has-active-filters="hasActiveFilters"
                @update:search="onSearchUpdate"
                @update:unit-type="onUnitTypeUpdate"
                @update:status="onStatusUpdate"
                @update:per-page="onPerPageUpdate"
                @reset="resetFilters"
            />

            <UnitTable
                :units="units"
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
                @view="selectedUnit = $event"
                @edit="openEdit"
                @toggle-status="handleToggleStatus"
                @delete="handleDelete"
                @bulk-action="handleBulkAction"
                @clear-selection="selectedIds = []"
                @paginate="paginate"
                @reset-filters="resetFilters"
                @create="openCreateModal"
            />
        </div>

        <UnitDetailDrawer
            :unit="selectedUnit"
            @close="selectedUnit = null"
            @edit="openEdit"
        />

        <UnitFormModal
            :open="isFormModalOpen"
            :mode="formModalMode"
            :unit="editingUnit"
            :next-code-preview="nextCodePreview"
            :base-unit-options="baseUnitOptions"
            @close="isFormModalOpen = false"
            @saved="handleFormSaved"
        />

        <UnitImportModal
            :open="isImportModalOpen"
            @close="isImportModalOpen = false"
            @imported="reloadList()"
        />
    </AppLayout>
</template>
