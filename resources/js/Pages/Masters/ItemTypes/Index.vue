<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Download,
    Factory,
    Layers,
    PackageCheck,
    Plus,
    Upload,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import ItemTypeFilters from '@/Components/ItemTypes/ItemTypeFilters.vue';
import ItemTypeFormModal from '@/Components/ItemTypes/ItemTypeFormModal.vue';
import ItemTypeImportModal from '@/Components/ItemTypes/ItemTypeImportModal.vue';
import ItemTypeTable from '@/Components/ItemTypes/ItemTypeTable.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    confirmAction,
    showErrorToast,
    showSuccessToast,
    showWarningToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type {
    ItemTypeBulkAction,
    ItemTypeFiltersState,
    ItemTypeRecord,
    ItemTypeSummary,
    PaginatedItemTypes,
} from '@/types/item-types';
import type { BreadcrumbItem } from '@/types/navigation';

interface Props {
    itemTypes: PaginatedItemTypes;
    filters: ItemTypeFiltersState;
    summary: ItemTypeSummary;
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
    { label: 'Item Type Master' },
];

const search = ref(props.filters.search);
const status = ref(props.filters.status);
const maintainStock = ref(props.filters.maintain_stock);
const sort = ref(props.filters.sort);
const direction = ref<'asc' | 'desc'>(props.filters.direction);
const perPage = ref(props.filters.per_page);

const isLoading = ref(false);
const processingId = ref<number | null>(null);
const isBulkProcessing = ref(false);
const activeBulkAction = ref<ItemTypeBulkAction | null>(null);
const selectedIds = ref<number[]>([]);
const isImportModalOpen = ref(false);
const isFormModalOpen = ref(false);
const formModalMode = ref<'create' | 'edit'>('create');
const editingItemType = ref<ItemTypeRecord | undefined>(undefined);

function openCreateModal(): void {
    formModalMode.value = 'create';
    editingItemType.value = undefined;
    isFormModalOpen.value = true;
}

function openEditModal(record: ItemTypeRecord): void {
    formModalMode.value = 'edit';
    editingItemType.value = record;
    isFormModalOpen.value = true;
}

const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canUpdate = computed(() =>
    permissions.value.includes('item_types.update')
);
const canToggleStatus = computed(() =>
    permissions.value.includes('item_types.toggle_status')
);
const canDelete = computed(() =>
    permissions.value.includes('item_types.delete')
);

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        status.value !== '' ||
        maintainStock.value !== ''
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
    if (maintainStock.value) params.maintain_stock = maintainStock.value;
    return params;
}

