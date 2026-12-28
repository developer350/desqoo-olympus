<script setup lang="ts">
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Edit3,
    Eye,
    FolderTree,
    Loader2,
    PauseCircle,
    Power,
    Trash2,
    X,
} from 'lucide-vue-next';
import CategoryStatusBadge from '@/Components/ItemCategories/CategoryStatusBadge.vue';
import type {
    ItemCategoryBulkAction,
    ItemCategoryRecord,
    PaginatedItemCategories,
} from '@/types/item-categories';

interface Props {
    categories: PaginatedItemCategories;
    sort: string;
    direction: string;
    isLoading?: boolean;
    processingId?: number | null;
    isBulkProcessing?: boolean;
    activeBulkAction?: ItemCategoryBulkAction | null;
    selectedIds?: number[];
    allSelected?: boolean;
    someSelected?: boolean;
    canToggleStatus?: boolean;
    canDelete?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    isLoading: false,
    processingId: null,
    isBulkProcessing: false,
    activeBulkAction: null,
    selectedIds: () => [],
    allSelected: false,
    someSelected: false,
    canToggleStatus: false,
    canDelete: false,
});

const emit = defineEmits<{
    sort: [column: string];
    page: [page: number];
    view: [category: ItemCategoryRecord];
    edit: [category: ItemCategoryRecord];
    toggleStatus: [category: ItemCategoryRecord];
    delete: [category: ItemCategoryRecord];
    'toggle-select-all': [];
    'toggle-select-row': [id: number];
    'clear-selection': [];
    'bulk-action': [action: ItemCategoryBulkAction];
}>();

const showSelectionColumn = () => props.canToggleStatus || props.canDelete;

const tableColumns: Array<{
    key: string;
    label: string;
    sortable: boolean;
    alignRight?: boolean;
}> = [
    { key: 'category_code', label: 'Category Code', sortable: true },
    { key: 'category_name', label: 'Category Name', sortable: true },
    { key: 'default_item_type', label: 'Default Item Type', sortable: true },
    { key: 'items_count', label: 'Item Count', sortable: false, alignRight: true },
    { key: 'status', label: 'Status', sortable: true },
    { key: 'created_at', label: 'Created Date', sortable: true },
];

function isRowSelected(id: number): boolean {
    return props.selectedIds.includes(id);
}

function sortIcon(column: string) {
    if (props.sort !== column) {
        return ArrowUpDown;
    }

    return props.direction === 'asc' ? ArrowUp : ArrowDown;
}

function ariaSort(column: string): 'ascending' | 'descending' | 'none' {
    if (props.sort !== column) {
        return 'none';
    }

    return props.direction === 'asc' ? 'ascending' : 'descending';
}

function cleanPaginationLabel(label: string): string {
    return label
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/<[^>]*>/g, '')
        .trim();
}

function pageNumberFromUrl(url: string | null, fallbackLabel: string): number {
    if (url) {
        try {
            const parsed = new URL(url, window.location.origin);
            const p = Number(parsed.searchParams.get('page'));
            if (Number.isFinite(p) && p >= 1) {
                return p;
            }
        } catch {
            // Fall through to label parsing
        }
    }

    const num = Number(cleanPaginationLabel(fallbackLabel));
    return Number.isFinite(num) && num >= 1 ? num : 1;
}
</script>

