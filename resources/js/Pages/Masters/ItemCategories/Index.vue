<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import {
    CheckCircle2,
    Download,
    Layers,
    PauseCircle,
    Plus,
    Upload,
} from 'lucide-vue-next';
import DashboardStatCard from '@/Components/DashboardStatCard.vue';
import CategoryDetailDrawer from '@/Components/ItemCategories/CategoryDetailDrawer.vue';
import CategoryFilters from '@/Components/ItemCategories/CategoryFilters.vue';
import CategoryFormModal from '@/Components/ItemCategories/CategoryFormModal.vue';
import CategoryImportModal from '@/Components/ItemCategories/CategoryImportModal.vue';
import CategoryTable from '@/Components/ItemCategories/CategoryTable.vue';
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
    ItemCategoryBulkAction,
    ItemCategoryFiltersState,
    ItemCategoryRecord,
    ItemCategorySummary,
    ItemTypeOption,
    PaginatedItemCategories,
    ParentCategoryOption,
    UnitOption,
} from '@/types/item-categories';
import type { BreadcrumbItem } from '@/types/navigation';

interface Props {
    categories: PaginatedItemCategories;
    filters: ItemCategoryFiltersState;
    summary: ItemCategorySummary;
    itemTypes: ItemTypeOption[];
    parentOptions: ParentCategoryOption[];
    unitOptions: UnitOption[];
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
    { label: 'Item Category Master' },
];

const search = ref(props.filters.search);
const defaultItemType = ref(props.filters.default_item_type);
const status = ref(props.filters.status);
const sort = ref(props.filters.sort);
const direction = ref(props.filters.direction);
const perPage = ref(props.filters.per_page);
const isLoading = ref(false);
const processingId = ref<number | null>(null);
const isBulkProcessing = ref(false);
const activeBulkAction = ref<ItemCategoryBulkAction | null>(null);
const selectedIds = ref<number[]>([]);
const selectedCategory = ref<ItemCategoryRecord | null>(null);
const isImportModalOpen = ref(false);
const isFormModalOpen = ref(false);
const formModalMode = ref<'create' | 'edit'>('create');
const editingCategory = ref<ItemCategoryRecord | undefined>(undefined);

const permissions = computed(() => page.props.auth.user?.permissions ?? []);
const canBulkToggleStatus = computed(() =>
    permissions.value.includes('item_categories.toggle_status')
);
const canBulkDelete = computed(() =>
    permissions.value.includes('item_categories.delete')
);

const currentPageIds = computed(() =>
    props.categories.data.map((cat) => cat.id)
);

const allSelected = computed(
    () =>
        currentPageIds.value.length > 0 &&
        currentPageIds.value.every((id) => selectedIds.value.includes(id))
);

const someSelected = computed(() =>
    currentPageIds.value.some((id) => selectedIds.value.includes(id))
);

watch(
    () => props.categories.data,
    () => {
        selectedIds.value = [];
    }
);

let searchTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => props.filters,
    (next) => {
        search.value = next.search;
        defaultItemType.value = next.default_item_type;
        status.value = next.status;
        sort.value = next.sort;
        direction.value = next.direction;
        perPage.value = next.per_page;
    },
    { deep: true }
);

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) {
            showSuccessToast(flash.success);
        } else if (flash?.warning) {
            showWarningToast(flash.warning);
        } else if (flash?.error) {
            showErrorToast(flash.error);
        }
    },
    { deep: true, immediate: true }
);

const hasActiveFilters = computed(
    () =>
        search.value.trim() !== '' ||
        defaultItemType.value !== '' ||
        status.value !== 'all'
);

function buildQueryParams(pageNumber?: number): Record<string, string | number> {
    const params: Record<string, string | number> = {
        sort: sort.value,
        direction: direction.value,
        per_page: perPage.value,
    };

    if (search.value.trim() !== '') {
        params.search = search.value.trim();
    }
    if (defaultItemType.value !== '') {
        params.default_item_type = defaultItemType.value;
    }
    if (status.value !== 'all') {
        params.status = status.value;
    }
    if (pageNumber && pageNumber > 1) {
        params.page = pageNumber;
    }

    return params;
}

