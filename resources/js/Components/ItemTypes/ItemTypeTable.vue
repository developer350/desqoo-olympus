<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Check,
    ChevronLeft,
    ChevronRight,
    Edit3,
    Eye,
    Minus,
    Power,
} from 'lucide-vue-next';
import ItemTypeStatusBadge from '@/Components/ItemTypes/ItemTypeStatusBadge.vue';
import { routes } from '@/lib/routes';
import type { ItemTypeRecord, PaginatedItemTypes } from '@/types/item-types';

const props = defineProps<{
    itemTypes: PaginatedItemTypes;
    sort: string;
    direction: 'asc' | 'desc';
    selectedIds: number[];
    processingId: number | null;
    isLoading: boolean;
    canUpdate: boolean;
    canToggleStatus: boolean;
}>();

const emit = defineEmits<{
    (e: 'sort', column: string): void;
    (e: 'update:selectedIds', ids: number[]): void;
    (e: 'edit', record: ItemTypeRecord): void;
    (e: 'toggle-status', record: ItemTypeRecord): void;
    (e: 'paginate', url: string): void;
}>();

const allSelected = computed(() => {
    const rows = props.itemTypes.data;
    return rows.length > 0 && rows.every((r) => props.selectedIds.includes(r.id));
});

function toggleAll(checked: boolean): void {
    if (checked) {
        emit(
            'update:selectedIds',
            props.itemTypes.data.map((r) => r.id)
        );
    } else {
        emit('update:selectedIds', []);
    }
}

