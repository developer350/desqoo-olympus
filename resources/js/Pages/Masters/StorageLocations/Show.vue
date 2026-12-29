<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import {
    Activity,
    ArrowLeft,
    Boxes,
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
import StorageLocationStatusBadge from '@/Components/StorageLocations/StorageLocationStatusBadge.vue';
import StorageLocationTypeBadge from '@/Components/StorageLocations/StorageLocationTypeBadge.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    confirmAction,
    showErrorToast,
    showSuccessToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    StorageLocationActivityLog,
    StorageLocationCapacityOverview,
    StorageLocationRecord,
} from '@/types/storage-locations';
import type { WarehouseRackRecord } from '@/types/warehouses';

type TabKey =
    | 'overview'
    | 'children'
    | 'racks'
    | 'items'
    | 'capacity'
    | 'activity';

const props = defineProps<{
    storageLocation: StorageLocationRecord;
    childLocations: StorageLocationRecord[];
    racks: WarehouseRackRecord[];
    availableRacks: Array<{
        id: number;
        rack_code: string;
        rack_name: string;
        rack_type: string;
        aisle: string | null;
        status: string;
    }>;
    storedItems: Array<Record<string, unknown>>;
    capacityOverview: StorageLocationCapacityOverview;
    activityLogs: StorageLocationActivityLog[];
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Storage Location Master', href: routes.storageLocations },
    { label: props.storageLocation.location_name },
];

const activeTab = ref<TabKey>('overview');
const selectedRackId = ref('');
const assigningRack = ref(false);

const tabs: Array<{ key: TabKey; label: string; count?: number }> = [
    { key: 'overview', label: 'Overview' },
    {
        key: 'children',
        label: 'Child Locations',
        count: props.childLocations.length,
    },
    { key: 'racks', label: 'Racks', count: props.racks.length },
    { key: 'items', label: 'Stored Items', count: props.storedItems.length },
    { key: 'capacity', label: 'Capacity Overview' },
    {
        key: 'activity',
        label: 'Activity History',
        count: props.activityLogs.length,
    },
];

async function handleToggleStatus(): Promise<void> {
    const nextStatus =
        props.storageLocation.status === 'active' ? 'inactive' : 'active';
    const ok = await confirmAction({
        title: `${nextStatus === 'active' ? 'Activate' : 'Deactivate'} Storage Location?`,
        text: `Change status of "${props.storageLocation.location_name}" to ${nextStatus}?`,
        confirmButtonText: nextStatus === 'active' ? 'Activate' : 'Deactivate',
        tone: nextStatus === 'active' ? 'primary' : 'warning',
    });
    if (!ok) return;

    router.patch(
        routes.storageLocationToggleStatus(props.storageLocation.id),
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
        title: 'Delete Storage Location?',
        text: `Delete "${props.storageLocation.location_name}" (${props.storageLocation.location_code})?`,
        confirmButtonText: 'Delete',
        tone: 'danger',
    });
    if (!ok) return;

    router.delete(routes.storageLocationDelete(props.storageLocation.id), {
        onSuccess: () => showSuccessToast('Storage location deleted.'),
        onError: (e) =>
            showErrorToast(
                Object.values(e)[0] ?? 'Cannot delete this storage location.'
            ),
    });
}

function handleAssignRack(): void {
    if (!selectedRackId.value) return;
    assigningRack.value = true;
    router.post(
        routes.storageLocationRacksStore(props.storageLocation.id),
        { rack_id: Number(selectedRackId.value) },
        {
            preserveScroll: true,
            onSuccess: () => {
                selectedRackId.value = '';
                showSuccessToast('Rack assigned to storage location.');
            },
            onError: (e) =>
                showErrorToast(Object.values(e)[0] ?? 'Failed to assign rack.'),
            onFinish: () => {
                assigningRack.value = false;
            },
        }
    );
}

