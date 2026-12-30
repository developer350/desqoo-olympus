<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Boxes,
    CheckCircle2,
    Download,
    Factory,
    Layers,
    Package,
    Plus,
    Power,
    QrCode,
    Trash2,
    Upload,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import ItemFilters from '@/Components/Items/ItemFilters.vue';
import ItemImportModal from '@/Components/Items/ItemImportModal.vue';
import ItemTable from '@/Components/Items/ItemTable.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    confirmAction,
    showErrorToast,
    showSuccessToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type {
    ItemBulkAction,
    ItemFiltersState,
    ItemRecord,
    ItemSummary,
    PaginatedItems,
} from '@/types/items';
import type { BreadcrumbItem } from '@/types/navigation';

interface Props {
    items: PaginatedItems;
    filters: ItemFiltersState;
    summary: ItemSummary;
    filterOptions: {
        categories: Array<{ id: number; category_code: string; category_name: string }>;
        itemTypes: Array<{ id: number; item_type_code: string; item_type_name: string }>;
        uoms: Array<{ id: number; unit_code: string; unit_name: string; unit_symbol: string }>;
    };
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
    { label: 'Item Master' },
];

const search = ref(props.filters.search);
const itemCategoryId = ref(props.filters.item_category_id);
const itemTypeId = ref(props.filters.item_type_id);
const stockUomId = ref(props.filters.stock_uom_id);
const status = ref(props.filters.status);
const trackBatchLot = ref(props.filters.track_batch_lot);
const trackSerialNumber = ref(props.filters.track_serial_number);
const stockAvailability = ref(props.filters.stock_availability);
const allowPurchase = ref(props.filters.allow_purchase);
const productionAllowed = ref(props.filters.production_allowed);
const sort = ref(props.filters.sort);
const direction = ref<'asc' | 'desc'>(props.filters.direction);
const perPage = ref(props.filters.per_page);

const isLoading = ref(false);
const processingId = ref<number | null>(null);
const isBulkProcessing = ref(false);
const selectedIds = ref<number[]>([]);
const isImportModalOpen = ref(false);

const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canUpdate = computed(() => permissions.value.includes('items.update'));
const canToggleStatus = computed(() =>
    permissions.value.includes('items.toggle_status')
);
const canDelete = computed(() => permissions.value.includes('items.delete'));

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        itemCategoryId.value !== '' ||
        itemTypeId.value !== '' ||
        stockUomId.value !== '' ||
        status.value !== '' ||
        trackBatchLot.value !== '' ||
        trackSerialNumber.value !== '' ||
        stockAvailability.value !== '' ||
        allowPurchase.value !== '' ||
        productionAllowed.value !== ''
);

function buildQueryParams(extra: Record<string, unknown> = {}): Record<string, unknown> {
    const params: Record<string, unknown> = {
        sort: sort.value,
        direction: direction.value,
        per_page: perPage.value,
        ...extra,
    };

    if (search.value.trim() !== '') params.search = search.value.trim();
    if (itemCategoryId.value !== '') params.item_category_id = itemCategoryId.value;
    if (itemTypeId.value !== '') params.item_type_id = itemTypeId.value;
    if (stockUomId.value !== '') params.stock_uom_id = stockUomId.value;
    if (status.value !== '') params.status = status.value;
    if (trackBatchLot.value !== '') params.track_batch_lot = trackBatchLot.value;
    if (trackSerialNumber.value !== '') params.track_serial_number = trackSerialNumber.value;
    if (stockAvailability.value !== '') params.stock_availability = stockAvailability.value;
    if (allowPurchase.value !== '') params.allow_purchase = allowPurchase.value;
    if (productionAllowed.value !== '') params.production_allowed = productionAllowed.value;

    return params;
}

let searchTimer: ReturnType<typeof setTimeout> | null = null;

function applyFilters(resetPage = true): void {
    isLoading.value = true;
    router.get(
        routes.items,
        buildQueryParams(resetPage ? { page: 1 } : {}) as Record<string, string | number>,
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => {
                isLoading.value = false;
            },
        }
    );
}

watch(search, () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => applyFilters(true), 300);
});

