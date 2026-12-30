<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    CheckCircle2,
    Edit3,
    Eye,
    Package,
    Power,
    Trash2,
    XCircle,
} from 'lucide-vue-next';
import ItemStatusBadge from '@/Components/Items/ItemStatusBadge.vue';
import { routes } from '@/lib/routes';
import type { ItemRecord, PaginatedItems } from '@/types/items';

interface Props {
    items: PaginatedItems;
    sort: string;
    direction: 'asc' | 'desc';
    perPage: number;
    selectedIds: number[];
    isLoading: boolean;
    processingId: number | null;
    canUpdate: boolean;
    canToggleStatus: boolean;
    canDelete: boolean;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'sort', column: string): void;
    (e: 'page', url: string | null): void;
    (e: 'per-page', perPage: number): void;
    (e: 'update:selectedIds', ids: number[]): void;
    (e: 'toggle-status', record: ItemRecord): void;
    (e: 'delete', record: ItemRecord): void;
}>();

const allVisibleSelected = computed(() => {
    if (props.items.data.length === 0) return false;
    return props.items.data.every((row) => props.selectedIds.includes(row.id));
});

function toggleSelectAll(event: Event): void {
    const checked = (event.target as HTMLInputElement).checked;
    if (checked) {
        const merged = new Set([
            ...props.selectedIds,
            ...props.items.data.map((r) => r.id),
        ]);
        emit('update:selectedIds', Array.from(merged));
    } else {
        const visibleIds = new Set(props.items.data.map((r) => r.id));
        emit(
            'update:selectedIds',
            props.selectedIds.filter((id) => !visibleIds.has(id))
        );
    }
}

function toggleRow(id: number): void {
    if (props.selectedIds.includes(id)) {
        emit(
            'update:selectedIds',
            props.selectedIds.filter((i) => i !== id)
        );
    } else {
        emit('update:selectedIds', [...props.selectedIds, id]);
    }
}

