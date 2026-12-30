<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Boxes,
    CheckCircle2,
    Edit3,
    Factory,
    History,
    Package,
    Power,
    Trash2,
    XCircle,
} from 'lucide-vue-next';
import ItemTypeStatusBadge from '@/Components/ItemTypes/ItemTypeStatusBadge.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    confirmAction,
    showErrorToast,
    showSuccessToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type {
    ItemTypeActivityLog,
    ItemTypeRecord,
} from '@/types/item-types';
import type { BreadcrumbItem } from '@/types/navigation';

type TabKey =
    | 'overview'
    | 'inventory'
    | 'production'
    | 'linked_items'
    | 'activity';

const props = defineProps<{
    itemType: ItemTypeRecord;
    linkedItems: Array<Record<string, unknown>>;
    activityLogs: ItemTypeActivityLog[];
    can: {
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Item Type Master', href: routes.itemTypes },
    { label: props.itemType.item_type_name },
];

const activeTab = ref<TabKey>('overview');

const tabs: Array<{ key: TabKey; label: string; count?: number }> = [
    { key: 'overview', label: 'Overview' },
    { key: 'inventory', label: 'Inventory Configuration' },
    { key: 'production', label: 'Production Configuration' },
    {
        key: 'linked_items',
        label: 'Linked Items',
        count: props.itemType.linked_items_count ?? props.linkedItems.length,
    },
    {
        key: 'activity',
        label: 'Activity History',
        count: props.activityLogs.length,
    },
];

function onTabKeydown(event: KeyboardEvent, currentIndex: number): void {
    let nextIndex: number | null = null;
    if (event.key === 'ArrowRight') {
        nextIndex = (currentIndex + 1) % tabs.length;
    } else if (event.key === 'ArrowLeft') {
        nextIndex = (currentIndex - 1 + tabs.length) % tabs.length;
    } else if (event.key === 'Home') {
        nextIndex = 0;
    } else if (event.key === 'End') {
        nextIndex = tabs.length - 1;
    }

    if (nextIndex !== null) {
        event.preventDefault();
        const nextTab = tabs[nextIndex];
        activeTab.value = nextTab.key;
        document.getElementById(`item-type-tab-${nextTab.key}`)?.focus();
    }
}

const inventoryRules: Array<{
    key: keyof ItemTypeRecord;
    label: string;
    description: string;
}> = [
    {
        key: 'maintain_stock',
        label: 'Maintain Stock',
        description: 'Track inventory balances and stock ledger entries.',
    },
    {
        key: 'allow_purchase',
        label: 'Allow Purchase',
        description: 'Items can be procured via purchase orders and GRNs.',
    },
    {
        key: 'allow_production',
        label: 'Allow Production',
        description: 'Items can be manufactured via production orders.',
    },
    {
        key: 'allow_stock_issue',
        label: 'Allow Stock Issue',
        description: 'Stock can be issued for production or internal consumption.',
    },
    {
        key: 'allow_stock_transfer',
        label: 'Allow Stock Transfer',
        description: 'Stock can be transferred between warehouses, locations, or racks.',
    },
    {
        key: 'allow_stock_adjustment',
        label: 'Allow Stock Adjustment',
        description: 'Stock quantities can be adjusted during cycle counts or write-offs.',
    },
    {
        key: 'allow_negative_stock',
        label: 'Allow Negative Stock',
        description: 'Allow stock issues even when on-hand quantity is below zero.',
    },
    {
        key: 'track_batch_lot',
        label: 'Track Batch / Lot',
        description: 'Enforce batch or lot tracking on receipts and issues.',
    },
];

const productionRules: Array<{
    key: keyof ItemTypeRecord;
    label: string;
    description: string;
}> = [
    {
        key: 'can_be_produced',
        label: 'Can Be Produced',
        description: 'Items can be manufactured as production output.',
    },
    {
        key: 'can_be_used_in_production',
        label: 'Can Be Used in Production',
        description: 'Items can be consumed during production runs.',
    },
    {
        key: 'can_be_dispatched',
        label: 'Can Be Dispatched',
        description: 'Items can be picked and dispatched to customers.',
    },
];

async function handleToggleStatus(): Promise<void> {
    const nextStatus =
        props.itemType.status === 'active' ? 'inactive' : 'active';
    const ok = await confirmAction({
        title: `${nextStatus === 'active' ? 'Activate' : 'Deactivate'} Item Type?`,
        text: `Change status of "${props.itemType.item_type_name}" to ${nextStatus}?`,
        confirmButtonText: nextStatus === 'active' ? 'Activate' : 'Deactivate',
        tone: nextStatus === 'active' ? 'primary' : 'warning',
    });
    if (!ok) return;

    router.patch(
        routes.itemTypeToggleStatus(props.itemType.id),
        { status: nextStatus },
        {
            preserveScroll: true,
            onSuccess: () => showSuccessToast('Item type status updated.'),
            onError: (e) =>
                showErrorToast(Object.values(e)[0] ?? 'Status update failed.'),
        }
    );
}

async function handleDelete(): Promise<void> {
    const ok = await confirmAction({
        title: 'Delete Item Type?',
        text: `Delete "${props.itemType.item_type_name}" (${props.itemType.item_type_code})?`,
        confirmButtonText: 'Delete',
        tone: 'danger',
    });
    if (!ok) return;

    router.delete(routes.itemTypeDelete(props.itemType.id), {
        onSuccess: () => showSuccessToast('Item type deleted.'),
        onError: (e) =>
            showErrorToast(
                Object.values(e)[0] ?? 'Cannot delete this item type.'
            ),
    });
}
</script>

<template>
    <AppLayout :title="itemType.item_type_name" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                :title="itemType.item_type_name"
                :description="`Type Code: ${itemType.item_type_code}`"
            >
                <template #actions>
                    <Link
                        :href="routes.itemTypes"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" />
                        Back to List
                    </Link>
                    <button
                        v-if="can.toggle_status"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        @click="handleToggleStatus"
                    >
                        <Power class="h-4 w-4" />
                        {{
                            itemType.status === 'active'
                                ? 'Deactivate'
                                : 'Activate'
                        }}
                    </button>
                    <Link
                        v-if="can.update"
                        :href="routes.itemTypeEdit(itemType.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                    >
                        <Edit3 class="h-4 w-4" />
                        Edit
                    </Link>
                    <button
                        v-if="can.delete"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100"
                        @click="handleDelete"
                    >
                        <Trash2 class="h-4 w-4" />
                        Delete
                    </button>
                </template>
            </PageHeader>

            <!-- Summary Banner -->
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                <div class="flex items-center gap-3">
                    <span
                        class="h-10 w-10 rounded-xl ring-1 ring-slate-200"
                        :style="{ backgroundColor: itemType.status_color }"
                    />
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="font-mono text-sm font-bold text-slate-900">
                                {{ itemType.item_type_code }}
                            </span>
                            <ItemTypeStatusBadge :status="itemType.status" />
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Display Order: {{ itemType.display_order }}
                            <span v-if="itemType.system_key" class="ml-2">
                                &bull; System Key:
                                <span class="font-mono">{{ itemType.system_key }}</span>
                            </span>
                        </p>
                    </div>
                </div>

                <div class="text-right text-xs text-slate-500">
                    <div>
                        Created by {{ itemType.creator_name ?? 'System' }} on
                        {{ itemType.created_at_formatted ?? '-' }}
                    </div>
                    <div class="mt-0.5">
                        Last updated by {{ itemType.updater_name ?? 'System' }} on
                        {{ itemType.updated_at_formatted ?? '-' }}
                    </div>
                </div>
            </div>

            <!-- Tabs -->
            <div class="border-b border-slate-200">
                <nav
                    class="-mb-px flex flex-wrap gap-6"
                    role="tablist"
                    aria-label="Item type details"
                >
                    <button
                        v-for="(tab, idx) in tabs"
                        :id="`item-type-tab-${tab.key}`"
                        :key="tab.key"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.key"
                        :aria-controls="`item-type-panel-${tab.key}`"
                        :tabindex="activeTab === tab.key ? 0 : -1"
                        class="border-b-2 px-1 py-3 text-sm font-medium whitespace-nowrap transition"
                        :class="
                            activeTab === tab.key
                                ? 'border-blue-600 text-blue-600'
                                : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'
                        "
                        @click="activeTab = tab.key"
                        @keydown="onTabKeydown($event, idx)"
                    >
                        {{ tab.label }}
                        <span
                            v-if="tab.count !== undefined"
                            class="ml-1.5 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600"
                        >
                            {{ tab.count }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- Tab 1: Overview -->
            <div
                v-if="activeTab === 'overview'"
                id="item-type-panel-overview"
                role="tabpanel"
                aria-labelledby="item-type-tab-overview"
                tabindex="0"
                class="grid grid-cols-1 gap-6 lg:grid-cols-2"
            >
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                    <h3 class="text-sm font-semibold text-slate-900">
                        Classification Details
                    </h3>
                    <dl class="mt-4 divide-y divide-slate-100 text-sm">
                        <div class="flex justify-between py-2.5">
                            <dt class="text-slate-500">Type Code</dt>
                            <dd class="font-mono font-semibold text-slate-900">
                                {{ itemType.item_type_code }}
                            </dd>
                        </div>
                        <div class="flex justify-between py-2.5">
                            <dt class="text-slate-500">Item Type Name</dt>
                            <dd class="font-medium text-slate-900">
                                {{ itemType.item_type_name }}
                            </dd>
                        </div>
                        <div class="flex justify-between py-2.5">
                            <dt class="text-slate-500">Status Color</dt>
                            <dd class="flex items-center gap-2 font-mono text-xs text-slate-700">
                                <span
                                    class="h-3.5 w-3.5 rounded-full ring-1 ring-slate-300"
                                    :style="{ backgroundColor: itemType.status_color }"
                                />
                                {{ itemType.status_color }}
                            </dd>
                        </div>
                        <div class="flex justify-between py-2.5">
                            <dt class="text-slate-500">Display Order</dt>
                            <dd class="text-slate-900">
                                {{ itemType.display_order }}
                            </dd>
                        </div>
                        <div class="flex justify-between py-2.5">
                            <dt class="text-slate-500">Linked Items</dt>
                            <dd class="font-semibold text-slate-900">
                                {{ itemType.linked_items_count }}
                            </dd>
                        </div>
                        <div class="flex justify-between py-2.5">
                            <dt class="text-slate-500">Status</dt>
                            <dd>
                                <ItemTypeStatusBadge :status="itemType.status" />
                            </dd>
                        </div>
                    </dl>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
                    <h3 class="text-sm font-semibold text-slate-900">
                        Description &amp; Remarks
                    </h3>
                    <div class="mt-4 space-y-4 text-sm">
                        <div>
                            <div class="text-xs font-medium text-slate-500 uppercase">
                                Description
                            </div>
                            <p class="mt-1 whitespace-pre-line text-slate-800">
                                {{
                                    itemType.description ||
                                    'No description provided.'
                                }}
                            </p>
                        </div>
                        <div>
                            <div class="text-xs font-medium text-slate-500 uppercase">
                                Remarks
                            </div>
                            <p class="mt-1 whitespace-pre-line text-slate-800">
                                {{ itemType.remarks || 'No remarks.' }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Inventory Configuration -->
            <div
                v-if="activeTab === 'inventory'"
                id="item-type-panel-inventory"
                role="tabpanel"
                aria-labelledby="item-type-tab-inventory"
                tabindex="0"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
            >
                <div class="flex items-center gap-2">
                    <Boxes class="h-4 w-4 text-blue-600" />
                    <h3 class="text-sm font-semibold text-slate-900">
                        Inventory Behavior &amp; Tracking
                    </h3>
                </div>
                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div
                        v-for="rule in inventoryRules"
                        :key="rule.key"
                        class="flex items-start justify-between gap-3 rounded-lg border border-slate-200 p-3.5"
                    >
                        <div>
                            <div class="text-sm font-medium text-slate-900">
                                {{ rule.label }}
                            </div>
                            <div class="mt-0.5 text-xs text-slate-500">
                                {{ rule.description }}
                            </div>
                        </div>
                        <span
                            v-if="itemType[rule.key]"
                            class="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5" />
                            Enabled
                        </span>
                        <span
                            v-else
                            class="inline-flex shrink-0 items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-500"
                        >
                            <XCircle class="h-3.5 w-3.5" />
                            Disabled
                        </span>
                    </div>
                </div>
            </div>

            <!-- Tab 3: Production Configuration -->
            <div
                v-if="activeTab === 'production'"
                id="item-type-panel-production"
                role="tabpanel"
                aria-labelledby="item-type-tab-production"
                tabindex="0"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
            >
                <div class="flex items-center gap-2">
                    <Factory class="h-4 w-4 text-blue-600" />
                    <h3 class="text-sm font-semibold text-slate-900">
                        Production &amp; Dispatch Rules
                    </h3>
                </div>
                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div
                        v-for="rule in productionRules"
                        :key="rule.key"
                        class="flex items-start justify-between gap-3 rounded-lg border border-slate-200 p-3.5"
                    >
                        <div>
                            <div class="text-sm font-medium text-slate-900">
                                {{ rule.label }}
                            </div>
                            <div class="mt-0.5 text-xs text-slate-500">
                                {{ rule.description }}
                            </div>
                        </div>
                        <span
                            v-if="itemType[rule.key]"
                            class="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5" />
                            Enabled
                        </span>
                        <span
                            v-else
                            class="inline-flex shrink-0 items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-500"
                        >
                            <XCircle class="h-3.5 w-3.5" />
                            Disabled
                        </span>
                    </div>
                </div>
            </div>

            <!-- Tab 4: Linked Items -->
            <div
                v-if="activeTab === 'linked_items'"
                id="item-type-panel-linked_items"
                role="tabpanel"
                aria-labelledby="item-type-tab-linked_items"
                tabindex="0"
                class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs"
            >
                <div v-if="linkedItems.length === 0" class="py-8 text-center">
                    <Package class="mx-auto h-10 w-10 text-slate-300" />
                    <h3 class="mt-3 text-sm font-semibold text-slate-900">
                        No Linked Items
                    </h3>
                    <p class="mt-1 text-xs text-slate-500">
                        No items are currently assigned to this item type.
                    </p>
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-3 py-2 text-left font-semibold text-slate-600">
                                    ID
                                </th>
                                <th class="px-3 py-2 text-left font-semibold text-slate-600">
                                    Item Code
                                </th>
                                <th class="px-3 py-2 text-left font-semibold text-slate-600">
                                    Item Name
                                </th>
                                <th class="px-3 py-2 text-left font-semibold text-slate-600">
                                    Status
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="(row, idx) in linkedItems" :key="String(row.id ?? idx)">
                                <td class="px-3 py-2 font-mono text-slate-700">
                                    {{ row.id ?? idx + 1 }}
                                </td>
                                <td class="px-3 py-2 font-mono font-medium text-slate-900">
                                    {{ row.item_code ?? '-' }}
                                </td>
                                <td class="px-3 py-2 text-slate-800">
                                    {{ row.item_name ?? '-' }}
                                </td>
                                <td class="px-3 py-2 text-slate-700 capitalize">
                                    {{ row.status ?? '-' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab 5: Activity History -->
            <div
                v-if="activeTab === 'activity'"
                id="item-type-panel-activity"
                role="tabpanel"
                aria-labelledby="item-type-tab-activity"
                tabindex="0"
                class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs"
            >
                <div v-if="activityLogs.length === 0" class="py-8 text-center">
                    <History class="mx-auto h-10 w-10 text-slate-300" />
                    <p class="mt-2 text-xs text-slate-500">
                        No activity recorded yet.
                    </p>
                </div>
                <ul v-else class="divide-y divide-slate-100">
                    <li
                        v-for="log in activityLogs"
                        :key="log.id"
                        class="flex items-start justify-between gap-4 py-3 text-sm"
                    >
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-semibold text-slate-700 uppercase">
                                    {{ log.action }}
                                </span>
                                <span class="text-slate-900">
                                    {{ log.description }}
                                </span>
                            </div>
                            <div class="mt-1 text-xs text-slate-500">
                                By {{ log.performer_name }}
                            </div>
                        </div>
                        <span class="shrink-0 text-xs text-slate-500">
                            {{ log.created_at_formatted }}
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