async function handleUnassignRack(rack: WarehouseRackRecord): Promise<void> {
    const ok = await confirmAction({
        title: 'Unassign Rack?',
        text: `Remove rack "${rack.rack_name}" (${rack.rack_code}) from this storage location?`,
        confirmButtonText: 'Unassign',
        tone: 'warning',
    });
    if (!ok) return;

    router.delete(
        routes.storageLocationRackDelete(props.storageLocation.id, rack.id),
        {
            preserveScroll: true,
            onSuccess: () => showSuccessToast('Rack unassigned.'),
            onError: (e) =>
                showErrorToast(
                    Object.values(e)[0] ?? 'Failed to unassign rack.'
                ),
        }
    );
}
</script>

<template>
    <AppLayout :title="storageLocation.location_name" :breadcrumbs="breadcrumbs">
        <div class="space-y-5">
            <PageHeader
                :title="storageLocation.location_name"
                :badge="storageLocation.location_code"
                subtitle="Storage location configuration, hierarchy, racks, and activity."
            >
                <template #actions>
                    <Link
                        :href="routes.storageLocations"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        Back to List
                    </Link>
                    <button
                        v-if="can.toggle_status"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        @click="handleToggleStatus"
                    >
                        <Power class="h-3.5 w-3.5" aria-hidden="true" />
                        {{ storageLocation.status === 'active' ? 'Deactivate' : 'Activate' }}
                    </button>
                    <Link
                        v-if="can.update"
                        :href="routes.storageLocationEdit(storageLocation.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                    >
                        <Edit3 class="h-3.5 w-3.5" aria-hidden="true" />
                        Edit Location
                    </Link>
                    <button
                        v-if="can.delete"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                        @click="handleDelete"
                    >
                        <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                        Delete
                    </button>
                </template>
            </PageHeader>

            <!-- Context Pills -->
            <div class="flex flex-wrap items-center gap-2">
                <StorageLocationStatusBadge :status="storageLocation.status" />
                <StorageLocationTypeBadge
                    :type="storageLocation.location_type"
                    :label="storageLocation.location_type_label"
                />
                <Link
                    v-if="storageLocation.warehouse"
                    :href="routes.warehouseShow(storageLocation.warehouse.id)"
                    class="rounded-md border border-slate-200 bg-white px-2.5 py-0.5 text-xs font-medium text-slate-700 hover:border-blue-300 hover:text-blue-700"
                >
                    Warehouse: {{ storageLocation.warehouse.warehouse_code }} — {{ storageLocation.warehouse.warehouse_name }}
                </Link>
                <Link
                    v-if="storageLocation.parent"
                    :href="routes.storageLocationShow(storageLocation.parent.id)"
                    class="rounded-md border border-slate-200 bg-white px-2.5 py-0.5 text-xs font-medium text-slate-700 hover:border-blue-300 hover:text-blue-700"
                >
                    Parent: {{ storageLocation.parent.location_code }} — {{ storageLocation.parent.location_name }}
                </Link>
            </div>

            <!-- 6-Tab Navigation -->
            <div class="border-b border-slate-200">
                <nav
                    class="-mb-px flex gap-6 overflow-x-auto"
                    role="tablist"
                    aria-label="Storage location sections"
                >
                    <button
                        v-for="tab in tabs"
                        :key="tab.key"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.key"
                        class="shrink-0 border-b-2 px-1 py-3 text-xs font-semibold transition"
                        :class="
                            activeTab === tab.key
                                ? 'border-blue-700 text-blue-700'
                                : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'
                        "
                        @click="activeTab = tab.key"
                    >
                        {{ tab.label }}
                        <span
                            v-if="tab.count !== undefined"
                            class="ml-1.5 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] tabular-nums text-slate-600"
                        >
                            {{ tab.count }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- Tab 1: Overview -->
            <div v-if="activeTab === 'overview'" class="grid grid-cols-1 gap-5 lg:grid-cols-3">
                <div class="space-y-5 lg:col-span-2">
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 class="text-sm font-bold text-slate-900">
                            Identification &amp; Hierarchy
                        </h3>
                        <dl class="mt-4 grid grid-cols-1 gap-4 text-xs sm:grid-cols-2">
                            <div>
                                <dt class="text-slate-500">Zone Code</dt>
                                <dd class="mt-1 font-semibold text-slate-900">
                                    {{ storageLocation.zone_code || '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Aisle / Row</dt>
                                <dd class="mt-1 font-semibold text-slate-900">
                                    {{ [storageLocation.aisle, storageLocation.row].filter(Boolean).join(' / ') || '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Area Name</dt>
                                <dd class="mt-1 font-semibold text-slate-900">
                                    {{ storageLocation.area_name || '—' }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Display Order</dt>
                                <dd class="mt-1 font-semibold tabular-nums text-slate-900">
                                    {{ storageLocation.display_order }}
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-slate-500">Description</dt>
                                <dd class="mt-1 text-slate-700">
                                    {{ storageLocation.description || '—' }}
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-slate-500">Remarks</dt>
                                <dd class="mt-1 text-slate-700">
                                    {{ storageLocation.remarks || '—' }}
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 class="text-sm font-bold text-slate-900">
                            Storage Operation Rules
                        </h3>
                        <div class="mt-4 grid grid-cols-1 gap-3 text-xs sm:grid-cols-3">
                            <div
                                v-for="rule in [
                                    { label: 'Stock Receipt', allowed: storageLocation.allow_stock_receipt },
                                    { label: 'Stock Issue', allowed: storageLocation.allow_stock_issue },
                                    { label: 'Stock Transfer', allowed: storageLocation.allow_stock_transfer },
                                    { label: 'Production Issue', allowed: storageLocation.allow_production_issue },
                                    { label: 'Finished Goods', allowed: storageLocation.allow_finished_goods },
                                    { label: 'Mixed Items', allowed: storageLocation.allow_mixed_items },
                                ]"
                                :key="rule.label"
                                class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2"
                            >
                                <span class="font-medium text-slate-700">{{ rule.label }}</span>
                                <span
                                    class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                    :class="
                                        rule.allowed
                                            ? 'bg-emerald-50 text-emerald-700'
                                            : 'bg-slate-100 text-slate-500'
                                    "
                                >
                                    {{ rule.allowed ? 'Allowed' : 'No' }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="space-y-5">
                    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                        <h3 class="text-sm font-bold text-slate-900">Audit Trail</h3>
                        <dl class="mt-3 space-y-2.5 text-xs">
                            <div>
                                <dt class="text-slate-500">Created By</dt>
                                <dd class="font-semibold text-slate-900">
                                    {{ storageLocation.created_by?.name ?? 'System' }}
                                    <span class="block font-normal text-slate-500">
                                        {{ storageLocation.created_at_formatted ?? '—' }}
                                    </span>
                                </dd>
                            </div>
                            <div>
                                <dt class="text-slate-500">Last Updated By</dt>
                                <dd class="font-semibold text-slate-900">
                                    {{ storageLocation.updated_by?.name ?? 'System' }}
                                    <span class="block font-normal text-slate-500">
                                        {{ storageLocation.updated_at_formatted ?? '—' }}
                                    </span>
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Child Locations -->
            <div
                v-else-if="activeTab === 'children'"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
            >
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900">Child Locations</h3>
                    <Link
                        v-if="can.create"
                        :href="`${routes.storageLocationsCreate}?warehouse_id=${storageLocation.warehouse_id}&parent_location_id=${storageLocation.id}`"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-800"
                    >
                        <Plus class="h-3.5 w-3.5" aria-hidden="true" />
                        Add Child Location
                    </Link>
                </div>

                <div
                    v-if="childLocations.length === 0"
                    class="py-10 text-center text-xs text-slate-500"
                >
                    <Layers class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 font-semibold text-slate-700">No child locations</p>
                    <p class="mt-1">Create a child location under this parent to build a hierarchy.</p>
                </div>

                <div v-else class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                        <thead class="bg-slate-50 font-semibold text-slate-600">
                            <tr>
                                <th class="px-3 py-2">Code</th>
                                <th class="px-3 py-2">Name</th>
                                <th class="px-3 py-2">Type</th>
                                <th class="px-3 py-2">Zone</th>
                                <th class="px-3 py-2 text-right">Racks</th>
                                <th class="px-3 py-2">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="child in childLocations" :key="child.id">
                                <td class="px-3 py-2 font-mono font-semibold text-blue-700">
                                    <Link :href="routes.storageLocationShow(child.id)" class="hover:underline">
                                        {{ child.location_code }}
                                    </Link>
                                </td>
                                <td class="px-3 py-2 font-medium text-slate-900">
                                    {{ child.location_name }}
                                </td>
                                <td class="px-3 py-2">
                                    <StorageLocationTypeBadge
                                        :type="child.location_type"
                                        :label="child.location_type_label"
                                    />
                                </td>
                                <td class="px-3 py-2 text-slate-600">{{ child.zone_code || '—' }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">{{ child.racks_count }}</td>
                                <td class="px-3 py-2">
                                    <StorageLocationStatusBadge :status="child.status" />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab 3: Racks -->
            <div
                v-else-if="activeTab === 'racks'"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-sm font-bold text-slate-900">Assigned Racks</h3>
                    <div
                        v-if="can.update && availableRacks.length > 0"
                        class="flex items-center gap-2"
                    >
                        <select
                            v-model="selectedRackId"
                            aria-label="Select rack to assign"
                            class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-700 focus:border-blue-600 focus:outline-none"
                        >
                            <option value="">Select warehouse rack...</option>
                            <option
                                v-for="rack in availableRacks"
                                :key="rack.id"
                                :value="String(rack.id)"
                            >
                                {{ rack.rack_code }} — {{ rack.rack_name }}
                            </option>
                        </select>
                        <button
                            type="button"
                            :disabled="!selectedRackId || assigningRack"
                            class="rounded-lg bg-blue-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-800 disabled:opacity-50"
                            @click="handleAssignRack"
                        >
                            {{ assigningRack ? 'Assigning...' : 'Assign Rack' }}
                        </button>
                    </div>
                </div>

                <div
                    v-if="racks.length === 0"
                    class="py-10 text-center text-xs text-slate-500"
                >
                    <Boxes class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 font-semibold text-slate-700">No racks assigned</p>
                    <p class="mt-1">Assign racks from the same warehouse to this storage location.</p>
                </div>

                <div v-else class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                        <thead class="bg-slate-50 font-semibold text-slate-600">
                            <tr>
                                <th class="px-3 py-2">Rack Code</th>
                                <th class="px-3 py-2">Rack Name</th>
                                <th class="px-3 py-2">Type</th>
                                <th class="px-3 py-2">Aisle</th>
                                <th class="px-3 py-2 text-right">Shelves / Bins</th>
                                <th class="px-3 py-2">Status</th>
                                <th v-if="can.update" class="px-3 py-2 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="rack in racks" :key="rack.id">
                                <td class="px-3 py-2 font-mono font-semibold text-blue-700">
                                    {{ rack.rack_code }}
                                </td>
                                <td class="px-3 py-2 font-medium text-slate-900">
                                    {{ rack.rack_name }}
                                </td>
                                <td class="px-3 py-2 text-slate-600">{{ rack.rack_type }}</td>
                                <td class="px-3 py-2 text-slate-600">{{ rack.aisle || '—' }}</td>
                                <td class="px-3 py-2 text-right tabular-nums">
                                    {{ rack.shelf_count }} / {{ rack.bin_count }}
                                </td>
                                <td class="px-3 py-2">
                                    <StorageLocationStatusBadge
                                        :status="rack.status === 'active' ? 'active' : 'inactive'"
                                    />
                                </td>
                                <td v-if="can.update" class="px-3 py-2 text-right">
                                    <button
                                        type="button"
                                        class="text-xs font-semibold text-rose-600 hover:underline"
                                        @click="handleUnassignRack(rack)"
                                    >
                                        Unassign
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab 4: Stored Items -->
            <div
                v-else-if="activeTab === 'items'"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
            >
                <h3 class="text-sm font-bold text-slate-900">Stored Items</h3>
                <div
                    v-if="storedItems.length === 0"
                    class="py-10 text-center text-xs text-slate-500"
                >
                    <Package class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 font-semibold text-slate-700">
                        No stored items in this location
                    </p>
                    <p class="mt-1">
                        Live item balances will appear here once the Inventory module is active and stock is received.
                    </p>
                </div>
            </div>

            <!-- Tab 5: Capacity Overview -->
            <div
                v-else-if="activeTab === 'capacity'"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
            >
                <h3 class="text-sm font-bold text-slate-900">Capacity Overview</h3>
                <div
                    v-if="!capacityOverview.capacity_tracking"
                    class="py-10 text-center text-xs text-slate-500"
                >
                    <Gauge class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 font-semibold text-slate-700">
                        Capacity tracking is disabled
                    </p>
                    <p class="mt-1">
                        Enable Capacity Tracking in location settings to define maximum capacity and UOM.
                    </p>
                </div>
                <div v-else class="mt-4 space-y-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="rounded-lg border border-slate-200 p-3.5 text-xs">
                            <span class="text-slate-500">Maximum Capacity</span>
                            <div class="mt-1 text-base font-bold tabular-nums text-slate-900">
                                {{ capacityOverview.maximum_capacity }}
                                {{ capacityOverview.capacity_unit?.unit_symbol ?? '' }}
                            </div>
                        </div>
                        <div class="rounded-lg border border-slate-200 p-3.5 text-xs">
                            <span class="text-slate-500">Current Utilization</span>
                            <div class="mt-1 text-base font-bold tabular-nums text-slate-900">
                                {{ capacityOverview.current_utilization }}
                                {{ capacityOverview.capacity_unit?.unit_symbol ?? '' }}
                            </div>
                        </div>
                        <div class="rounded-lg border border-slate-200 p-3.5 text-xs">
                            <span class="text-slate-500">Available Capacity</span>
                            <div class="mt-1 text-base font-bold tabular-nums text-emerald-700">
                                {{ capacityOverview.available_capacity ?? '—' }}
                                {{ capacityOverview.capacity_unit?.unit_symbol ?? '' }}
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="flex justify-between text-xs text-slate-600">
                            <span>Utilization</span>
                            <span class="font-semibold tabular-nums">
                                {{ capacityOverview.utilization_percent ?? 0 }}%
                            </span>
                        </div>
                        <div class="mt-1.5 h-2.5 w-full overflow-hidden rounded-full bg-slate-100">
                            <div
                                class="h-full rounded-full bg-blue-700 transition-all"
                                :style="{ width: `${capacityOverview.utilization_percent ?? 0}%` }"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 6: Activity History -->
            <div
                v-else-if="activeTab === 'activity'"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
            >
                <h3 class="text-sm font-bold text-slate-900">Activity History</h3>
                <div
                    v-if="activityLogs.length === 0"
                    class="py-10 text-center text-xs text-slate-500"
                >
                    <History class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 font-semibold text-slate-700">No activity recorded yet</p>
                </div>
                <ul v-else class="mt-4 divide-y divide-slate-100">
                    <li
                        v-for="log in activityLogs"
                        :key="log.id"
                        class="flex items-start justify-between gap-4 py-3 text-xs"
                    >
                        <div class="flex items-start gap-2.5">
                            <Activity class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
                            <div>
                                <span class="mr-2 rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-slate-700">
                                    {{ log.action }}
                                </span>
                                <span class="text-slate-800">{{ log.description }}</span>
                                <div class="mt-0.5 text-[11px] text-slate-500">
                                    By {{ log.performer_name }}
                                </div>
                            </div>
                        </div>
                        <span class="shrink-0 text-[11px] text-slate-400">
                            {{ log.created_at_formatted }}
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