function toggleOne(id: number, checked: boolean): void {
    if (checked) {
        emit('update:selectedIds', [...props.selectedIds, id]);
    } else {
        emit(
            'update:selectedIds',
            props.selectedIds.filter((i) => i !== id)
        );
    }
}
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="w-10 px-4 py-3 text-left">
                            <input
                                type="checkbox"
                                :checked="allSelected"
                                aria-label="Select all item types"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                @change="
                                    toggleAll(
                                        ($event.target as HTMLInputElement).checked
                                    )
                                "
                            />
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'item_type_code')"
                            >
                                Type Code
                                <ArrowUp
                                    v-if="sort === 'item_type_code' && direction === 'asc'"
                                    class="h-3.5 w-3.5"
                                />
                                <ArrowDown
                                    v-else-if="sort === 'item_type_code' && direction === 'desc'"
                                    class="h-3.5 w-3.5"
                                />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 opacity-40" />
                            </button>
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'item_type_name')"
                            >
                                Item Type Name
                                <ArrowUp
                                    v-if="sort === 'item_type_name' && direction === 'asc'"
                                    class="h-3.5 w-3.5"
                                />
                                <ArrowDown
                                    v-else-if="sort === 'item_type_name' && direction === 'desc'"
                                    class="h-3.5 w-3.5"
                                />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 opacity-40" />
                            </button>
                        </th>
                        <th class="px-3 py-3 text-center text-xs font-semibold tracking-wider text-slate-600 uppercase">
                            Maintain Stock
                        </th>
                        <th class="px-3 py-3 text-center text-xs font-semibold tracking-wider text-slate-600 uppercase">
                            Purchase
                        </th>
                        <th class="px-3 py-3 text-center text-xs font-semibold tracking-wider text-slate-600 uppercase">
                            Production
                        </th>
                        <th class="px-3 py-3 text-center text-xs font-semibold tracking-wider text-slate-600 uppercase">
                            Dispatch
                        </th>
                        <th class="px-3 py-3 text-center text-xs font-semibold tracking-wider text-slate-600 uppercase">
                            Linked Items
                        </th>
                        <th class="px-4 py-3 text-left text-xs font-semibold tracking-wider text-slate-600 uppercase">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'status')"
                            >
                                Status
                                <ArrowUp
                                    v-if="sort === 'status' && direction === 'asc'"
                                    class="h-3.5 w-3.5"
                                />
                                <ArrowDown
                                    v-else-if="sort === 'status' && direction === 'desc'"
                                    class="h-3.5 w-3.5"
                                />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 opacity-40" />
                            </button>
                        </th>
                        <th class="px-4 py-3 text-right text-xs font-semibold tracking-wider text-slate-600 uppercase">
                            Actions
                        </th>
                    </tr>
                </thead>
                <tbody
                    class="divide-y divide-slate-100 bg-white"
                    :class="{ 'opacity-60': isLoading }"
                >
                    <tr v-if="itemTypes.data.length === 0">
                        <td
                            colspan="10"
                            class="px-4 py-10 text-center text-sm text-slate-500"
                        >
                            No item types found matching your criteria.
                        </td>
                    </tr>
                    <tr
                        v-for="item in itemTypes.data"
                        :key="item.id"
                        class="hover:bg-slate-50/70"
                    >
                        <td class="px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="selectedIds.includes(item.id)"
                                :aria-label="`Select ${item.item_type_name}`"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                @change="
                                    toggleOne(
                                        item.id,
                                        ($event.target as HTMLInputElement).checked
                                    )
                                "
                            />
                        </td>
                        <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-800">
                            <Link
                                :href="routes.itemTypeShow(item.id)"
                                class="hover:text-blue-600 hover:underline"
                            >
                                {{ item.item_type_code }}
                            </Link>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2.5">
                                <span
                                    class="h-3 w-3 shrink-0 rounded-full ring-1 ring-slate-300"
                                    :style="{ backgroundColor: item.status_color }"
                                    :title="item.status_color"
                                />
                                <Link
                                    :href="routes.itemTypeShow(item.id)"
                                    class="font-medium text-slate-900 hover:text-blue-600"
                                >
                                    {{ item.item_type_name }}
                                </Link>
                            </div>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span
                                v-if="item.maintain_stock"
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"
                                title="Maintain Stock: Yes"
                            >
                                <Check class="h-3.5 w-3.5" aria-hidden="true" />
                                <span class="sr-only">Yes</span>
                            </span>
                            <span
                                v-else
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-slate-100 text-slate-400"
                                title="Maintain Stock: No"
                            >
                                <Minus class="h-3.5 w-3.5" aria-hidden="true" />
                                <span class="sr-only">No</span>
                            </span>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span
                                v-if="item.allow_purchase"
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"
                                title="Allow Purchase: Yes"
                            >
                                <Check class="h-3.5 w-3.5" aria-hidden="true" />
                                <span class="sr-only">Yes</span>
                            </span>
                            <span
                                v-else
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-slate-100 text-slate-400"
                                title="Allow Purchase: No"
                            >
                                <Minus class="h-3.5 w-3.5" aria-hidden="true" />
                                <span class="sr-only">No</span>
                            </span>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span
                                v-if="item.allow_production"
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"
                                title="Allow Production: Yes"
                            >
                                <Check class="h-3.5 w-3.5" aria-hidden="true" />
                                <span class="sr-only">Yes</span>
                            </span>
                            <span
                                v-else
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-slate-100 text-slate-400"
                                title="Allow Production: No"
                            >
                                <Minus class="h-3.5 w-3.5" aria-hidden="true" />
                                <span class="sr-only">No</span>
                            </span>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span
                                v-if="item.can_be_dispatched"
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"
                                title="Can Be Dispatched: Yes"
                            >
                                <Check class="h-3.5 w-3.5" aria-hidden="true" />
                                <span class="sr-only">Yes</span>
                            </span>
                            <span
                                v-else
                                class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-slate-100 text-slate-400"
                                title="Can Be Dispatched: No"
                            >
                                <Minus class="h-3.5 w-3.5" aria-hidden="true" />
                                <span class="sr-only">No</span>
                            </span>
                        </td>
                        <td class="px-3 py-3 text-center">
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                {{ item.linked_items_count }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <ItemTypeStatusBadge :status="item.status" />
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center justify-end gap-1">
                                <Link
                                    :href="routes.itemTypeShow(item.id)"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                    title="View"
                                    :aria-label="`View ${item.item_type_name}`"
                                >
                                    <Eye class="h-4 w-4" aria-hidden="true" />
                                </Link>
                                <button
                                    v-if="canUpdate"
                                    type="button"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-blue-600"
                                    title="Edit"
                                    :aria-label="`Edit ${item.item_type_name}`"
                                    @click="emit('edit', item)"
                                >
                                    <Edit3 class="h-4 w-4" aria-hidden="true" />
                                </button>
                                <button
                                    v-if="canToggleStatus"
                                    type="button"
                                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100"
                                    :class="
                                        item.status === 'active'
                                            ? 'hover:text-amber-600'
                                            : 'hover:text-emerald-600'
                                    "
                                    :title="
                                        item.status === 'active'
                                            ? 'Deactivate'
                                            : 'Activate'
                                    "
                                    :aria-label="`${item.status === 'active' ? 'Deactivate' : 'Activate'} ${item.item_type_name}`"
                                    :disabled="processingId === item.id"
                                    @click="emit('toggle-status', item)"
                                >
                                    <Power class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="itemTypes.meta.total > 0"
            class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600"
        >
            <div>
                Showing
                <span class="font-semibold text-slate-900">
                    {{ itemTypes.meta.from ?? 0 }}
                </span>
                to
                <span class="font-semibold text-slate-900">
                    {{ itemTypes.meta.to ?? 0 }}
                </span>
                of
                <span class="font-semibold text-slate-900">
                    {{ itemTypes.meta.total }}
                </span>
                results
            </div>

            <div class="flex flex-wrap items-center gap-1">
                <button
                    v-for="(link, idx) in itemTypes.meta.links"
                    :key="idx"
                    type="button"
                    :disabled="!link.url || link.active"
                    :aria-current="link.active ? 'page' : undefined"
                    class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-medium transition"
                    :class="
                        link.active
                            ? 'bg-blue-600 text-white'
                            : link.url
                              ? 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-100'
                              : 'cursor-not-allowed text-slate-400'
                    "
                    @click="link.url && emit('paginate', link.url)"
                >
                    <template v-if="link.label.includes('Previous') || link.label.includes('&laquo;')">
                        <ChevronLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        <span>Previous</span>
                    </template>
                    <template v-else-if="link.label.includes('Next') || link.label.includes('&raquo;')">
                        <span>Next</span>
                        <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
                    </template>
                    <span v-else>{{ link.label }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
