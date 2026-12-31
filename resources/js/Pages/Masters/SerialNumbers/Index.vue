<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Download,
    Plus,
    Trash2,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import PageHeader from '@/Components/PageHeader.vue';
import SerialNumberFilters from '@/Components/SerialNumbers/SerialNumberFilters.vue';
import SerialNumberTable from '@/Components/SerialNumbers/SerialNumberTable.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    confirmAction,
    showErrorToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    PaginatedSerialNumbers,
    SerialLifecycleStatusOption,
    SerialNumberBulkAction,
    SerialNumberFiltersState,
    SerialNumberRecord,
    SerialNumberSummary,
} from '@/types/serialNumbers';

interface Props {
    serialNumbers: PaginatedSerialNumbers;
    filters: SerialNumberFiltersState;
    summary: SerialNumberSummary;
    filterOptions: {
        items: Array<{ id: number; item_code: string; item_name: string }>;
        warehouses: Array<{ id: number; warehouse_code: string; warehouse_name: string }>;
        storageLocations: Array<{ id: number; warehouse_id: number; location_code: string; location_name: string }>;
        lifecycleStatuses: SerialLifecycleStatusOption[];
    };
    can: {
        create: boolean;
        export: boolean;
    };
}

const props = defineProps<Props>();
const page = usePage();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Serial Number Master' },
];

const search = ref(props.filters.search);
const itemId = ref(props.filters.item_id);
const warehouseId = ref(props.filters.warehouse_id);
const storageLocationId = ref(props.filters.storage_location_id);
const lifecycleStatus = ref(props.filters.lifecycle_status);
const sort = ref(props.filters.sort);
const direction = ref<'asc' | 'desc'>(props.filters.direction);
const perPage = ref(props.filters.per_page);

const isLoading = ref(false);
const processingId = ref<number | null>(null);
const isBulkProcessing = ref(false);
const selectedIds = ref<number[]>([]);

const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canUpdate = computed(() => permissions.value.includes('serial_numbers.update'));
const canDelete = computed(() => permissions.value.includes('serial_numbers.delete'));

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        itemId.value !== '' ||
        warehouseId.value !== '' ||
        storageLocationId.value !== '' ||
        lifecycleStatus.value !== '',
);

function buildQueryParams(): Record<string, string | number> {
    const params: Record<string, string | number> = {
        sort: sort.value,
        direction: direction.value,
        per_page: perPage.value,
    };
    if (search.value.trim() !== '') params.search = search.value.trim();
    if (itemId.value !== '') params.item_id = itemId.value;
    if (warehouseId.value !== '') params.warehouse_id = warehouseId.value;
    if (storageLocationId.value !== '') params.storage_location_id = storageLocationId.value;
    if (lifecycleStatus.value !== '') params.lifecycle_status = lifecycleStatus.value;

    return params;
}

let searchDebounce: ReturnType<typeof setTimeout> | null = null;
function applyFilters(immediate = false): void {
    if (searchDebounce) clearTimeout(searchDebounce);
    const run = () => {
        isLoading.value = true;
        router.get(routes.serialNumbers, buildQueryParams(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onFinish: () => {
                isLoading.value = false;
                selectedIds.value = [];
            },
        });
    };

    if (immediate) {
        run();
    } else {
        searchDebounce = setTimeout(run, 300);
    }
}

watch(search, () => applyFilters(false));
watch(
    [itemId, warehouseId, storageLocationId, lifecycleStatus, perPage],
    () => applyFilters(true),
);

function handleSort(field: string): void {
    if (sort.value === field) {
        direction.value = direction.value === 'asc' ? 'desc' : 'asc';
    } else {
        sort.value = field;
        direction.value = 'asc';
    }
    applyFilters(true);
}

function resetFilters(): void {
    search.value = '';
    itemId.value = '';
    warehouseId.value = '';
    storageLocationId.value = '';
    lifecycleStatus.value = '';
    sort.value = 'created_at';
    direction.value = 'desc';
    perPage.value = 15;
    applyFilters(true);
}

const exportUrl = computed(() => {
    const params = new URLSearchParams();
    Object.entries(buildQueryParams()).forEach(([k, v]) => params.set(k, String(v)));
    params.set('format', 'xlsx');
    return `${routes.serialNumbersExport}?${params.toString()}`;
});

async function handleDelete(serial: SerialNumberRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Delete Serial Number?',
        text: `Are you sure you want to permanently delete "${serial.serial_number}"?`,
        confirmButtonText: 'Delete',
        icon: 'warning',
    });
    if (!confirmed) return;

    processingId.value = serial.id;
    router.delete(routes.serialNumberDelete(serial.id), {
        preserveScroll: true,
        onFinish: () => {
            processingId.value = null;
        },
    });
}