<template>
    <div
        class="relative overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs"
        :aria-busy="isLoading || isBulkProcessing"
    >
        <!-- Loading Bar -->
        <div
            v-if="isLoading || isBulkProcessing"
            class="absolute inset-x-0 top-0 z-10 h-0.5 animate-pulse bg-blue-600"
            aria-hidden="true"
        />

        <!-- Bulk Action Toolbar -->
        <div
            v-if="selectedIds.length > 0"
            role="toolbar"
            aria-label="Bulk category actions"
            class="flex flex-col gap-3 border-b border-blue-100 bg-blue-50/80 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex items-center gap-3">
                <span aria-live="polite" class="text-xs font-semibold text-blue-900">
                    {{ selectedIds.length }}
                    {{ selectedIds.length === 1 ? 'category' : 'categories' }}
                    selected on this page
                </span>
                <button
                    type="button"
                    :disabled="isBulkProcessing"
                    class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-blue-700 transition-colors hover:bg-blue-100 hover:text-blue-900 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('clear-selection')"
                >
                    <X class="h-3.5 w-3.5" aria-hidden="true" />
                    Clear
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="canToggleStatus"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-white px-3 py-1.5 text-xs font-semibold text-emerald-700 shadow-xs transition-colors hover:bg-emerald-50 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('bulk-action', 'activate')"
                >
                    <Loader2
                        v-if="isBulkProcessing && activeBulkAction === 'activate'"
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    <CheckCircle2 v-else class="h-3.5 w-3.5" aria-hidden="true" />
                    Activate
                </button>

                <button
                    v-if="canToggleStatus"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-amber-200 bg-white px-3 py-1.5 text-xs font-semibold text-amber-700 shadow-xs transition-colors hover:bg-amber-50 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('bulk-action', 'deactivate')"
                >
                    <Loader2
                        v-if="isBulkProcessing && activeBulkAction === 'deactivate'"
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    <PauseCircle v-else class="h-3.5 w-3.5" aria-hidden="true" />
                    Deactivate
                </button>

                <button
                    v-if="canDelete"
                    type="button"
                    :disabled="isBulkProcessing"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 shadow-xs transition-colors hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-50"
                    @click="emit('bulk-action', 'delete')"
                >
                    <Loader2
                        v-if="isBulkProcessing && activeBulkAction === 'delete'"
                        class="h-3.5 w-3.5 animate-spin"
                        aria-hidden="true"
                    />
                    <Trash2 v-else class="h-3.5 w-3.5" aria-hidden="true" />
                    Delete
                </button>
            </div>
        </div>

        <!-- Loading State -->
        <div v-if="isLoading" class="divide-y divide-slate-100 p-4">
            <div
                v-for="n in 5"
                :key="n"
                class="flex items-center justify-between py-3 animate-pulse"
            >
                <div class="flex items-center gap-4">
                    <div class="h-4 w-20 rounded bg-slate-200" />
                    <div class="h-4 w-44 rounded bg-slate-200" />
                </div>
                <div class="h-4 w-28 rounded bg-slate-200" />
            </div>
        </div>

        <!-- Empty State -->
        <div
            v-else-if="categories.data.length === 0"
            class="flex flex-col items-center justify-center px-6 py-14 text-center"
        >
            <div
                class="flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400"
            >
                <FolderTree class="h-6 w-6" aria-hidden="true" />
            </div>
            <h3 class="mt-3 text-sm font-semibold text-slate-900">
                No item categories found
            </h3>
            <p class="mt-1 max-w-sm text-xs text-slate-500">
                Try adjusting your search or filter criteria, or create a new item category.
            </p>
        </div>

        <template v-else>
            <!-- Desktop Table -->
            <div class="hidden overflow-x-auto lg:block">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-600 uppercase">
                        <tr>
                            <th v-if="showSelectionColumn()" scope="col" class="w-10 px-4 py-3">
                                <input
                                    type="checkbox"
                                    :checked="allSelected"
                                    :indeterminate="someSelected && !allSelected"
                                    :disabled="isBulkProcessing"
                                    aria-label="Select all categories on this page"
                                    class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600 cursor-pointer"
                                    @change="emit('toggle-select-all')"
                                />
                            </th>
                            <th
                                v-for="col in tableColumns"
                                :key="col.key"
                                scope="col"
                                :aria-sort="col.sortable ? ariaSort(col.key) : undefined"
                                class="px-4 py-3"
                                :class="col.alignRight ? 'text-right' : ''"
                            >
                                <button
                                    v-if="col.sortable"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                    @click="emit('sort', col.key)"
                                >
                                    <span>{{ col.label }}</span>
                                    <component :is="sortIcon(col.key)" class="h-3.5 w-3.5" aria-hidden="true" />
                                </button>
                                <span v-else>{{ col.label }}</span>
                            </th>
                            <th scope="col" class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 bg-white">
                        <tr
                            v-for="cat in categories.data"
                            :key="cat.id"
                            class="transition-colors hover:bg-slate-50/70"
                            :class="isRowSelected(cat.id) ? 'bg-blue-50/40' : ''"
                        >
                            <td v-if="showSelectionColumn()" class="w-10 px-4 py-3">
                                <input
                                    type="checkbox"
                                    :checked="isRowSelected(cat.id)"
                                    :disabled="isBulkProcessing"
                                    :aria-label="`Select ${cat.category_name}`"
                                    class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600 cursor-pointer"
                                    @change="emit('toggle-select-row', cat.id)"
                                />
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs font-semibold text-blue-700">
                                {{ cat.category_code }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="min-w-0">
                                    <button
                                        type="button"
                                        class="truncate text-left font-semibold text-slate-900 hover:text-blue-700"
                                        @click="emit('view', cat)"
                                    >
                                        {{ cat.category_name }}
                                    </button>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                                {{ cat.default_item_type_label ?? '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-mono text-xs text-slate-700 tabular-nums">
                                {{ cat.items_count }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <CategoryStatusBadge :status="cat.status" />
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">
                                {{ cat.created_at_formatted ?? '—' }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <div class="inline-flex items-center justify-end gap-1">
                                    <button
                                        v-if="cat.can.view"
                                        type="button"
                                        title="View details"
                                        aria-label="View details"
                                        class="rounded-lg p-1.5 text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-800"
                                        @click="emit('view', cat)"
                                    >
                                        <Eye class="h-4 w-4" aria-hidden="true" />
                                    </button>
                                    <button
                                        v-if="cat.can.update"
                                        type="button"
                                        title="Edit category"
                                        aria-label="Edit category"
                                        class="rounded-lg p-1.5 text-slate-500 transition-colors hover:bg-blue-50 hover:text-blue-700"
                                        @click="emit('edit', cat)"
                                    >
                                        <Edit3 class="h-4 w-4" aria-hidden="true" />
                                    </button>
                                    <button
                                        v-if="cat.can.toggle_status"
                                        type="button"
                                        :disabled="processingId === cat.id"
                                        :title="cat.status === 'active' ? 'Deactivate' : 'Activate'"
                                        :aria-label="cat.status === 'active' ? 'Deactivate category' : 'Activate category'"
                                        class="rounded-lg p-1.5 transition-colors disabled:opacity-50"
                                        :class="
                                            cat.status === 'active'
                                                ? 'text-amber-600 hover:bg-amber-50'
                                                : 'text-emerald-600 hover:bg-emerald-50'
                                        "
                                        @click="emit('toggleStatus', cat)"
                                    >
                                        <Power class="h-4 w-4" aria-hidden="true" />
                                    </button>
                                    <button
                                        v-if="cat.can.delete"
                                        type="button"
                                        :disabled="processingId === cat.id || cat.has_dependencies"
                                        :title="
                                            cat.has_dependencies
                                                ? 'Cannot delete: has subcategories or linked items'
                                                : 'Delete category'
                                        "
                                        aria-label="Delete category"
                                        class="rounded-lg p-1.5 text-rose-600 transition-colors hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-40"
                                        @click="emit('delete', cat)"
                                    >
                                        <Trash2 class="h-4 w-4" aria-hidden="true" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Mobile Cards -->
            <div class="divide-y divide-slate-100 lg:hidden">
                <div
                    v-for="cat in categories.data"
                    :key="cat.id"
                    class="space-y-2.5 p-4"
                    :class="isRowSelected(cat.id) ? 'bg-blue-50/40' : ''"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-start gap-2.5">
                            <input
                                v-if="showSelectionColumn()"
                                type="checkbox"
                                :checked="isRowSelected(cat.id)"
                                :disabled="isBulkProcessing"
                                :aria-label="`Select ${cat.category_name}`"
                                class="mt-1 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600 cursor-pointer"
                                @change="emit('toggle-select-row', cat.id)"
                            />
                            <div>
                                <span class="font-mono text-xs font-semibold text-blue-700">
                                    {{ cat.category_code }}
                                </span>
                                <h3 class="text-sm font-semibold text-slate-900">
                                    {{ cat.category_name }}
                                </h3>
                            </div>
                        </div>
                        <CategoryStatusBadge :status="cat.status" />
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs text-slate-500">
                        <span>{{ cat.default_item_type_label ?? 'No default type' }}</span>
                        <div class="flex items-center gap-1.5">
                            <button
                                v-if="cat.can.view"
                                type="button"
                                class="rounded-md border border-slate-200 px-2.5 py-1 font-medium text-slate-700 hover:bg-slate-50"
                                @click="emit('view', cat)"
                            >
                                View
                            </button>
                            <button
                                v-if="cat.can.update"
                                type="button"
                                class="rounded-md border border-slate-200 px-2.5 py-1 font-medium text-blue-700 hover:bg-blue-50"
                                @click="emit('edit', cat)"
                            >
                                Edit
                            </button>
                            <button
                                v-if="cat.can.delete"
                                type="button"
                                :disabled="cat.has_dependencies"
                                class="rounded-md border border-rose-200 px-2.5 py-1 font-medium text-rose-700 hover:bg-rose-50 disabled:opacity-40"
                                @click="emit('delete', cat)"
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Pagination -->
            <div
                v-if="categories.meta.last_page > 1 || categories.meta.total > 0"
                class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:flex-row"
            >
                <p class="text-xs text-slate-600">
                    Showing
                    <span class="font-semibold text-slate-900">{{ categories.meta.from ?? 0 }}</span>
                    to
                    <span class="font-semibold text-slate-900">{{ categories.meta.to ?? 0 }}</span>
                    of
                    <span class="font-semibold text-slate-900">{{ categories.meta.total }}</span>
                    categories
                </p>

                <nav
                    v-if="categories.meta.last_page > 1"
                    aria-label="Pagination"
                    class="flex flex-wrap items-center gap-1"
                >
                    <button
                        type="button"
                        :disabled="categories.meta.current_page <= 1 || isLoading || isBulkProcessing"
                        aria-label="Previous page"
                        class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-medium text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                        @click="emit('page', categories.meta.current_page - 1)"
                    >
                        <ChevronLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        <span class="hidden sm:inline">Previous</span>
                    </button>

                    <template
                        v-if="categories.meta.links && categories.meta.links.length > 2"
                    >
                        <template
                            v-for="(link, index) in categories.meta.links.slice(1, -1)"
                            :key="index"
                        >
                            <button
                                v-if="link.url"
                                type="button"
                                :disabled="isLoading || isBulkProcessing"
                                :aria-current="link.active ? 'page' : undefined"
                                class="inline-flex h-8 min-w-[32px] items-center justify-center rounded-lg border px-2.5 text-xs font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-50"
                                :class="
                                    link.active
                                        ? 'border-blue-700 bg-blue-700 text-white'
                                        : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                "
                                @click="emit('page', pageNumberFromUrl(link.url, link.label))"
                            >
                                {{ cleanPaginationLabel(link.label) }}
                            </button>
                            <span
                                v-else
                                class="inline-flex h-8 items-center px-1.5 text-xs text-slate-500"
                            >
                                {{ cleanPaginationLabel(link.label) }}
                            </span>
                        </template>
                    </template>

                    <template v-else>
                        <button
                            v-for="p in categories.meta.last_page"
                            :key="p"
                            type="button"
                            :disabled="isLoading || isBulkProcessing"
                            :aria-current="p === categories.meta.current_page ? 'page' : undefined"
                            class="inline-flex h-8 min-w-[32px] items-center justify-center rounded-lg border px-2.5 text-xs font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-50"
                            :class="
                                p === categories.meta.current_page
                                    ? 'border-blue-700 bg-blue-700 text-white'
                                    : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                            "
                            @click="emit('page', p)"
                        >
                            {{ p }}
                        </button>
                    </template>

                    <button
                        type="button"
                        :disabled="categories.meta.current_page >= categories.meta.last_page || isLoading || isBulkProcessing"
                        aria-label="Next page"
                        class="inline-flex h-8 items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 text-xs font-medium text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50"
                        @click="emit('page', categories.meta.current_page + 1)"
                    >
                        <span class="hidden sm:inline">Next</span>
                        <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </button>
                </nav>
            </div>
        </template>
    </div>
</template>
