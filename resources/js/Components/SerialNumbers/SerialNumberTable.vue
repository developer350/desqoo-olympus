<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowUp,
    ArrowUpDown,
    Barcode,
    Eye,
    Pencil,
    Trash2,
} from 'lucide-vue-next';
import SerialLifecycleBadge from '@/Components/SerialNumbers/SerialLifecycleBadge.vue';
import { routes } from '@/lib/routes';
import type { SerialNumberRecord } from '@/types/serialNumbers';

interface Props {
    serialNumbers: SerialNumberRecord[];
    sort: string;
    direction: 'asc' | 'desc';
    selectedIds: number[];
    canUpdate: boolean;
    canDelete: boolean;
    processingId: number | null;
    isLoading: boolean;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'sort', field: string): void;
    (e: 'update:selectedIds', ids: number[]): void;
    (e: 'delete', serial: SerialNumberRecord): void;
}>();

const allSelected = computed(() => {
    if (props.serialNumbers.length === 0) return false;
    return props.serialNumbers.every((s) => props.selectedIds.includes(s.id));
});

function toggleAll(checked: boolean): void {
    if (checked) {
        emit(
            'update:selectedIds',
            props.serialNumbers.map((s) => s.id),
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
            props.selectedIds.filter((item) => item !== id),
        );
    }
}
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-600">
                    <tr>
                        <th class="w-10 px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="allSelected"
                                aria-label="Select all serial numbers"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                @change="toggleAll(($event.target as HTMLInputElement).checked)"
                            />
                        </th>
                        <th class="px-4 py-3">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'serial_number')"
                            >
                                Serial Number
                                <ArrowUp v-if="sort === 'serial_number' && direction === 'asc'" class="h-3.5 w-3.5" />
                                <ArrowDown v-else-if="sort === 'serial_number' && direction === 'desc'" class="h-3.5 w-3.5" />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </th>
                        <th class="px-4 py-3">Item Code</th>
                        <th class="px-4 py-3">Item Name</th>
                        <th class="px-4 py-3">Warehouse</th>
                        <th class="px-4 py-3">Storage Location</th>
                        <th class="px-4 py-3">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1 hover:text-slate-900"
                                @click="emit('sort', 'lifecycle_status')"
                            >
                                Current Status
                                <ArrowUp v-if="sort === 'lifecycle_status' && direction === 'asc'" class="h-3.5 w-3.5" />
                                <ArrowDown v-else-if="sort === 'lifecycle_status' && direction === 'desc'" class="h-3.5 w-3.5" />
                                <ArrowUpDown v-else class="h-3.5 w-3.5 text-slate-400" />
                            </button>
                        </th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white" :class="{ 'opacity-60': isLoading }">
                    <tr v-if="serialNumbers.length === 0">
                        <td colspan="8" class="px-4 py-12 text-center">
                            <Barcode class="mx-auto h-10 w-10 text-slate-300" aria-hidden="true" />
                            <p class="mt-2 text-sm font-medium text-slate-900">No serial numbers found</p>
                            <p class="mt-1 text-xs text-slate-500">
                                Try adjusting your search or filter criteria, or create a new serial number.
                            </p>
                        </td>
                    </tr>
                    <tr
                        v-for="serial in serialNumbers"
                        :key="serial.id"
                        class="transition hover:bg-slate-50/70"
                    >
                        <td class="px-4 py-3">
                            <input
                                type="checkbox"
                                :checked="selectedIds.includes(serial.id)"
                                :aria-label="`Select ${serial.serial_number}`"
                                class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                                @change="toggleOne(serial.id, ($event.target as HTMLInputElement).checked)"
                            />
                        </td>
                        <td class="px-4 py-3">
                            <Link
                                :href="routes.serialNumberShow(serial.id)"
                                class="font-mono text-xs font-semibold text-blue-600 hover:underline"
                            >
                                {{ serial.serial_number }}
                            </Link>
                            <div v-if="serial.serial_code" class="mt-0.5 font-mono text-[11px] text-slate-500">
                                {{ serial.serial_code }}
                            </div>
                        </td>
                        <td class="px-4 py-3 font-mono text-xs text-slate-700">
                            {{ serial.item_code || '—' }}
                        </td>
                        <td class="px-4 py-3 text-slate-900">
                            <div class="font-medium">{{ serial.item_name || '—' }}</div>
                            <div v-if="serial.stock_uom_symbol" class="text-[11px] text-slate-500">
                                Qty: {{ Number(serial.current_quantity) }} {{ serial.stock_uom_symbol }}
                            </div>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-700">
                            {{ serial.warehouse_name || '—' }}
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-700">
                            {{ serial.storage_location_name || '—' }}
                        </td>
                        <td class="px-4 py-3">
                            <SerialLifecycleBadge
                                :status="serial.lifecycle_status"
                                :label="serial.lifecycle_status_label"
                            />
                        </td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex items-center justify-end gap-1">
                                <Link
                                    :href="routes.serialNumberShow(serial.id)"
                                    title="View details"
                                    class="rounded-md p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                >
                                    <Eye class="h-4 w-4" aria-hidden="true" />
                                </Link>
                                <Link
                                    v-if="canUpdate"
                                    :href="routes.serialNumberEdit(serial.id)"
                                    title="Edit serial number"
                                    class="rounded-md p-1.5 text-slate-500 hover:bg-blue-50 hover:text-blue-600"
                                >
                                    <Pencil class="h-4 w-4" aria-hidden="true" />
                                </Link>
                                <button
                                    v-if="canDelete"
                                    type="button"
                                    :disabled="processingId === serial.id"
                                    title="Delete serial number"
                                    class="rounded-md p-1.5 text-slate-500 hover:bg-red-50 hover:text-red-600 disabled:opacity-40"
                                    @click="emit('delete', serial)"
                                >
                                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
