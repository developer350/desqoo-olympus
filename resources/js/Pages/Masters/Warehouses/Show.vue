<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    Activity,
    ArrowLeft,
    Boxes,
    Edit3,
    History,
    Layers,
    MapPin,
    Package,
    Phone,
    Plus,
    Power,
    Star,
    Trash2,
} from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import WarehouseStatusBadge from '@/Components/Warehouses/WarehouseStatusBadge.vue';
import WarehouseTypeBadge from '@/Components/Warehouses/WarehouseTypeBadge.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    confirmAction,
    showErrorToast,
    showSuccessToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    WarehouseActivityLogRecord,
    WarehouseRackRecord,
    WarehouseRecord,
    WarehouseStorageLocationRecord,
} from '@/types/warehouses';

interface Props {
    warehouse: WarehouseRecord;
    storageLocations: WarehouseStorageLocationRecord[];
    racks: WarehouseRackRecord[];
    stockOverview: Array<Record<string, unknown>>;
    stockMovements: Array<Record<string, unknown>>;
    activityLogs: WarehouseActivityLogRecord[];
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
    };
}

const props = defineProps<Props>();
const page = usePage();

type TabKey =
    | 'overview'
    | 'storage-locations'
    | 'rack-management'
    | 'stock-overview'
    | 'stock-movements'
    | 'activity-history';

const activeTab = ref<TabKey>('overview');

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Warehouse Master', href: routes.warehouses },
    { label: props.warehouse.warehouse_name },
];

const tabs: Array<{ key: TabKey; label: string; count?: () => number }> = [
    { key: 'overview', label: 'Overview' },
    {
        key: 'storage-locations',
        label: 'Storage Locations',
        count: () => props.storageLocations.length,
    },
    {
        key: 'rack-management',
        label: 'Rack Management',
        count: () => props.racks.length,
    },
    {
        key: 'stock-overview',
        label: 'Stock Overview',
        count: () => props.stockOverview.length,
    },
    {
        key: 'stock-movements',
        label: 'Stock Movement History',
        count: () => props.stockMovements.length,
    },
    {
        key: 'activity-history',
        label: 'Activity History',
        count: () => props.activityLogs.length,
    },
];

const activeStorageLocations = computed(() =>
    props.storageLocations.filter((loc) => loc.status === 'active')
);

// Storage Location Form
const showLocationForm = ref(false);
const editingLocation = ref<WarehouseStorageLocationRecord | null>(null);
const locationForm = useForm({
    location_code: '',
    location_name: '',
    location_type: 'zone',
    description: '',
    display_order: 0,
    status: 'active',
});

function openCreateLocation(): void {
    editingLocation.value = null;
    locationForm.reset();
    locationForm.location_type = 'zone';
    locationForm.status = 'active';
    showLocationForm.value = true;
}

function openEditLocation(loc: WarehouseStorageLocationRecord): void {
    editingLocation.value = loc;
    locationForm.location_code = loc.location_code;
    locationForm.location_name = loc.location_name;
    locationForm.location_type = loc.location_type;
    locationForm.description = loc.description ?? '';
    locationForm.display_order = loc.display_order;
    locationForm.status = loc.status;
    showLocationForm.value = true;
}

function submitLocation(): void {
    if (editingLocation.value) {
        locationForm.put(
            routes.warehouseStorageLocationUpdate(props.warehouse.id, editingLocation.value.id),
            {
                preserveScroll: true,
                onSuccess: () => {
                    showLocationForm.value = false;
                    editingLocation.value = null;
                },
            }
        );
    } else {
        locationForm.post(routes.warehouseStorageLocationsStore(props.warehouse.id), {
            preserveScroll: true,
            onSuccess: () => {
                showLocationForm.value = false;
                locationForm.reset();
            },
        });
    }
}

async function deleteLocation(loc: WarehouseStorageLocationRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Delete storage location?',
        text: `Delete "${loc.location_name}" (${loc.location_code})?`,
        confirmButtonText: 'Delete',
        icon: 'warning',
    });
    if (!confirmed) return;

    router.delete(routes.warehouseStorageLocationDelete(props.warehouse.id, loc.id), {
        preserveScroll: true,
    });
}

