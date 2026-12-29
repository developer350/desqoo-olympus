<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Download,
    Layers,
    PauseCircle,
    Plus,
    ShieldCheck,
    Upload,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import PageHeader from '@/Components/PageHeader.vue';
import StockStatusFilters from '@/Components/StockStatuses/StockStatusFilters.vue';
import StockStatusFormModal from '@/Components/StockStatuses/StockStatusFormModal.vue';
import StockStatusImportModal from '@/Components/StockStatuses/StockStatusImportModal.vue';
import StockStatusTable from '@/Components/StockStatuses/StockStatusTable.vue';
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
    PaginatedStockStatuses,
    StockStatusBulkAction,
    StockStatusFiltersState,
    StockStatusRecord,
    StockStatusSummary,
} from '@/types/stock-statuses';

interface Props {
    stockStatuses: PaginatedStockStatuses;
    filters: StockStatusFiltersState;
    summary: StockStatusSummary;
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
    { label: 'Stock Status Master' },
];

const search = ref(props.filters.search);
const status = ref(props.filters.status);
const sort = ref(props.filters.sort);
const direction = ref<'asc' | 'desc'>(props.filters.direction);
const perPage = ref(props.filters.per_page);

const isLoading = ref(false);
const processingId = ref<number | null>(null);
const isBulkProcessing = ref(false);
const activeBulkAction = ref<StockStatusBulkAction | null>(null);
const selectedIds = ref<number[]>([]);
const isImportModalOpen = ref(false);
const isFormModalOpen = ref(false);
const formModalMode = ref<'create' | 'edit'>('create');
const editingStockStatus = ref<StockStatusRecord | undefined>(undefined);

function openCreateModal(): void {
    formModalMode.value = 'create';
    editingStockStatus.value = undefined;
    isFormModalOpen.value = true;
}

function openEditModal(record: StockStatusRecord): void {
    formModalMode.value = 'edit';
    editingStockStatus.value = record;
    isFormModalOpen.value = true;
}

const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canUpdate = computed(() =>
    permissions.value.includes('stock_statuses.update')
);
const canToggleStatus = computed(() =>
    permissions.value.includes('stock_statuses.toggle_status')
);
const canDelete = computed(() =>
    permissions.value.includes('stock_statuses.delete')
);

const hasActiveFilters = computed(
    () => search.value.trim() !== '' || status.value !== ''
);

let searchTimer: ReturnType<typeof setTimeout> | null = null;

function buildQueryParams(): Record<string, string | number> {
    const params: Record<string, string | number> = {
        sort: sort.value,
        direction: direction.value,
        per_page: perPage.value,
    };
    if (search.value.trim()) params.search = search.value.trim();
    if (status.value) params.status = status.value;
    return params;
}