watch(
    [
        itemCategoryId,
        itemTypeId,
        stockUomId,
        status,
        trackBatchLot,
        trackSerialNumber,
        stockAvailability,
        allowPurchase,
        productionAllowed,
    ],
    () => applyFilters(true)
);

function clearFilters(): void {
    search.value = '';
    itemCategoryId.value = '';
    itemTypeId.value = '';
    stockUomId.value = '';
    status.value = '';
    trackBatchLot.value = '';
    trackSerialNumber.value = '';
    stockAvailability.value = '';
    allowPurchase.value = '';
    productionAllowed.value = '';
}

function handleSort(column: string): void {
    if (sort.value === column) {
        direction.value = direction.value === 'asc' ? 'desc' : 'asc';
    } else {
        sort.value = column;
        direction.value = 'asc';
    }
    applyFilters(true);
}

function handlePage(url: string | null): void {
    if (!url) return;
    isLoading.value = true;
    router.visit(url, {
        preserveState: true,
        preserveScroll: true,
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

function handlePerPage(value: number): void {
    perPage.value = value;
    applyFilters(true);
}

async function handleToggleStatus(record: ItemRecord): Promise<void> {
    const nextStatus = record.status === 'active' ? 'inactive' : 'active';
    const verb = nextStatus === 'active' ? 'Activate' : 'Deactivate';

    const confirmed = await confirmAction({
        title: `${verb} Item?`,
        text:
            nextStatus === 'inactive'
                ? `Deactivating "${record.item_name}" (${record.item_code}) will prevent it from being selected in new transactions.`
                : `Activate "${record.item_name}" (${record.item_code})?`,
        confirmButtonText: verb,
        icon: nextStatus === 'inactive' ? 'warning' : 'question',
    });

    if (!confirmed) return;

    processingId.value = record.id;
    router.patch(
        routes.itemToggleStatus(record.id),
        { status: nextStatus },
        {
            preserveScroll: true,
            onSuccess: () => showSuccessToast(`Item ${verb.toLowerCase()}d.`),
            onError: () => showErrorToast('Failed to update item status.'),
            onFinish: () => {
                processingId.value = null;
            },
        }
    );
}

async function handleDelete(record: ItemRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Delete Item?',
        text: `Are you sure you want to delete "${record.item_name}" (${record.item_code})? Items linked to stock or transactions cannot be deleted.`,
        confirmButtonText: 'Delete',
        icon: 'warning',
    });

    if (!confirmed) return;

    processingId.value = record.id;
    router.delete(routes.itemDelete(record.id), {
        preserveScroll: true,
        onError: () => showErrorToast('Unable to delete item.'),
        onFinish: () => {
            processingId.value = null;
        },
    });
}

async function handleBulk(action: ItemBulkAction): Promise<void> {
    if (selectedIds.value.length === 0) return;

    const confirmed = await confirmAction({
        title: `Bulk ${action}?`,
        text: `Apply "${action}" to ${selectedIds.value.length} selected item(s)?`,
        confirmButtonText: 'Confirm',
        icon: action === 'delete' ? 'warning' : 'question',
    });

    if (!confirmed) return;

    isBulkProcessing.value = true;
    router.post(
        routes.itemsBulk,
        { action, ids: selectedIds.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedIds.value = [];
            },
            onError: () => showErrorToast('Bulk action failed.'),
            onFinish: () => {
                isBulkProcessing.value = false;
            },
        }
    );
}

function exportUrl(format: 'xlsx' | 'csv'): string {
    const params = new URLSearchParams();
    params.set('format', format);
    const query = buildQueryParams();
    for (const [k, v] of Object.entries(query)) {
        if (v !== '' && v !== null && v !== undefined) {
            params.set(k, String(v));
        }
    }
    return `${routes.itemsExport}?${params.toString()}`;
}
</script>

