<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import {
    Activity,
    ArrowLeft,
    Box,
    Edit3,
    Gauge,
    History,
    Layers,
    Package,
    Plus,
    Power,
    Trash2,
} from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import RackStatusBadge from '@/Components/Racks/RackStatusBadge.vue';
import RackTypeBadge from '@/Components/Racks/RackTypeBadge.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    confirmAction,
    showErrorToast,
    showSuccessToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    RackActivityLog,
    RackBinRecord,
    RackCapacityOverview,
    RackRecord,
    RackShelfRecord,
} from '@/types/racks';

type TabKey =
    | 'overview'
    | 'shelves'
    | 'bins'
    | 'items'
    | 'capacity'
    | 'activity';

const props = defineProps<{
    rack: RackRecord;
    shelves: RackShelfRecord[];
    bins: RackBinRecord[];
    storedItems: Array<Record<string, unknown>>;
    capacityOverview: RackCapacityOverview;
    activityLogs: RackActivityLog[];
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Rack Management Master', href: routes.racks },
    { label: props.rack.rack_name },
];

const activeTab = ref<TabKey>('overview');

const tabs: Array<{ key: TabKey; label: string; count?: number }> = [
    { key: 'overview', label: 'Overview' },
    { key: 'shelves', label: 'Shelves / Levels', count: props.shelves.length },
    { key: 'bins', label: 'Bins', count: props.bins.length },
    { key: 'items', label: 'Stored Items', count: props.storedItems.length },
    { key: 'capacity', label: 'Capacity Overview' },
    {
        key: 'activity',
        label: 'Activity History',
        count: props.activityLogs.length,
    },
];

// Shelf form state
const showShelfForm = ref(false);
const editingShelf = ref<RackShelfRecord | null>(null);
const shelfForm = ref({
    shelf_code: '',
    shelf_name: '',
    level_number: 1,
    max_weight: '',
    max_capacity: '',
    description: '',
    display_order: 0,
    status: 'active' as 'active' | 'inactive',
});
const shelfProcessing = ref(false);

function openAddShelf(): void {
    editingShelf.value = null;
    shelfForm.value = {
        shelf_code: `SH-${String(props.shelves.length + 1).padStart(2, '0')}`,
        shelf_name: `Level ${props.shelves.length + 1}`,
        level_number: props.shelves.length + 1,
        max_weight: props.rack.max_weight_per_shelf ?? '',
        max_capacity: '',
        description: '',
        display_order: props.shelves.length + 1,
        status: 'active',
    };
    showShelfForm.value = true;
}

function openEditShelf(shelf: RackShelfRecord): void {
    editingShelf.value = shelf;
    shelfForm.value = {
        shelf_code: shelf.shelf_code,
        shelf_name: shelf.shelf_name,
        level_number: shelf.level_number,
        max_weight: shelf.max_weight ?? '',
        max_capacity: shelf.max_capacity ?? '',
        description: shelf.description ?? '',
        display_order: shelf.display_order,
        status: shelf.status,
    };
    showShelfForm.value = true;
}

function submitShelf(): void {
    shelfProcessing.value = true;
    const onSuccess = () => {
        showSuccessToast(editingShelf.value ? 'Shelf updated.' : 'Shelf added.');
        showShelfForm.value = false;
        editingShelf.value = null;
    };
    const onError = (e: Record<string, string>) => {
        showErrorToast(Object.values(e)[0] ?? 'Failed to save shelf.');
    };
    const onFinish = () => {
        shelfProcessing.value = false;
    };

    if (editingShelf.value) {
        router.put(
            routes.rackShelfUpdate(props.rack.id, editingShelf.value.id),
            shelfForm.value,
            { preserveScroll: true, onSuccess, onError, onFinish }
        );
    } else {
        router.post(routes.rackShelvesStore(props.rack.id), shelfForm.value, {
            preserveScroll: true,
            onSuccess,
            onError,
            onFinish,
        });
    }
}