function reloadList(): void {
    isLoading.value = true;
    router.get(routes.stockStatuses, buildQueryParams(), {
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

watch([status, perPage], () => {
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

function handleReset(): void {
    search.value = '';
    status.value = '';
    sort.value = 'display_order';
    direction.value = 'asc';
    perPage.value = 15;
    selectedIds.value = [];
    reloadList();
}

function handlePaginate(url: string): void {
    isLoading.value = true;
    router.get(url, {}, {
        preserveState: true,
        preserveScroll: true,
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

async function handleToggleStatus(record: StockStatusRecord): Promise<void> {
    const nextStatus = record.status === 'active' ? 'inactive' : 'active';
    const ok = await confirmAction({
        title: `${nextStatus === 'active' ? 'Activate' : 'Deactivate'} Stock Status?`,
        text: `Change status of "${record.status_name}" (${record.status_code}) to ${nextStatus}?`,
        confirmButtonText: nextStatus === 'active' ? 'Activate' : 'Deactivate',
        tone: nextStatus === 'active' ? 'primary' : 'warning',
    });
    if (!ok) return;

    processingId.value = record.id;
    router.patch(
        routes.stockStatusToggleStatus(record.id),
        { status: nextStatus },
        {
            preserveScroll: true,
            onSuccess: () => showSuccessToast('Stock status updated.'),
            onError: (e) =>
                showErrorToast(Object.values(e)[0] ?? 'Status update failed.'),
            onFinish: () => {
                processingId.value = null;
            },
        }
    );
}

async function handleBulk(action: StockStatusBulkAction): Promise<void> {
    if (selectedIds.value.length === 0) return;

    const label =
        action === 'activate'
            ? 'Activate'
            : action === 'deactivate'
              ? 'Deactivate'
              : 'Delete';

    const ok = await confirmAction({
        title: `${label} ${selectedIds.value.length} Stock Status(es)?`,
        text:
            action === 'delete'
                ? 'Referenced stock statuses will be skipped automatically.'
                : `Apply ${label.toLowerCase()} to the selected stock statuses?`,
        confirmButtonText: label,
        tone: action === 'delete' ? 'danger' : 'warning',
    });
    if (!ok) return;

    isBulkProcessing.value = true;
    activeBulkAction.value = action;
    router.post(
        routes.stockStatusesBulk,
        { action, ids: selectedIds.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = [];
                const flash = page.props.flash as {
                    success?: string;
                    warning?: string;
                };
                if (flash?.warning) {
                    showWarningToast(flash.warning);
                } else {
                    showSuccessToast(
                        flash?.success ?? 'Bulk action completed.'
                    );
                }
            },
            onError: (e) =>
                showErrorToast(Object.values(e)[0] ?? 'Bulk action failed.'),
            onFinish: () => {
                isBulkProcessing.value = false;
                activeBulkAction.value = null;
            },
        }
    );
}

function exportUrl(format: 'xlsx' | 'csv'): string {
    const params = new URLSearchParams();
    params.set('format', format);
    if (search.value.trim()) params.set('search', search.value.trim());
    if (status.value) params.set('status', status.value);
    params.set('sort', sort.value);
    params.set('direction', direction.value);
    return `${routes.stockStatusesExport}?${params.toString()}`;
}
</script>

<template>
    <AppLayout title="Stock Status Master" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Stock Status Master"
                description="Configure inventory status codes, operational permissions, quality inspection gates, and release approvals."
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            v-if="can.export"
                            :href="exportUrl('xlsx')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-xs hover:bg-slate-50"
                        >
                            <Download class="h-4 w-4" />
                            Export Excel
                        </a>
                        <a
                            v-if="can.export"
                            :href="exportUrl('csv')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-xs hover:bg-slate-50"
                        >
                            <Download class="h-4 w-4" />
                            Export CSV
                        </a>
                        <button
                            v-if="can.import"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-xs hover:bg-slate-50"
                            @click="isImportModalOpen = true"
                        >
                            <Upload class="h-4 w-4" />
                            Import
                        </button>
                        <button
                            v-if="can.create"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs hover:bg-blue-700"
                            @click="openCreateModal"
                        >
                            <Plus class="h-4 w-4" />
                            Add Stock Status
                        </button>
                    </div>
                </template>
            </PageHeader>

            <!-- Summary Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <DashboardStatCard
                    label="Total Stock Statuses"
                    :value="summary.total"
                    delta="Configured status masters"
                    accent="blue"
                >
                    <template #icon>
                        <Layers class="h-5 w-5" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Active Statuses"
                    :value="summary.active"
                    delta="Selectable for transactions"
                    accent="emerald"
                >
                    <template #icon>
                        <CheckCircle2 class="h-5 w-5" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Inactive Statuses"
                    :value="summary.inactive"
                    delta="Blocked from new transactions"
                    accent="slate"
                >
                    <template #icon>
                        <PauseCircle class="h-5 w-5" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Inspection Required"
                    :value="summary.inspection_required"
                    delta="Require QC verification"
                    accent="amber"
                >
                    <template #icon>
                        <ShieldCheck class="h-5 w-5" />
                    </template>
                </DashboardStatCard>
            </div>

            <!-- Filters -->
            <StockStatusFilters
                v-model:search="search"
                v-model:status="status"
                v-model:per-page="perPage"
                :has-active-filters="hasActiveFilters"
                @reset="handleReset"
            />

            <!-- Bulk Actions Bar -->
            <div
                v-if="selectedIds.length > 0"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm"
            >
                <span class="font-medium text-blue-900">
                    {{ selectedIds.length }} stock status(es) selected
                </span>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="canToggleStatus"
                        type="button"
                        class="rounded-lg border border-emerald-300 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-50"
                        :disabled="isBulkProcessing"
                        @click="handleBulk('activate')"
                    >
                        {{
                            isBulkProcessing && activeBulkAction === 'activate'
                                ? 'Activating...'
                                : 'Activate'
                        }}
                    </button>
                    <button
                        v-if="canToggleStatus"
                        type="button"
                        class="rounded-lg border border-amber-300 bg-white px-3 py-1.5 text-xs font-semibold text-amber-700 hover:bg-amber-50 disabled:opacity-50"
                        :disabled="isBulkProcessing"
                        @click="handleBulk('deactivate')"
                    >
                        {{
                            isBulkProcessing && activeBulkAction === 'deactivate'
                                ? 'Deactivating...'
                                : 'Deactivate'
                        }}
                    </button>
                    <button
                        v-if="canDelete"
                        type="button"
                        class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-50"
                        :disabled="isBulkProcessing"
                        @click="handleBulk('delete')"
                    >
                        {{
                            isBulkProcessing && activeBulkAction === 'delete'
                                ? 'Deleting...'
                                : 'Delete'
                        }}
                    </button>
                </div>
            </div>

            <!-- Table -->
            <StockStatusTable
                v-model:selected-ids="selectedIds"
                :stock-statuses="stockStatuses"
                :sort="sort"
                :direction="direction"
                :processing-id="processingId"
                :is-loading="isLoading"
                :can-update="canUpdate"
                :can-toggle-status="canToggleStatus"
                @sort="handleSort"
                @edit="openEditModal"
                @toggle-status="handleToggleStatus"
                @paginate="handlePaginate"
            />
        </div>

        <StockStatusFormModal
            :open="isFormModalOpen"
            :mode="formModalMode"
            :stock-status="editingStockStatus"
            :next-code-preview="nextCodePreview"
            @close="isFormModalOpen = false"
            @saved="reloadList"
        />

        <StockStatusImportModal
            :open="isImportModalOpen"
            @close="isImportModalOpen = false"
            @imported="reloadList"
        />
    </AppLayout>
</template>