function applyFilters(pageNumber = 1): void {
    isLoading.value = true;
    router.get(routes.itemCategories, buildQueryParams(pageNumber), {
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
    if (searchTimer) {
        clearTimeout(searchTimer);
    }
    searchTimer = setTimeout(() => applyFilters(1), 300);
}

function onItemTypeUpdate(val: string): void {
    defaultItemType.value = val;
    applyFilters(1);
}

function onStatusUpdate(val: string): void {
    status.value = val;
    applyFilters(1);
}

function onPerPageUpdate(val: number): void {
    perPage.value = val;
    applyFilters(1);
}

function onSort(column: string): void {
    if (sort.value === column) {
        direction.value = direction.value === 'asc' ? 'desc' : 'asc';
    } else {
        sort.value = column;
        direction.value = 'asc';
    }
    applyFilters(1);
}

function resetFilters(): void {
    search.value = '';
    defaultItemType.value = '';
    status.value = 'all';
    applyFilters(1);
}

function exportUrl(format: 'xlsx' | 'csv'): string {
    const params = new URLSearchParams();
    params.set('format', format);
    if (search.value.trim() !== '') {
        params.set('search', search.value.trim());
    }
    if (defaultItemType.value !== '') {
        params.set('default_item_type', defaultItemType.value);
    }
    if (status.value !== 'all') {
        params.set('status', status.value);
    }

    return `${routes.itemCategoriesExport}?${params.toString()}`;
}

function openCreateModal(): void {
    formModalMode.value = 'create';
    editingCategory.value = undefined;
    isFormModalOpen.value = true;
}

function openEdit(category: ItemCategoryRecord): void {
    selectedCategory.value = null;
    formModalMode.value = 'edit';
    editingCategory.value = category;
    isFormModalOpen.value = true;
}

function closeFormModal(): void {
    isFormModalOpen.value = false;
    editingCategory.value = undefined;
}

async function handleToggleStatus(category: ItemCategoryRecord): Promise<void> {
    const nextStatus = category.status === 'active' ? 'inactive' : 'active';
    const verb = nextStatus === 'active' ? 'Activate' : 'Deactivate';

    const confirmed = await confirmAction({
        title: `${verb} Category?`,
        text: `Are you sure you want to ${verb.toLowerCase()} "${category.category_name}" (${category.category_code})?`,
        confirmButtonText: verb,
        tone: nextStatus === 'active' ? 'primary' : 'warning',
    });

    if (!confirmed) {
        return;
    }

    processingId.value = category.id;
    router.patch(
        routes.itemCategoryToggleStatus(category.id),
        { status: nextStatus },
        {
            preserveScroll: true,
            onFinish: () => {
                processingId.value = null;
            },
        }
    );
}

async function handleDelete(category: ItemCategoryRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Delete Category?',
        text: `Are you sure you want to delete "${category.category_name}" (${category.category_code})?`,
        confirmButtonText: 'Delete',
        icon: 'warning',
        tone: 'danger',
    });

    if (!confirmed) {
        return;
    }

    processingId.value = category.id;
    router.delete(routes.itemCategoryDelete(category.id), {
        preserveScroll: true,
        onFinish: () => {
            processingId.value = null;
        },
    });
}

function toggleSelectAll(): void {
    if (allSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = [...currentPageIds.value];
    }
}

function toggleRowSelection(id: number): void {
    if (selectedIds.value.includes(id)) {
        selectedIds.value = selectedIds.value.filter((item) => item !== id);
    } else {
        selectedIds.value = [...selectedIds.value, id];
    }
}

function clearSelection(): void {
    selectedIds.value = [];
}