async function deleteShelf(shelf: RackShelfRecord): Promise<void> {
    const ok = await confirmAction({
        title: 'Remove Shelf?',
        text: `Remove shelf "${shelf.shelf_name}" (${shelf.shelf_code})?`,
        confirmButtonText: 'Remove',
        tone: 'danger',
    });
    if (!ok) return;

    router.delete(routes.rackShelfDelete(props.rack.id, shelf.id), {
        preserveScroll: true,
        onSuccess: () => showSuccessToast('Shelf removed.'),
        onError: (e) => showErrorToast(Object.values(e)[0] ?? 'Unable to remove shelf.'),
    });
}

// Bin form state
const showBinForm = ref(false);
const editingBin = ref<RackBinRecord | null>(null);
const binForm = ref({
    shelf_id: '',
    bin_code: '',
    bin_name: '',
    bin_barcode: '',
    max_capacity: '',
    description: '',
    display_order: 0,
    status: 'active' as 'active' | 'inactive',
});
const binProcessing = ref(false);

function openAddBin(): void {
    editingBin.value = null;
    binForm.value = {
        shelf_id: props.shelves[0] ? String(props.shelves[0].id) : '',
        bin_code: `BIN-${String(props.bins.length + 1).padStart(2, '0')}`,
        bin_name: `Bin ${props.bins.length + 1}`,
        bin_barcode: '',
        max_capacity: '',
        description: '',
        display_order: props.bins.length + 1,
        status: 'active',
    };
    showBinForm.value = true;
}

function openEditBin(bin: RackBinRecord): void {
    editingBin.value = bin;
    binForm.value = {
        shelf_id: bin.shelf_id ? String(bin.shelf_id) : '',
        bin_code: bin.bin_code,
        bin_name: bin.bin_name,
        bin_barcode: bin.bin_barcode ?? '',
        max_capacity: bin.max_capacity ?? '',
        description: bin.description ?? '',
        display_order: bin.display_order,
        status: bin.status,
    };
    showBinForm.value = true;
}

function submitBin(): void {
    binProcessing.value = true;
    const onSuccess = () => {
        showSuccessToast(editingBin.value ? 'Bin updated.' : 'Bin added.');
        showBinForm.value = false;
        editingBin.value = null;
    };
    const onError = (e: Record<string, string>) => {
        showErrorToast(Object.values(e)[0] ?? 'Failed to save bin.');
    };
    const onFinish = () => {
        binProcessing.value = false;
    };

    if (editingBin.value) {
        router.put(
            routes.rackBinUpdate(props.rack.id, editingBin.value.id),
            binForm.value,
            { preserveScroll: true, onSuccess, onError, onFinish }
        );
    } else {
        router.post(routes.rackBinsStore(props.rack.id), binForm.value, {
            preserveScroll: true,
            onSuccess,
            onError,
            onFinish,
        });
    }
}

async function deleteBin(bin: RackBinRecord): Promise<void> {
    const ok = await confirmAction({
        title: 'Remove Bin?',
        text: `Remove bin "${bin.bin_name}" (${bin.bin_code})?`,
        confirmButtonText: 'Remove',
        tone: 'danger',
    });
    if (!ok) return;

    router.delete(routes.rackBinDelete(props.rack.id, bin.id), {
        preserveScroll: true,
        onSuccess: () => showSuccessToast('Bin removed.'),
        onError: (e) => showErrorToast(Object.values(e)[0] ?? 'Unable to remove bin.'),
    });
}

async function handleToggleStatus(): Promise<void> {
    const nextStatus = props.rack.status === 'active' ? 'inactive' : 'active';
    const ok = await confirmAction({
        title: `${nextStatus === 'active' ? 'Activate' : 'Deactivate'} Rack?`,
        text: `Change status of "${props.rack.rack_name}" to ${nextStatus}?`,
        confirmButtonText: nextStatus === 'active' ? 'Activate' : 'Deactivate',
        tone: nextStatus === 'active' ? 'primary' : 'warning',
    });
    if (!ok) return;

    router.patch(
        routes.rackToggleStatus(props.rack.id),
        { status: nextStatus },
        {
            preserveScroll: true,
            onSuccess: () => showSuccessToast('Status updated.'),
            onError: (e) =>
                showErrorToast(Object.values(e)[0] ?? 'Status update failed.'),
        }
    );
}