function sortIcon(column: string) {
    if (props.sort !== column) return ArrowUpDown;
    return props.direction === 'asc' ? ArrowUp : ArrowDown;
}
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-600 uppercase">
                    <tr>
                        <th v-if="canToggleStatus || canDelete" class="w-10 px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="allVisibleSelected"
                                aria-label="Select all items on page"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                @change="toggleSelectAll"
                            />
                        </th>
                        <th class="px-4 py-3">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'item_code')"
                            >
                                Item Code
                                <component :is="sortIcon('item_code')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3">Image</th>
                        <th class="px-4 py-3">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'item_name')"
                            >
                                Item Name
                                <component :is="sortIcon('item_name')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3">Category</th>
                        <th class="px-4 py-3">Item Type</th>
                        <th class="px-4 py-3">Stock UOM</th>
                        <th class="px-4 py-3 text-center">Batch</th>
                        <th class="px-4 py-3 text-center">Serial</th>
                        <th class="px-4 py-3 text-right">Current Stock</th>
                        <th class="px-4 py-3">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'status')"
                            >
                                Status
                                <component :is="sortIcon('status')" class="h-3.5 w-3.5" aria-hidden="true" />
                            </button>
                        </th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    <tr v-if="isLoading && items.data.length === 0">
                        <td colspan="12" class="px-4 py-12 text-center text-sm text-slate-500">
                            Loading items...
                        </td>
                    </tr>
                    <tr v-else-if="items.data.length === 0">
                        <td colspan="12" class="px-4 py-12 text-center">
                            <Package class="mx-auto h-10 w-10 text-slate-300" aria-hidden="true" />
                            <p class="mt-2 text-sm font-medium text-slate-900">No items found</p>
                            <p class="mt-1 text-xs text-slate-500">
                                Adjust your search or filters, or create a new item.
                            </p>
                        </td>
                    </tr>
                    <tr
                        v-for="item in items.data"
                        v-else
                        :key="item.id"
                        class="transition-colors hover:bg-slate-50/70"
                    >
                        <td v-if="canToggleStatus || canDelete" class="px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="selectedIds.includes(item.id)"
                                :aria-label="`Select ${item.item_name}`"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                @change="toggleRow(item.id)"
                            />
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <Link
                                :href="routes.itemShow(item.id)"
                                class="font-mono text-xs font-semibold text-blue-700 hover:underline"
                            >
                                {{ item.item_code }}
                            </Link>
                        </td>
                        <td class="px-4 py-3">
                            <img
                                v-if="item.image_url"
                                :src="item.image_url"
                                :alt="item.item_name"
                                class="h-9 w-9 rounded-lg border border-slate-200 object-cover"
                            />
                            <div
                                v-else
                                class="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-400"
                            >
                                <Package class="h-4 w-4" aria-hidden="true" />
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <Link
                                :href="routes.itemShow(item.id)"
                                class="font-medium text-slate-900 hover:text-blue-700"
                            >
                                {{ item.item_name }}
                            </Link>
                            <div v-if="item.short_name" class="text-xs text-slate-500">
                                {{ item.short_name }}
                            </div>
                        </td>
                        <td class="px-4 py-3 text-slate-700">
                            {{ item.category_name ?? '—' }}
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span
                                class="inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-medium bg-slate-100 text-slate-700"
                            >
                                <span
                                    class="h-2 w-2 rounded-full"
                                    :style="{ backgroundColor: item.item_type_color ?? '#3B82F6' }"
                                    aria-hidden="true"
                                />
                                {{ item.item_type_name ?? '—' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                            {{ item.stock_uom_symbol ? `${item.stock_uom_name} (${item.stock_uom_symbol})` : '—' }}
                        </td>
                        <td class="px-4 py-3 text-center">
                            <CheckCircle2
                                v-if="item.track_batch_lot"
                                class="mx-auto h-4 w-4 text-emerald-600"
                                aria-label="Batch tracked"
                            />
                            <XCircle
                                v-else
                                class="mx-auto h-4 w-4 text-slate-300"
                                aria-label="Not batch tracked"
                            />
                        </td>
                        <td class="px-4 py-3 text-center">
                            <CheckCircle2
                                v-if="item.track_serial_number"
                                class="mx-auto h-4 w-4 text-emerald-600"
                                aria-label="Serial tracked"
                            />
                            <XCircle
                                v-else
                                class="mx-auto h-4 w-4 text-slate-300"
                                aria-label="Not serial tracked"
                            />
                        </td>
                        <td class="px-4 py-3 text-right font-mono text-xs text-slate-700">
                            <span v-if="item.current_stock !== null">
                                {{ item.current_stock }}
                            </span>
                            <span v-else class="text-slate-400" title="Inventory module not yet integrated">
                                —
                            </span>
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            <ItemStatusBadge :status="item.status" />
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center justify-end gap-1">
                                <Link
                                    :href="routes.itemShow(item.id)"
                                    class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                    title="View item details"
                                >
                                    <Eye class="h-4 w-4" aria-hidden="true" />
                                </Link>
                                <Link
                                    v-if="canUpdate"
                                    :href="routes.itemEdit(item.id)"
                                    class="rounded-md p-1.5 text-slate-500 hover:bg-blue-50 hover:text-blue-700"
                                    title="Edit item"
                                >
                                    <Edit3 class="h-4 w-4" aria-hidden="true" />
                                </Link>
                                <button
                                    v-if="canToggleStatus"
                                    type="button"
                                    :disabled="processingId === item.id"
                                    class="rounded-md p-1.5 text-slate-500 hover:bg-amber-50 hover:text-amber-700 disabled:opacity-50"
                                    :title="item.status === 'active' ? 'Deactivate item' : 'Activate item'"
                                    @click="emit('toggle-status', item)"
                                >
                                    <Power class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="canDelete"
                                    type="button"
                                    :disabled="processingId === item.id"
                                    class="rounded-md p-1.5 text-slate-500 hover:bg-red-50 hover:text-red-700 disabled:opacity-50"
                                    title="Delete item"
                                    @click="emit('delete', item)"
                                >
                                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div
            v-if="items.meta.total > 0"
            class="flex flex-col items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/50 px-4 py-3 sm:flex-row"
        >
            <div class="flex items-center gap-3 text-xs text-slate-600">
                <span>
                    Showing <strong>{{ items.meta.from ?? 0 }}</strong> to
                    <strong>{{ items.meta.to ?? 0 }}</strong> of
                    <strong>{{ items.meta.total }}</strong> items
                </span>
                <select
                    :value="perPage"
                    aria-label="Items per page"
                    class="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs text-slate-700"
                    @change="emit('per-page', Number(($event.target as HTMLSelectElement).value))"
                >
                    <option :value="10">10 / page</option>
                    <option :value="15">15 / page</option>
                    <option :value="25">25 / page</option>
                    <option :value="50">50 / page</option>
                    <option :value="100">100 / page</option>
                </select>
            </div>

            <nav aria-label="Pagination" class="flex flex-wrap items-center gap-1">
                <button
                    v-for="(link, idx) in items.meta.links"
                    :key="idx"
                    type="button"
                    :disabled="!link.url || link.active"
                    class="rounded-md px-2.5 py-1 text-xs font-medium transition-colors"
                    :class="
                        link.active
                            ? 'bg-blue-600 text-white'
                            : link.url
                              ? 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                              : 'cursor-not-allowed text-slate-400'
                    "
                    @click="emit('page', link.url)"
                >
                    <span v-html="link.label" />
                </button>
            </nav>
        </div>
    </div>
</template>