function reloadList(): void {
    isLoading.value = true;
    router.get(routes.itemTypes, buildQueryParams(), {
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

watch([status, maintainStock, perPage], () => {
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
    maintainStock.value = '';
    sort.value = 'display_order';
    direction.value = 'asc';
    perPage.value = 15;
    selectedIds.value = [];
    reloadList();
}

function handlePaginate(url: string): void {
    isLoading.value = true;
    router.get(
        url,
        {},
        {
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                isLoading.value = false;
            },
        }
    );
}

async function handleToggleStatus(record: ItemTypeRecord): Promise<void> {
    const nextStatus = record.status === 'active' ? 'inactive' : 'active';
    const ok = await confirmAction({
        title: `${nextStatus === 'active' ? 'Activate' : 'Deactivate'} Item Type?`,
        text: `Change status of "${record.item_type_name}" (${record.item_type_code}) to ${nextStatus}?`,
        confirmButtonText: nextStatus === 'active' ? 'Activate' : 'Deactivate',
        tone: nextStatus === 'active' ? 'primary' : 'warning',
    });
    if (!ok) return;

    processingId.value = record.id;
    router.patch(
        routes.itemTypeToggleStatus(record.id),
        { status: nextStatus },
        {
            preserveScroll: true,
            onSuccess: () => showSuccessToast('Item type status updated.'),
            onError: (e) =>
                showErrorToast(Object.values(e)[0] ?? 'Status update failed.'),
            onFinish: () => {
                processingId.value = null;
            },
        }
    );
}

async function handleBulk(action: ItemTypeBulkAction): Promise<void> {
    if (selectedIds.value.length === 0) return;

    const actionLabels: Record<ItemTypeBulkAction, string> = {
        activate: 'Activate',
        deactivate: 'Deactivate',
        delete: 'Delete',
    };

    const ok = await confirmAction({
        title: `${actionLabels[action]} Selected Item Types?`,
        text: `Apply "${actionLabels[action]}" to ${selectedIds.value.length} selected item type(s)?`,
        confirmButtonText: actionLabels[action],
        tone:
            action === 'delete'
                ? 'danger'
                : action === 'deactivate'
                  ? 'warning'
                  : 'primary',
    });
    if (!ok) return;

    isBulkProcessing.value = true;
    activeBulkAction.value = action;
    router.post(
        routes.itemTypesBulk,
        {
            action,
            ids: selectedIds.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                const flash = page.props.flash as {
                    success?: string;
                    warning?: string;
                };
                if (flash?.warning) {
                    showWarningToast(flash.warning);
                } else {
                    showSuccessToast(flash?.success ?? 'Bulk action completed.');
                }
                selectedIds.value = [];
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

function buildExportUrl(format: 'xlsx' | 'csv'): string {
    const params = new URLSearchParams({ format });
    if (search.value.trim()) params.set('search', search.value.trim());
    if (status.value) params.set('status', status.value);
    if (maintainStock.value) params.set('maintain_stock', maintainStock.value);
    if (sort.value) params.set('sort', sort.value);
    if (direction.value) params.set('direction', direction.value);
    return `${routes.itemTypesExport}?${params.toString()}`;
}
</script>

<template>
    <AppLayout title="Item Type Master" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Item Type Master"
                description="Classify items by inventory behavior, procurement, production, and dispatch rules."
            >
                <template #actions>
                    <a
                        v-if="can.export"
                        :href="buildExportUrl('xlsx')"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <Download class="h-4 w-4" />
                        Export XLSX
                    </a>
                    <a
                        v-if="can.export"
                        :href="buildExportUrl('csv')"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <Download class="h-4 w-4" />
                        Export CSV
                    </a>
                    <button
                        v-if="can.import"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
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
                        Add Item Type
                    </button>
                </template>
            </PageHeader>

            <!-- 4 Summary Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <DashboardStatCard
                    label="Total Item Types"
                    :value="summary.total"
                    delta="Configured classifications"
                    accent="blue"
                >
                    <template #icon>
                        <Layers class="h-5 w-5" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Active Item Types"
                    :value="summary.active"
                    :delta="`${summary.inactive} inactive`"
                    accent="emerald"
                >
                    <template #icon>
                        <CheckCircle2 class="h-5 w-5" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Stock-Maintained Types"
                    :value="summary.stock_maintained"
                    delta="Track inventory balances"
                    accent="indigo"
                >
                    <template #icon>
                        <PackageCheck class="h-5 w-5" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Production-Enabled Types"
                    :value="summary.production_enabled"
                    delta="Manufacturing enabled"
                    accent="amber"
                >
                    <template #icon>
                        <Factory class="h-5 w-5" />
                    </template>
                </DashboardStatCard>
            </div>

            <!-- Filters -->
            <ItemTypeFilters
                v-model:search="search"
                v-model:status="status"
                v-model:maintain-stock="maintainStock"
                v-model:per-page="perPage"
                :has-active-filters="hasActiveFilters"
                @reset="handleReset"
            />

            <!-- Bulk Actions Bar -->
            <div
                v-if="selectedIds.length > 0"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-xs"
            >
                <span class="font-semibold text-blue-900">
                    {{ selectedIds.length }} item type(s) selected
                </span>
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-if="canToggleStatus"
                        type="button"
                        class="rounded-lg border border-emerald-300 bg-white px-3 py-1.5 font-semibold text-emerald-700 hover:bg-emerald-50 disabled:opacity-50"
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
                        class="rounded-lg border border-amber-300 bg-white px-3 py-1.5 font-semibold text-amber-700 hover:bg-amber-50 disabled:opacity-50"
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
                        class="rounded-lg border border-rose-300 bg-white px-3 py-1.5 font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-50"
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
            <ItemTypeTable
                v-model:selected-ids="selectedIds"
                :item-types="itemTypes"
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

        <ItemTypeFormModal
            :open="isFormModalOpen"
            :mode="formModalMode"
            :item-type="editingItemType"
            :next-code-preview="nextCodePreview"
            @close="isFormModalOpen = false"
            @saved="reloadList"
        />

        <ItemTypeImportModal
            :open="isImportModalOpen"
            @close="isImportModalOpen = false"
            @imported="reloadList"
        />
    </AppLayout>
</template>