// Rack Form
const showRackForm = ref(false);
const editingRack = ref<WarehouseRackRecord | null>(null);
const rackForm = useForm({
    storage_location_id: '' as number | string,
    rack_code: '',
    rack_name: '',
    rack_type: 'rack',
    aisle: '',
    shelf_count: 1,
    bin_count: 1,
    description: '',
    display_order: 0,
    status: 'active',
});

function openCreateRack(): void {
    editingRack.value = null;
    rackForm.reset();
    rackForm.rack_type = 'rack';
    rackForm.shelf_count = 1;
    rackForm.bin_count = 1;
    rackForm.status = 'active';
    showRackForm.value = true;
}

function openEditRack(rack: WarehouseRackRecord): void {
    editingRack.value = rack;
    rackForm.storage_location_id = rack.storage_location_id ?? '';
    rackForm.rack_code = rack.rack_code;
    rackForm.rack_name = rack.rack_name;
    rackForm.rack_type = rack.rack_type;
    rackForm.aisle = rack.aisle ?? '';
    rackForm.shelf_count = rack.shelf_count;
    rackForm.bin_count = rack.bin_count;
    rackForm.description = rack.description ?? '';
    rackForm.display_order = rack.display_order;
    rackForm.status = rack.status;
    showRackForm.value = true;
}

function submitRack(): void {
    if (editingRack.value) {
        rackForm.put(routes.warehouseRackUpdate(props.warehouse.id, editingRack.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                showRackForm.value = false;
                editingRack.value = null;
            },
        });
    } else {
        rackForm.post(routes.warehouseRacksStore(props.warehouse.id), {
            preserveScroll: true,
            onSuccess: () => {
                showRackForm.value = false;
                rackForm.reset();
            },
        });
    }
}

async function deleteRack(rack: WarehouseRackRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Delete rack?',
        text: `Delete "${rack.rack_name}" (${rack.rack_code})?`,
        confirmButtonText: 'Delete',
        icon: 'warning',
    });
    if (!confirmed) return;

    router.delete(routes.warehouseRackDelete(props.warehouse.id, rack.id), {
        preserveScroll: true,
    });
}

async function handleToggleStatus(): Promise<void> {
    const nextStatus = props.warehouse.status === 'active' ? 'inactive' : 'active';
    const verb = nextStatus === 'active' ? 'Activate' : 'Deactivate';

    const confirmed = await confirmAction({
        title: `${verb} warehouse?`,
        text: `Are you sure you want to ${verb.toLowerCase()} "${props.warehouse.warehouse_name}"?`,
        confirmButtonText: verb,
        icon: 'question',
    });
    if (!confirmed) return;

    router.patch(
        routes.warehouseToggleStatus(props.warehouse.id),
        { status: nextStatus },
        { preserveScroll: true }
    );
}

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) showSuccessToast(flash.success);
        if (flash?.error) showErrorToast(flash.error);
    },
    { deep: true }
);
</script>