async function handleDelete(): Promise<void> {
    const ok = await confirmAction({
        title: 'Delete Rack?',
        text: `Delete "${props.rack.rack_name}" (${props.rack.rack_code})?`,
        confirmButtonText: 'Delete',
        tone: 'danger',
    });
    if (!ok) return;

    router.delete(routes.rackDelete(props.rack.id), {
        onError: (e) =>
            showErrorToast(Object.values(e)[0] ?? 'Unable to delete rack.'),
    });
}
</script>

<template>
    <AppLayout :title="rack.rack_name" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                :title="rack.rack_name"
                :description="`${rack.rack_code} · ${rack.warehouse?.warehouse_name ?? ''} · ${rack.storage_location?.location_name ?? ''}`"
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="routes.racks"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 shadow-xs hover:bg-slate-50"
                        >
                            <ArrowLeft class="h-3.5 w-3.5" />
                            Back
                        </Link>
                        <button
                            v-if="can.toggle_status"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-700 shadow-xs hover:bg-slate-50"
                            @click="handleToggleStatus"
                        >
                            <Power class="h-3.5 w-3.5" />
                            {{ rack.status === 'active' ? 'Deactivate' : 'Activate' }}
                        </button>
                        <Link
                            v-if="can.update"
                            :href="routes.rackEdit(rack.id)"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white shadow-xs hover:bg-blue-700"
                        >
                            <Edit3 class="h-3.5 w-3.5" />
                            Edit
                        </Link>
                        <button
                            v-if="can.delete"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-3 py-2 text-xs font-medium text-rose-700 shadow-xs hover:bg-rose-50"
                            @click="handleDelete"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                            Delete
                        </button>
                    </div>
                </template>
            </PageHeader>

            <!-- Tab Bar -->
            <div class="border-b border-slate-200">
                <nav class="-mb-px flex flex-wrap gap-6" aria-label="Rack detail tabs">
                    <button
                        v-for="tab in tabs"
                        :key="tab.key"
                        type="button"
                        class="inline-flex items-center gap-2 border-b-2 px-1 py-3 text-sm font-medium transition"
                        :class="
                            activeTab === tab.key
                                ? 'border-blue-600 text-blue-600'
                                : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'
                        "
                        @click="activeTab = tab.key"
                    >
                        <span>{{ tab.label }}</span>
                        <span
                            v-if="tab.count !== undefined"
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700"
                        >
                            {{ tab.count }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- 1. Overview -->
            <div v-if="activeTab === 'overview'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="space-y-6 lg:col-span-2">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-base font-semibold text-slate-900">Rack Information</h3>
                            <div class="flex items-center gap-2">
                                <RackTypeBadge :type="rack.rack_type" :label="rack.rack_type_label" />
                                <RackStatusBadge :status="rack.status" />
                            </div>
                        </div>

                        <dl class="mt-5 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-xs text-slate-500">Rack Code</dt>
                                <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ rack.rack_code }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Rack Name</dt>
                                <dd class="mt-0.5 font-medium text-slate-900">{{ rack.rack_name }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Warehouse</dt>
                                <dd class="mt-0.5 font-medium text-slate-900">
                                    {{ rack.warehouse ? `${rack.warehouse.warehouse_code} — ${rack.warehouse.warehouse_name}` : '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Storage Location</dt>
                                <dd class="mt-0.5 font-medium text-slate-900">
                                    {{ rack.storage_location ? `${rack.storage_location.location_code} — ${rack.storage_location.location_name}` : '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Zone / Aisle / Row</dt>
                                <dd class="mt-0.5 text-slate-900">
                                    {{ [rack.zone_code, rack.aisle, rack.row].filter(Boolean).join(' / ') || '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Rack Number</dt>
                                <dd class="mt-0.5 font-mono text-slate-900">{{ rack.rack_number || '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Number of Shelves / Levels</dt>
                                <dd class="mt-0.5 font-semibold text-slate-900">{{ rack.shelf_count }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-slate-500">Number of Bins</dt>
                                <dd class="mt-0.5 font-semibold text-slate-900">{{ rack.bin_count }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs text-slate-500">Description</dt>
                                <dd class="mt-0.5 text-slate-700">{{ rack.description || '—' }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs text-slate-500">Remarks</dt>
                                <dd class="mt-0.5 text-slate-700">{{ rack.remarks || '—' }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <div class="space-y-6">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                        <h3 class="text-sm font-semibold text-slate-900">Audit Summary</h3>
                        <dl class="mt-4 space-y-3 text-xs">
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Display Order</dt>
                                <dd class="font-medium text-slate-900">{{ rack.display_order }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Created By</dt>
                                <dd class="font-medium text-slate-900">{{ rack.created_by?.name ?? 'System' }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Created At</dt>
                                <dd class="text-slate-700">{{ rack.created_at_formatted ?? '—' }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Updated By</dt>
                                <dd class="font-medium text-slate-900">{{ rack.updated_by?.name ?? '—' }}</dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-slate-500">Updated At</dt>
                                <dd class="text-slate-700">{{ rack.updated_at_formatted ?? '—' }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>

            <!-- 2. Shelves / Levels -->
            <div v-if="activeTab === 'shelves'" class="space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Shelves / Levels</h3>
                        <p class="text-xs text-slate-500">
                            Manage physical shelf levels within this rack. Duplicate shelf codes in the same rack are prevented.
                        </p>
                    </div>
                    <button
                        v-if="can.update"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                        @click="openAddShelf"
                    >
                        <Plus class="h-4 w-4" />
                        Add Shelf
                    </button>
                </div>

                <div
                    v-if="showShelfForm"
                    class="rounded-xl border border-blue-200 bg-blue-50/40 p-5"
                >
                    <h4 class="text-sm font-semibold text-slate-900">
                        {{ editingShelf ? `Edit Shelf — ${editingShelf.shelf_code}` : 'New Shelf / Level' }}
                    </h4>
                    <form class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3" @submit.prevent="submitShelf">
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Shelf Code *</label>
                            <input
                                v-model="shelfForm.shelf_code"
                                type="text"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-mono text-sm uppercase"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Shelf Name *</label>
                            <input
                                v-model="shelfForm.shelf_name"
                                type="text"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Level Number *</label>
                            <input
                                v-model.number="shelfForm.level_number"
                                type="number"
                                min="1"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Max Weight</label>
                            <input
                                v-model="shelfForm.max_weight"
                                type="number"
                                step="0.001"
                                min="0.001"
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Max Capacity</label>
                            <input
                                v-model="shelfForm.max_capacity"
                                type="number"
                                step="0.001"
                                min="0.001"
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Status</label>
                            <select
                                v-model="shelfForm.status"
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm"
                            >
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="flex items-center justify-end gap-2 sm:col-span-3">
                            <button
                                type="button"
                                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700"
                                @click="showShelfForm = false"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="shelfProcessing"
                                class="rounded-lg bg-blue-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                            >
                                {{ shelfProcessing ? 'Saving...' : 'Save Shelf' }}
                            </button>
                        </div>
                    </form>
                </div>

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <div v-if="shelves.length === 0" class="px-6 py-12 text-center">
                        <Layers class="mx-auto h-9 w-9 text-slate-300" />
                        <p class="mt-2 text-sm font-medium text-slate-900">No shelves defined yet</p>
                        <p class="mt-1 text-xs text-slate-500">Add shelves / levels to organize bins inside this rack.</p>
                    </div>
                    <table v-else class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-3">Shelf Code</th>
                                <th class="px-4 py-3">Shelf Name</th>
                                <th class="px-4 py-3">Level</th>
                                <th class="px-4 py-3">Max Weight</th>
                                <th class="px-4 py-3">Bins</th>
                                <th class="px-4 py-3">Status</th>
                                <th v-if="can.update" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="shelf in shelves" :key="shelf.id">
                                <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-800">{{ shelf.shelf_code }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ shelf.shelf_name }}</td>
                                <td class="px-4 py-3 text-slate-600">Level {{ shelf.level_number }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ shelf.max_weight ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ shelf.bins_count }}</td>
                                <td class="px-4 py-3"><RackStatusBadge :status="shelf.status" /></td>
                                <td v-if="can.update" class="px-4 py-3 text-right">
                                    <button
                                        type="button"
                                        class="mr-2 text-xs font-medium text-blue-600 hover:underline"
                                        @click="openEditShelf(shelf)"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        class="text-xs font-medium text-rose-600 hover:underline"
                                        @click="deleteShelf(shelf)"
                                    >
                                        Remove
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 3. Bins -->
            <div v-if="activeTab === 'bins'" class="space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">Bins</h3>
                        <p class="text-xs text-slate-500">
                            Bins belong to this rack and optionally to a shelf. Duplicate bin codes in the same rack are prevented.
                        </p>
                    </div>
                    <button
                        v-if="can.update"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                        @click="openAddBin"
                    >
                        <Plus class="h-4 w-4" />
                        Add Bin
                    </button>
                </div>

                <div
                    v-if="showBinForm"
                    class="rounded-xl border border-blue-200 bg-blue-50/40 p-5"
                >
                    <h4 class="text-sm font-semibold text-slate-900">
                        {{ editingBin ? `Edit Bin — ${editingBin.bin_code}` : 'New Bin' }}
                    </h4>
                    <form class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3" @submit.prevent="submitBin">
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Bin Code *</label>
                            <input
                                v-model="binForm.bin_code"
                                type="text"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-mono text-sm uppercase"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Bin Name *</label>
                            <input
                                v-model="binForm.bin_name"
                                type="text"
                                required
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Shelf (optional)</label>
                            <select
                                v-model="binForm.shelf_id"
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm"
                            >
                                <option value="">Unassigned</option>
                                <option v-for="s in shelves" :key="s.id" :value="String(s.id)">
                                    {{ s.shelf_code }} — {{ s.shelf_name }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Bin Barcode</label>
                            <input
                                v-model="binForm.bin_barcode"
                                type="text"
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Max Capacity</label>
                            <input
                                v-model="binForm.max_capacity"
                                type="number"
                                step="0.001"
                                min="0.001"
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Status</label>
                            <select
                                v-model="binForm.status"
                                class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm"
                            >
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="flex items-center justify-end gap-2 sm:col-span-3">
                            <button
                                type="button"
                                class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700"
                                @click="showBinForm = false"
                            >
                                Cancel
                            </button>
                            <button
                                type="submit"
                                :disabled="binProcessing"
                                class="rounded-lg bg-blue-600 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                            >
                                {{ binProcessing ? 'Saving...' : 'Save Bin' }}
                            </button>
                        </div>
                    </form>
                </div>

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <div v-if="bins.length === 0" class="px-6 py-12 text-center">
                        <Box class="mx-auto h-9 w-9 text-slate-300" />
                        <p class="mt-2 text-sm font-medium text-slate-900">No bins defined yet</p>
                        <p class="mt-1 text-xs text-slate-500">Add bins to this rack for granular stock placement.</p>
                    </div>
                    <table v-else class="min-w-full divide-y divide-slate-200 text-left text-sm">
                        <thead class="bg-slate-50 text-xs font-semibold text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-3">Bin Code</th>
                                <th class="px-4 py-3">Bin Name</th>
                                <th class="px-4 py-3">Shelf</th>
                                <th class="px-4 py-3">Barcode</th>
                                <th class="px-4 py-3">Max Capacity</th>
                                <th class="px-4 py-3">Status</th>
                                <th v-if="can.update" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="bin in bins" :key="bin.id">
                                <td class="px-4 py-3 font-mono text-xs font-semibold text-slate-800">{{ bin.bin_code }}</td>
                                <td class="px-4 py-3 font-medium text-slate-900">{{ bin.bin_name }}</td>
                                <td class="px-4 py-3 text-slate-600">
                                    {{ bin.shelf ? `${bin.shelf.shelf_code} (L${bin.shelf.level_number})` : '—' }}
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ bin.bin_barcode ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ bin.max_capacity ?? '—' }}</td>
                                <td class="px-4 py-3"><RackStatusBadge :status="bin.status" /></td>
                                <td v-if="can.update" class="px-4 py-3 text-right">
                                    <button
                                        type="button"
                                        class="mr-2 text-xs font-medium text-blue-600 hover:underline"
                                        @click="openEditBin(bin)"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        class="text-xs font-medium text-rose-600 hover:underline"
                                        @click="deleteBin(bin)"
                                    >
                                        Remove
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 4. Stored Items -->
            <div v-if="activeTab === 'items'" class="rounded-xl border border-slate-200 bg-white p-10 text-center shadow-xs">
                <Package class="mx-auto h-10 w-10 text-slate-300" />
                <h3 class="mt-3 text-sm font-semibold text-slate-900">No Stored Items Linked</h3>
                <p class="mt-1 text-xs text-slate-500">
                    Real-time stock balances for this rack will appear here once Production Inventory transactions are recorded.
                </p>
            </div>

            <!-- 5. Capacity Overview -->
            <div v-if="activeTab === 'capacity'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                <div class="flex items-center gap-2">
                    <Gauge class="h-5 w-5 text-blue-600" />
                    <h3 class="text-base font-semibold text-slate-900">Capacity Overview</h3>
                </div>
                <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                        <p class="text-xs text-slate-500">Capacity Tracking</p>
                        <p class="mt-1 text-lg font-semibold text-slate-900">
                            {{ capacityOverview.capacity_tracking ? 'Enabled' : 'Disabled' }}
                        </p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                        <p class="text-xs text-slate-500">Maximum Capacity</p>
                        <p class="mt-1 text-lg font-semibold text-slate-900">
                            {{
                                capacityOverview.maximum_capacity
                                    ? `${capacityOverview.maximum_capacity} ${capacityOverview.capacity_unit?.unit_symbol ?? ''}`
                                    : 'Not set'
                            }}
                        </p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                        <p class="text-xs text-slate-500">Max Weight / Shelf</p>
                        <p class="mt-1 text-lg font-semibold text-slate-900">
                            {{ capacityOverview.max_weight_per_shelf ?? 'Not set' }}
                        </p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                        <p class="text-xs text-slate-500">Current Utilization</p>
                        <p class="mt-1 text-lg font-semibold text-slate-900">
                            {{ capacityOverview.current_utilization }}
                            <span v-if="capacityOverview.utilization_percent !== null" class="text-xs font-normal text-slate-500">
                                ({{ capacityOverview.utilization_percent }}%)
                            </span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- 6. Activity History -->
            <div v-if="activeTab === 'activity'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                <div class="flex items-center gap-2">
                    <History class="h-5 w-5 text-slate-500" />
                    <h3 class="text-base font-semibold text-slate-900">Activity History</h3>
                </div>
                <div v-if="activityLogs.length === 0" class="py-10 text-center text-sm text-slate-500">
                    No activity recorded yet.
                </div>
                <ul v-else class="mt-4 divide-y divide-slate-100">
                    <li v-for="log in activityLogs" :key="log.id" class="flex items-start gap-3 py-3">
                        <Activity class="mt-0.5 h-4 w-4 shrink-0 text-blue-600" />
                        <div class="flex-1 text-sm">
                            <p class="text-slate-900">{{ log.description }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{ log.performer_name }} · {{ log.created_at_formatted }}
                            </p>
                        </div>
                    </li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