async function handleBulkAction(action: ItemCategoryBulkAction): Promise<void> {
    if (selectedIds.value.length === 0 || isBulkProcessing.value) {
        return;
    }

    const count = selectedIds.value.length;
    const noun = count === 1 ? 'category' : 'categories';

    const config: Record<
        ItemCategoryBulkAction,
        { title: string; text: string; confirmButtonText: string; tone: 'primary' | 'warning' | 'danger' }
    > = {
        activate: {
            title: `Activate ${count} ${noun}?`,
            text: `Selected inactive ${noun} will be marked as active.`,
            confirmButtonText: 'Activate Selected',
            tone: 'primary',
        },
        deactivate: {
            title: `Deactivate ${count} ${noun}?`,
            text: `Selected active ${noun} will be marked as inactive.`,
            confirmButtonText: 'Deactivate Selected',
            tone: 'warning',
        },
        delete: {
            title: `Delete ${count} ${noun}?`,
            text: `Selected ${noun} without dependencies will be deleted. Any with dependencies will be skipped.`,
            confirmButtonText: 'Delete Selected',
            tone: 'danger',
        },
    };

    const confirmed = await confirmAction({
        ...config[action],
        icon: 'warning',
    });

    if (!confirmed) {
        return;
    }

    isBulkProcessing.value = true;
    activeBulkAction.value = action;

    router.post(
        routes.itemCategoriesBulk,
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
</script>

<template>
    <AppLayout
        title="Item Category Master"
        :breadcrumbs="breadcrumbs"
    >
        <div class="space-y-6">
            <PageHeader
                title="Item Category Master"
                subtitle="Organize inventory items into categories and default tracking policies."
                badge="MAST-001"
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            v-if="can.export"
                            :href="exportUrl('xlsx')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-xs transition-colors hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            Export Excel
                        </a>
                        <a
                            v-if="can.export"
                            :href="exportUrl('csv')"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-xs transition-colors hover:bg-slate-50"
                        >
                            <Download class="h-3.5 w-3.5" aria-hidden="true" />
                            Export CSV
                        </a>
                        <button
                            v-if="can.import"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-xs transition-colors hover:bg-slate-50"
                            @click="isImportModalOpen = true"
                        >
                            <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                            Import Categories
                        </button>
                        <button
                            v-if="can.create"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white shadow-xs transition-colors hover:bg-blue-800"
                            @click="openCreateModal"
                        >
                            <Plus class="h-4 w-4" aria-hidden="true" />
                            Add New Category
                        </button>
                    </div>
                </template>
            </PageHeader>

            <!-- Summary Cards -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <DashboardStatCard
                    label="Total Categories"
                    :value="summary.total"
                    accent="blue"
                >
                    <template #icon>
                        <Layers class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>

                <DashboardStatCard
                    label="Active Categories"
                    :value="summary.active"
                    accent="emerald"
                >
                    <template #icon>
                        <CheckCircle2 class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>

                <DashboardStatCard
                    label="Inactive Categories"
                    :value="summary.inactive"
                    accent="amber"
                >
                    <template #icon>
                        <PauseCircle class="h-5 w-5" aria-hidden="true" />
                    </template>
                </DashboardStatCard>
            </div>

            <!-- Filters -->
            <CategoryFilters
                :search="search"
                :default-item-type="defaultItemType"
                :status="status"
                :per-page="perPage"
                :has-active-filters="hasActiveFilters"
                :item-types="itemTypes"
                @update:search="onSearchUpdate"
                @update:default-item-type="onItemTypeUpdate"
                @update:status="onStatusUpdate"
                @update:per-page="onPerPageUpdate"
                @reset="resetFilters"
            />

            <!-- Table View -->
            <CategoryTable
                :categories="categories"
                :sort="sort"
                :direction="direction"
                :is-loading="isLoading"
                :processing-id="processingId"
                :is-bulk-processing="isBulkProcessing"
                :active-bulk-action="activeBulkAction"
                :selected-ids="selectedIds"
                :all-selected="allSelected"
                :some-selected="someSelected"
                :can-toggle-status="canBulkToggleStatus"
                :can-delete="canBulkDelete"
                @sort="onSort"
                @page="applyFilters"
                @view="selectedCategory = $event"
                @edit="openEdit"
                @toggle-status="handleToggleStatus"
                @delete="handleDelete"
                @toggle-select-all="toggleSelectAll"
                @toggle-select-row="toggleRowSelection"
                @clear-selection="clearSelection"
                @bulk-action="handleBulkAction"
            />
        </div>

        <CategoryDetailDrawer
            :category="selectedCategory"
            @close="selectedCategory = null"
            @edit="openEdit"
        />

        <CategoryFormModal
            :open="isFormModalOpen"
            :mode="formModalMode"
            :category="editingCategory"
            :next-code-preview="nextCodePreview"
            :parent-options="parentOptions"
            :item-types="itemTypes"
            :unit-options="unitOptions"
            @close="closeFormModal"
        />

        <CategoryImportModal
            :open="isImportModalOpen"
            @close="isImportModalOpen = false"
            @imported="applyFilters(1)"
        />
    </AppLayout>
</template>