<template>
    <AppLayout :title="warehouse.warehouse_name" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader :title="warehouse.warehouse_name" :badge="warehouse.warehouse_code">
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="routes.warehouses"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                            Back to List
                        </Link>
                        <button
                            v-if="can.toggle_status"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            @click="handleToggleStatus"
                        >
                            <Power class="h-3.5 w-3.5" aria-hidden="true" />
                            {{ warehouse.status === 'active' ? 'Deactivate' : 'Activate' }}
                        </button>
                        <Link
                            v-if="can.update"
                            :href="routes.warehouseEdit(warehouse.id)"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                        >
                            <Edit3 class="h-3.5 w-3.5" aria-hidden="true" />
                            Edit Warehouse
                        </Link>
                    </div>
                </template>
            </PageHeader>

            <!-- Status & Type Banner -->
            <div class="flex flex-wrap items-center gap-2.5">
                <WarehouseStatusBadge :status="warehouse.status" />
                <WarehouseTypeBadge
                    :type="warehouse.warehouse_type"
                    :label="warehouse.warehouse_type_label"
                />
                <span
                    v-if="warehouse.is_default"
                    class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-700"
                >
                    <Star class="h-3.5 w-3.5 fill-blue-600 text-blue-600" aria-hidden="true" />
                    Default Warehouse
                </span>
            </div>

            <!-- Tabs Navigation -->
            <div class="border-b border-slate-200">
                <nav class="-mb-px flex gap-4 overflow-x-auto" aria-label="Warehouse detail tabs">
                    <button
                        v-for="tab in tabs"
                        :key="tab.key"
                        type="button"
                        class="inline-flex shrink-0 items-center gap-2 border-b-2 px-1 py-3 text-xs font-semibold transition-colors"
                        :class="
                            activeTab === tab.key
                                ? 'border-blue-700 text-blue-700'
                                : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'
                        "
                        @click="activeTab = tab.key"
                    >
                        <span>{{ tab.label }}</span>
                        <span
                            v-if="tab.count"
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-600"
                        >
                            {{ tab.count() }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- Tab 1: Overview -->
            <div v-if="activeTab === 'overview'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="space-y-6 lg:col-span-2">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-5">
                        <h2 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-3">
                            Warehouse Overview
                        </h2>

                        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3 text-sm">
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Warehouse Code</dt>
                                <dd class="mt-1 font-mono font-semibold text-blue-700">{{ warehouse.warehouse_code }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Warehouse Type</dt>
                                <dd class="mt-1 font-semibold text-slate-900">{{ warehouse.warehouse_type_label }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Display Order</dt>
                                <dd class="mt-1 text-slate-900">{{ warehouse.display_order }}</dd>
                            </div>
                        </dl>

                        <div v-if="warehouse.description" class="border-t border-slate-100 pt-4">
                            <h3 class="text-xs font-semibold text-slate-500 uppercase">Description</h3>
                            <p class="mt-1 text-sm text-slate-700 whitespace-pre-line">{{ warehouse.description }}</p>
                        </div>

                        <div class="grid grid-cols-1 gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
                            <div>
                                <h3 class="flex items-center gap-1.5 text-xs font-semibold text-slate-500 uppercase">
                                    <MapPin class="h-3.5 w-3.5" aria-hidden="true" />
                                    Address
                                </h3>
                                <p class="mt-1.5 text-sm text-slate-700">
                                    {{ warehouse.formatted_address || 'No address specified.' }}
                                </p>
                            </div>
                            <div>
                                <h3 class="flex items-center gap-1.5 text-xs font-semibold text-slate-500 uppercase">
                                    <Phone class="h-3.5 w-3.5" aria-hidden="true" />
                                    Contact
                                </h3>
                                <dl class="mt-1.5 space-y-1 text-xs text-slate-700">
                                    <div><strong>Person:</strong> {{ warehouse.contact_person || '—' }}</div>
                                    <div><strong>Phone:</strong> {{ warehouse.contact_number || '—' }}</div>
                                    <div><strong>Email:</strong> {{ warehouse.email || '—' }}</div>
                                </dl>
                            </div>
                        </div>

                        <div v-if="warehouse.remarks" class="border-t border-slate-100 pt-4">
                            <h3 class="text-xs font-semibold text-slate-500 uppercase">Remarks</h3>
                            <p class="mt-1 text-sm text-slate-700 whitespace-pre-line">{{ warehouse.remarks }}</p>
                        </div>
                    </div>
                </div>

                <div class="space-y-6">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-3">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Inventory Rules</h3>
                        <ul class="space-y-2 text-xs text-slate-700">
                            <li class="flex justify-between">
                                <span>Allow Stock Receipt</span>
                                <strong>{{ warehouse.allow_stock_receipt ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Allow Stock Issue</span>
                                <strong>{{ warehouse.allow_stock_issue ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Allow Stock Transfer</span>
                                <strong>{{ warehouse.allow_stock_transfer ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Allow Production Issue</span>
                                <strong>{{ warehouse.allow_production_issue ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Allow Finished Goods Storage</span>
                                <strong>{{ warehouse.allow_finished_goods_storage ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Allow Negative Stock</span>
                                <strong>{{ warehouse.allow_negative_stock ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Track Storage Locations</span>
                                <strong>{{ warehouse.track_storage_locations ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Track Rack / Shelf / Bin</span>
                                <strong>{{ warehouse.track_rack_shelf_bin ? 'Yes' : 'No' }}</strong>
                            </li>
                        </ul>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-2 text-xs text-slate-500">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Audit Trail</h3>
                        <p>
                            Created: {{ warehouse.created_at_formatted ?? '—' }}
                            <span v-if="warehouse.creator_name">by {{ warehouse.creator_name }}</span>
                        </p>
                        <p>
                            Updated: {{ warehouse.updated_at_formatted ?? '—' }}
                            <span v-if="warehouse.updater_name">by {{ warehouse.updater_name }}</span>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Storage Locations -->
            <div v-else-if="activeTab === 'storage-locations'" class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Storage Locations</h2>
                        <p class="text-xs text-slate-500">Zones, bays, floors, or staging areas within this warehouse.</p>
                    </div>
                    <button
                        v-if="can.update"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                        @click="openCreateLocation"
                    >
                        <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                        Add Storage Location
                    </button>
                </div>

                <!-- Inline Form -->
                <form
                    v-if="showLocationForm"
                    class="rounded-xl border border-blue-200 bg-blue-50/40 p-4 space-y-4"
                    @submit.prevent="submitLocation"
                >
                    <h3 class="text-xs font-bold text-slate-900 uppercase">
                        {{ editingLocation ? 'Edit Storage Location' : 'New Storage Location' }}
                    </h3>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Code *</label>
                            <input
                                v-model="locationForm.location_code"
                                type="text"
                                required
                                placeholder="ZONE-A"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-mono text-xs uppercase"
                            />
                            <p v-if="locationForm.errors.location_code" class="mt-1 text-xs text-rose-600">
                                {{ locationForm.errors.location_code }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Name *</label>
                            <input
                                v-model="locationForm.location_name"
                                type="text"
                                required
                                placeholder="Zone A - Raw Steel"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                            />
                            <p v-if="locationForm.errors.location_name" class="mt-1 text-xs text-rose-600">
                                {{ locationForm.errors.location_name }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Type</label>
                            <select
                                v-model="locationForm.location_type"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                            >
                                <option value="zone">Zone</option>
                                <option value="bay">Bay</option>
                                <option value="floor">Floor</option>
                                <option value="cold_room">Cold Room</option>
                                <option value="quarantine">Quarantine</option>
                                <option value="staging">Staging</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Status</label>
                            <select
                                v-model="locationForm.status"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                            >
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700"
                            @click="showLocationForm = false"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="locationForm.processing"
                            class="rounded-lg bg-blue-700 px-4 py-1.5 text-xs font-semibold text-white hover:bg-blue-800"
                        >
                            {{ locationForm.processing ? 'Saving...' : 'Save Location' }}
                        </button>
                    </div>
                </form>

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <div v-if="storageLocations.length === 0" class="px-6 py-12 text-center">
                        <Layers class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                        <p class="mt-2 text-sm font-semibold text-slate-900">No storage locations configured</p>
                        <p class="mt-1 text-xs text-slate-500">
                            Add storage zones, bays, or staging areas to organize this warehouse.
                        </p>
                    </div>
                    <table v-else class="min-w-full divide-y divide-slate-200 text-left text-xs">
                        <thead class="bg-slate-50 font-semibold text-slate-600 uppercase">
                            <tr>
                                <th class="px-4 py-3">Code</th>
                                <th class="px-4 py-3">Location Name</th>
                                <th class="px-4 py-3">Type</th>
                                <th class="px-4 py-3">Racks</th>
                                <th class="px-4 py-3">Status</th>
                                <th v-if="can.update" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="loc in storageLocations" :key="loc.id">
                                <td class="px-4 py-3 font-mono font-semibold text-blue-700">{{ loc.location_code }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ loc.location_name }}</td>
                                <td class="px-4 py-3 capitalize">{{ loc.location_type.replace('_', ' ') }}</td>
                                <td class="px-4 py-3">{{ loc.racks_count }}</td>
                                <td class="px-4 py-3"><WarehouseStatusBadge :status="loc.status" /></td>
                                <td v-if="can.update" class="px-4 py-3 text-right">
                                    <button
                                        type="button"
                                        class="mr-2 text-blue-700 hover:underline font-semibold"
                                        @click="openEditLocation(loc)"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        class="text-rose-600 hover:underline font-semibold"
                                        @click="deleteLocation(loc)"
                                    >
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab 3: Rack Management -->
            <div v-else-if="activeTab === 'rack-management'" class="space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900">Rack Management</h2>
                        <p class="text-xs text-slate-500">Racks, shelves, and bins assigned to this warehouse.</p>
                    </div>
                    <button
                        v-if="can.update"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                        @click="openCreateRack"
                    >
                        <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                        Add Rack
                    </button>
                </div>

                <form
                    v-if="showRackForm"
                    class="rounded-xl border border-blue-200 bg-blue-50/40 p-4 space-y-4"
                    @submit.prevent="submitRack"
                >
                    <h3 class="text-xs font-bold text-slate-900 uppercase">
                        {{ editingRack ? 'Edit Rack' : 'New Rack' }}
                    </h3>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Rack Code *</label>
                            <input
                                v-model="rackForm.rack_code"
                                type="text"
                                required
                                placeholder="RACK-01"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 font-mono text-xs uppercase"
                            />
                            <p v-if="rackForm.errors.rack_code" class="mt-1 text-xs text-rose-600">
                                {{ rackForm.errors.rack_code }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Rack Name *</label>
                            <input
                                v-model="rackForm.rack_name"
                                type="text"
                                required
                                placeholder="Pallet Rack A1"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                            />
                            <p v-if="rackForm.errors.rack_name" class="mt-1 text-xs text-rose-600">
                                {{ rackForm.errors.rack_name }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Storage Location</label>
                            <select
                                v-model="rackForm.storage_location_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                            >
                                <option value="">Unassigned</option>
                                <option
                                    v-for="loc in activeStorageLocations"
                                    :key="loc.id"
                                    :value="loc.id"
                                >
                                    {{ loc.location_code }} - {{ loc.location_name }}
                                </option>
                            </select>
                            <p v-if="rackForm.errors.storage_location_id" class="mt-1 text-xs text-rose-600">
                                {{ rackForm.errors.storage_location_id }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Aisle</label>
                            <input
                                v-model="rackForm.aisle"
                                type="text"
                                placeholder="A1"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Shelves / Bins</label>
                            <div class="mt-1 flex gap-1.5">
                                <input
                                    v-model.number="rackForm.shelf_count"
                                    type="number"
                                    min="1"
                                    class="w-1/2 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"
                                    title="Shelves"
                                />
                                <input
                                    v-model.number="rackForm.bin_count"
                                    type="number"
                                    min="1"
                                    class="w-1/2 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs"
                                    title="Bins"
                                />
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Status</label>
                            <select
                                v-model="rackForm.status"
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs"
                            >
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700"
                            @click="showRackForm = false"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="rackForm.processing"
                            class="rounded-lg bg-blue-700 px-4 py-1.5 text-xs font-semibold text-white hover:bg-blue-800"
                        >
                            {{ rackForm.processing ? 'Saving...' : 'Save Rack' }}
                        </button>
                    </div>
                </form>

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
                    <div v-if="racks.length === 0" class="px-6 py-12 text-center">
                        <Boxes class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                        <p class="mt-2 text-sm font-semibold text-slate-900">No racks configured</p>
                        <p class="mt-1 text-xs text-slate-500">
                            Add racks, shelves, or bins to track bin-level storage in this warehouse.
                        </p>
                    </div>
                    <table v-else class="min-w-full divide-y divide-slate-200 text-left text-xs">
                        <thead class="bg-slate-50 font-semibold text-slate-600 uppercase">
                            <tr>
                                <th class="px-4 py-3">Code</th>
                                <th class="px-4 py-3">Rack Name</th>
                                <th class="px-4 py-3">Storage Location</th>
                                <th class="px-4 py-3">Aisle</th>
                                <th class="px-4 py-3">Shelves / Bins</th>
                                <th class="px-4 py-3">Status</th>
                                <th v-if="can.update" class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="rack in racks" :key="rack.id">
                                <td class="px-4 py-3 font-mono font-semibold text-blue-700">{{ rack.rack_code }}</td>
                                <td class="px-4 py-3 font-semibold text-slate-900">{{ rack.rack_name }}</td>
                                <td class="px-4 py-3">
                                    {{ rack.storage_location ? `${rack.storage_location.location_code} - ${rack.storage_location.location_name}` : 'Unassigned' }}
                                </td>
                                <td class="px-4 py-3">{{ rack.aisle || '—' }}</td>
                                <td class="px-4 py-3">{{ rack.shelf_count }} / {{ rack.bin_count }}</td>
                                <td class="px-4 py-3"><WarehouseStatusBadge :status="rack.status" /></td>
                                <td v-if="can.update" class="px-4 py-3 text-right">
                                    <button
                                        type="button"
                                        class="mr-2 text-blue-700 hover:underline font-semibold"
                                        @click="openEditRack(rack)"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        class="text-rose-600 hover:underline font-semibold"
                                        @click="deleteRack(rack)"
                                    >
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab 4: Stock Overview -->
            <div v-else-if="activeTab === 'stock-overview'" class="rounded-xl border border-slate-200 bg-white shadow-xs">
                <div v-if="stockOverview.length === 0" class="px-6 py-14 text-center">
                    <Package class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 text-sm font-semibold text-slate-900">No stock recorded in this warehouse</p>
                    <p class="mt-1 text-xs text-slate-500">
                        Live inventory balances will appear here once items and stock receipts are recorded.
                    </p>
                </div>
                <div v-else class="overflow-x-auto p-4">
                    <pre class="text-xs text-slate-700">{{ stockOverview }}</pre>
                </div>
            </div>

            <!-- Tab 5: Stock Movement History -->
            <div v-else-if="activeTab === 'stock-movements'" class="rounded-xl border border-slate-200 bg-white shadow-xs">
                <div v-if="stockMovements.length === 0" class="px-6 py-14 text-center">
                    <History class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 text-sm font-semibold text-slate-900">No stock movement history</p>
                    <p class="mt-1 text-xs text-slate-500">
                        Receipts, issues, transfers, and adjustments for this warehouse will be listed here.
                    </p>
                </div>
                <div v-else class="overflow-x-auto p-4">
                    <pre class="text-xs text-slate-700">{{ stockMovements }}</pre>
                </div>
            </div>

            <!-- Tab 6: Activity History -->
            <div v-else-if="activeTab === 'activity-history'" class="rounded-xl border border-slate-200 bg-white shadow-xs overflow-hidden">
                <div v-if="activityLogs.length === 0" class="px-6 py-14 text-center">
                    <Activity class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 text-sm font-semibold text-slate-900">No activity logs yet</p>
                </div>
                <div v-else class="divide-y divide-slate-100">
                    <div
                        v-for="log in activityLogs"
                        :key="log.id"
                        class="flex flex-col gap-1 px-6 py-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 font-mono text-[11px] font-semibold text-slate-700 uppercase">
                                    {{ log.action.replace(/_/g, ' ') }}
                                </span>
                                <span class="text-xs font-semibold text-slate-900">
                                    {{ log.description }}
                                </span>
                            </div>
                            <p class="mt-1 text-[11px] text-slate-500">
                                Performed by {{ log.performer_name ?? 'System' }}
                            </p>
                        </div>
                        <span class="shrink-0 text-xs text-slate-500">
                            {{ log.created_at_formatted ?? '—' }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