async function handleBulkAction(action: SerialNumberBulkAction): Promise<void> {
    if (selectedIds.value.length === 0) return;

    const label = action.charAt(0).toUpperCase() + action.slice(1);
    const confirmed = await confirmAction({
        title: `${label} ${selectedIds.value.length} Serial Number(s)?`,
        text: `Proceed to ${action} the selected serial numbers?`,
        confirmButtonText: label,
        icon: action === 'delete' ? 'warning' : 'question',
    });
    if (!confirmed) return;

    isBulkProcessing.value = true;
    router.post(
        routes.serialNumbersBulk,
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
        },
    );
}
</script>

<template>
    <AppLayout title="Serial Number Master" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Serial Number Master"
                description="Track individual serialized units, lifecycle states, warehouse locations, purchase history, and warranty coverage."
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            v-if="can.export"
                            :href="exportUrl"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <Download class="h-4 w-4" aria-hidden="true" />
                            Export XLSX
                        </a>
                        <Link
                            v-if="can.create"
                            :href="routes.serialNumbersCreate"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-medium text-white shadow-sm hover:bg-blue-700"
                        >
                            <Plus class="h-4 w-4" aria-hidden="true" />
                            New Serial Number
                        </Link>
                    </div>
                </template>
            </PageHeader>

            <!-- Summary Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                <DashboardStatCard
                    label="Total Serial Numbers"
                    :value="summary.total"
                    accent="blue"
                />
                <DashboardStatCard
                    label="Available"
                    :value="summary.available"
                    accent="emerald"
                />
                <DashboardStatCard
                    label="Reserved"
                    :value="summary.reserved"
                    accent="amber"
                />
                <DashboardStatCard
                    label="In Production"
                    :value="summary.in_production"
                    accent="indigo"
                />
                <DashboardStatCard
                    label="Dispatched"
                    :value="summary.dispatched"
                    accent="slate"
                />
                <DashboardStatCard
                    label="Damaged"
                    :value="summary.damaged"
                    accent="rose"
                />
            </div>

            <!-- Filters -->
            <SerialNumberFilters
                v-model:search="search"
                v-model:item-id="itemId"
                v-model:warehouse-id="warehouseId"
                v-model:storage-location-id="storageLocationId"
                v-model:lifecycle-status="lifecycleStatus"
                v-model:per-page="perPage"
                :items="filterOptions.items"
                :warehouses="filterOptions.warehouses"
                :storage-locations="filterOptions.storageLocations"
                :lifecycle-statuses="filterOptions.lifecycleStatuses"
                :has-active-filters="hasActiveFilters"
                @reset="resetFilters"
            />

            <!-- Bulk Actions Bar -->
            <div
                v-if="selectedIds.length > 0"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-blue-200 bg-blue-50 px-4 py-2.5 text-xs"
            >
                <span class="font-medium text-blue-900">
                    {{ selectedIds.length }} serial number(s) selected
                </span>
                <div class="flex items-center gap-2">
                    <button
                        v-if="canDelete"
                        type="button"
                        :disabled="isBulkProcessing"
                        class="inline-flex items-center gap-1 rounded-md border border-red-300 bg-white px-2.5 py-1.5 font-medium text-red-700 hover:bg-red-50"
                        @click="handleBulkAction('delete')"
                    >
                        <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                        Delete
                    </button>
                </div>
            </div>

            <!-- Table -->
            <SerialNumberTable
                v-model:selected-ids="selectedIds"
                :serial-numbers="serialNumbers.data"
                :sort="sort"
                :direction="direction"
                :can-update="canUpdate"
                :can-delete="canDelete"
                :processing-id="processingId"
                :is-loading="isLoading"
                @sort="handleSort"
                @delete="handleDelete"
            />

            <!-- Pagination -->
            <div
                v-if="serialNumbers.meta.last_page > 1"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs text-slate-600 shadow-sm"
            >
                <div>
                    Showing {{ serialNumbers.meta.from ?? 0 }} to {{ serialNumbers.meta.to ?? 0 }} of
                    {{ serialNumbers.meta.total }} results
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    <template v-for="(link, idx) in serialNumbers.links" :key="idx">
                        <Link
                            v-if="link.url"
                            :href="link.url"
                            preserve-scroll
                            preserve-state
                            class="rounded-md border px-2.5 py-1.5 font-medium transition"
                            :class="
                                link.active
                                    ? 'border-blue-600 bg-blue-600 text-white'
                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                            "
                        >
                            <!-- eslint-disable-next-line vue/no-v-html -->
                            <span v-html="link.label" />
                        </Link>
                        <span
                            v-else
                            class="rounded-md border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-slate-400"
                            v-html="link.label"
                        />
                    </template>
                </div>
            </div>
        </div>

    </AppLayout>
</template>