<template>
    <AppLayout title="Item Master" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Item Master"
                description="Central register for raw materials, components, consumables, semi-finished goods, finished goods, spare parts, and packing materials."
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <div v-if="can.export" class="inline-flex rounded-lg border border-slate-300 bg-white shadow-xs">
                            <a
                                :href="exportUrl('xlsx')"
                                class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            >
                                <Download class="h-4 w-4" aria-hidden="true" />
                                Export XLSX
                            </a>
                            <a
                                :href="exportUrl('csv')"
                                class="border-l border-slate-300 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            >
                                CSV
                            </a>
                        </div>

                        <button
                            v-if="can.import"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 shadow-xs hover:bg-slate-50"
                            @click="isImportModalOpen = true"
                        >
                            <Upload class="h-4 w-4" aria-hidden="true" />
                            Import
                        </button>

                        <Link
                            v-if="can.create"
                            :href="routes.itemsCreate"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white shadow-xs hover:bg-blue-700"
                        >
                            <Plus class="h-4 w-4" aria-hidden="true" />
                            Add Item
                        </Link>
                    </div>
                </template>
            </PageHeader>

            <!-- 6 Summary Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                <DashboardStatCard
                    label="Total Items"
                    :value="summary.total"
                    accent="blue"
                >
                    <template #icon>
                        <Package class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Active Items"
                    :value="summary.active"
                    accent="emerald"
                >
                    <template #icon>
                        <CheckCircle2 class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Raw Materials"
                    :value="summary.raw_materials"
                    accent="indigo"
                >
                    <template #icon>
                        <Layers class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Components"
                    :value="summary.components"
                    accent="amber"
                >
                    <template #icon>
                        <Boxes class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Finished Goods"
                    :value="summary.finished_goods"
                    accent="emerald"
                >
                    <template #icon>
                        <Factory class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
                <DashboardStatCard
                    label="Batch Tracked"
                    :value="summary.batch_tracked"
                    accent="slate"
                >
                    <template #icon>
                        <QrCode class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
            </div>

            <!-- Filters -->
            <ItemFilters
                v-model:search="search"
                v-model:item-category-id="itemCategoryId"
                v-model:item-type-id="itemTypeId"
                v-model:stock-uom-id="stockUomId"
                v-model:status="status"
                v-model:track-batch-lot="trackBatchLot"
                v-model:track-serial-number="trackSerialNumber"
                v-model:stock-availability="stockAvailability"
                v-model:allow-purchase="allowPurchase"
                v-model:production-allowed="productionAllowed"
                :has-active-filters="hasActiveFilters"
                :categories="filterOptions.categories"
                :item-types="filterOptions.itemTypes"
                :uoms="filterOptions.uoms"
                @clear="clearFilters"
            />

            <!-- Bulk Actions Bar -->
            <div
                v-if="selectedIds.length > 0"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3"
            >
                <span class="text-xs font-semibold text-blue-900">
                    {{ selectedIds.length }} item(s) selected
                </span>
                <div class="flex items-center gap-2">
                    <button
                        v-if="canToggleStatus"
                        type="button"
                        :disabled="isBulkProcessing"
                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
                        @click="handleBulk('activate')"
                    >
                        <Power class="h-3.5 w-3.5" aria-hidden="true" />
                        Activate
                    </button>
                    <button
                        v-if="canToggleStatus"
                        type="button"
                        :disabled="isBulkProcessing"
                        class="inline-flex items-center gap-1 rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-amber-700 disabled:opacity-50"
                        @click="handleBulk('deactivate')"
                    >
                        <Power class="h-3.5 w-3.5" aria-hidden="true" />
                        Deactivate
                    </button>
                    <button
                        v-if="canDelete"
                        type="button"
                        :disabled="isBulkProcessing"
                        class="inline-flex items-center gap-1 rounded-lg bg-red-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-red-700 disabled:opacity-50"
                        @click="handleBulk('delete')"
                    >
                        <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                        Delete
                    </button>
                </div>
            </div>

            <!-- Table -->
            <ItemTable
                v-model:selected-ids="selectedIds"
                :items="items"
                :sort="sort"
                :direction="direction"
                :per-page="perPage"
                :is-loading="isLoading"
                :processing-id="processingId"
                :can-update="canUpdate"
                :can-toggle-status="canToggleStatus"
                :can-delete="canDelete"
                @sort="handleSort"
                @page="handlePage"
                @per-page="handlePerPage"
                @toggle-status="handleToggleStatus"
                @delete="handleDelete"
            />
        </div>

        <ItemImportModal
            :open="isImportModalOpen"
            @close="isImportModalOpen = false"
            @imported="applyFilters(false)"
        />
    </AppLayout>
</template>
