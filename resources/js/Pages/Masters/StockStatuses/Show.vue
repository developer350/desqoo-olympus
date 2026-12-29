<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CheckCircle2,
    Edit3,
    History,
    Package,
    Power,
    ShieldCheck,
    Trash2,
    XCircle,
} from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StockStatusBadge from '@/Components/StockStatuses/StockStatusBadge.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    confirmAction,
    showErrorToast,
    showSuccessToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    StockStatusActivityLog,
    StockStatusRecord,
} from '@/types/stock-statuses';

type TabKey = 'overview' | 'rules' | 'linked_stock' | 'activity';

const props = defineProps<{
    stockStatus: StockStatusRecord;
    linkedStock: Array<Record<string, unknown>>;
    activityLogs: StockStatusActivityLog[];
    can: {
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Stock Status Master', href: routes.stockStatuses },
    { label: props.stockStatus.status_name },
];

const activeTab = ref<TabKey>('overview');

const tabs: Array<{ key: TabKey; label: string; count?: number }> = [
    { key: 'overview', label: 'Overview' },
    { key: 'rules', label: 'Inventory Rules' },
    {
        key: 'linked_stock',
        label: 'Linked Stock',
        count: props.linkedStock.length,
    },
    {
        key: 'activity',
        label: 'Activity History',
        count: props.activityLogs.length,
    },
];

const inventoryRules: Array<{
    key: keyof StockStatusRecord;
    label: string;
    description: string;
}> = [
    {
        key: 'available_for_production',
        label: 'Available for Production',
        description: 'Stock can be consumed in production orders.',
    },
    {
        key: 'available_for_stock_issue',
        label: 'Available for Stock Issue',
        description: 'Stock can be issued for internal or shop-floor requests.',
    },
    {
        key: 'available_for_transfer',
        label: 'Available for Transfer',
        description: 'Stock can be transferred between warehouses, locations, or racks.',
    },
    {
        key: 'available_for_dispatch',
        label: 'Available for Dispatch',
        description: 'Stock can be picked and dispatched to customers.',
    },
    {
        key: 'allow_stock_reservation',
        label: 'Allow Stock Reservation',
        description: 'Stock can be reserved against orders.',
    },
    {
        key: 'requires_quality_inspection',
        label: 'Requires Quality Inspection',
        description: 'Stock requires QC inspection before release.',
    },
    {
        key: 'requires_approval_to_release',
        label: 'Requires Approval to Release',
        description: 'Authorized approval is mandatory to release stock.',
    },
    {
        key: 'allow_stock_adjustment',
        label: 'Allow Stock Adjustment',
        description: 'Stock adjustments are permitted for this status.',
    },
];

async function handleToggleStatus(): Promise<void> {
    const nextStatus =
        props.stockStatus.status === 'active' ? 'inactive' : 'active';
    const ok = await confirmAction({
        title: `${nextStatus === 'active' ? 'Activate' : 'Deactivate'} Stock Status?`,
        text: `Change status of "${props.stockStatus.status_name}" to ${nextStatus}?`,
        confirmButtonText: nextStatus === 'active' ? 'Activate' : 'Deactivate',
        tone: nextStatus === 'active' ? 'primary' : 'warning',
    });
    if (!ok) return;

    router.patch(
        routes.stockStatusToggleStatus(props.stockStatus.id),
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
        title: 'Delete Stock Status?',
        text: `Delete "${props.stockStatus.status_name}" (${props.stockStatus.status_code})?`,
        confirmButtonText: 'Delete',
        tone: 'danger',
    });
    if (!ok) return;

    router.delete(routes.stockStatusDelete(props.stockStatus.id), {
        onSuccess: () => showSuccessToast('Stock status deleted.'),
        onError: (e) =>
            showErrorToast(
                Object.values(e)[0] ?? 'Cannot delete this stock status.'
            ),
    });
}
</script>

<template>
    <AppLayout :title="stockStatus.status_name" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                :title="stockStatus.status_name"
                :description="`Status Code: ${stockStatus.status_code}`"
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="routes.stockStatuses"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <ArrowLeft class="h-4 w-4" />
                            Back
                        </Link>
                        <Link
                            v-if="can.update"
                            :href="routes.stockStatusEdit(stockStatus.id)"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <Edit3 class="h-4 w-4" />
                            Edit
                        </Link>
                        <button
                            v-if="can.toggle_status"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            @click="handleToggleStatus"
                        >
                            <Power class="h-4 w-4" />
                            {{
                                stockStatus.status === 'active'
                                    ? 'Deactivate'
                                    : 'Activate'
                            }}
                        </button>
                        <button
                            v-if="can.delete"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-rose-300 bg-white px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50"
                            @click="handleDelete"
                        >
                            <Trash2 class="h-4 w-4" />
                            Delete
                        </button>
                    </div>
                </template>
            </PageHeader>

            <!-- Tabs -->
            <div class="border-b border-slate-200">
                <nav class="-mb-px flex flex-wrap gap-6" aria-label="Stock status tabs">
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
                        {{ tab.label }}
                        <span
                            v-if="tab.count !== undefined"
                            class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600"
                        >
                            {{ tab.count }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- Overview Tab -->
            <div
                v-if="activeTab === 'overview'"
                class="grid grid-cols-1 gap-6 lg:grid-cols-3"
            >
                <div class="space-y-6 lg:col-span-2">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                        <h3 class="text-sm font-semibold text-slate-900">
                            Basic Information
                        </h3>
                        <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Status Code</dt>
                                <dd class="mt-1 font-mono text-sm font-semibold text-slate-900">
                                    {{ stockStatus.status_code }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Status Name</dt>
                                <dd class="mt-1 flex items-center gap-2 text-sm font-semibold text-slate-900">
                                    <span
                                        class="h-3 w-3 rounded-full ring-1 ring-slate-300"
                                        :style="{ backgroundColor: stockStatus.status_color }"
                                    />
                                    {{ stockStatus.status_name }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Status</dt>
                                <dd class="mt-1">
                                    <StockStatusBadge :status="stockStatus.status" />
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Status Color</dt>
                                <dd class="mt-1 flex items-center gap-2 font-mono text-xs text-slate-700">
                                    <span
                                        class="h-4 w-4 rounded border border-slate-300"
                                        :style="{ backgroundColor: stockStatus.status_color }"
                                    />
                                    {{ stockStatus.status_color }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-slate-500">Display Order</dt>
                                <dd class="mt-1 text-sm text-slate-900">
                                    {{ stockStatus.display_order }}
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium text-slate-500">Description</dt>
                                <dd class="mt-1 text-sm text-slate-700">
                                    {{ stockStatus.description || '—' }}
                                </dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-xs font-medium text-slate-500">Remarks</dt>
                                <dd class="mt-1 text-sm text-slate-700">
                                    {{ stockStatus.remarks || '—' }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <div class="space-y-6">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                        <h3 class="text-sm font-semibold text-slate-900">
                            Audit Information
                        </h3>
                        <dl class="mt-4 space-y-3 text-xs">
                            <div class="flex justify-between gap-2">
                                <dt class="text-slate-500">Created By</dt>
                                <dd class="font-medium text-slate-900">
                                    {{ stockStatus.creator_name || 'System' }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-slate-500">Created At</dt>
                                <dd class="text-slate-700">
                                    {{ stockStatus.created_at_formatted || '—' }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-slate-500">Updated By</dt>
                                <dd class="font-medium text-slate-900">
                                    {{ stockStatus.updater_name || 'System' }}
                                </dd>
                            </div>
                            <div class="flex justify-between gap-2">
                                <dt class="text-slate-500">Updated At</dt>
                                <dd class="text-slate-700">
                                    {{ stockStatus.updated_at_formatted || '—' }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>

            <!-- Inventory Rules Tab -->
            <div
                v-else-if="activeTab === 'rules'"
                class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs"
            >
                <div class="flex items-center gap-2">
                    <ShieldCheck class="h-5 w-5 text-blue-600" />
                    <h3 class="text-sm font-semibold text-slate-900">
                        Inventory Configuration Rules
                    </h3>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    Permissions and quality controls enforced when stock carries this status.
                </p>

                <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div
                        v-for="rule in inventoryRules"
                        :key="rule.key"
                        class="flex items-start justify-between gap-3 rounded-lg border border-slate-200 p-4"
                    >
                        <div>
                            <p class="text-sm font-medium text-slate-900">
                                {{ rule.label }}
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                {{ rule.description }}
                            </p>
                        </div>
                        <span
                            v-if="stockStatus[rule.key]"
                            class="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200 ring-inset"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5" />
                            Enabled
                        </span>
                        <span
                            v-else
                            class="inline-flex shrink-0 items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600 ring-1 ring-slate-200 ring-inset"
                        >
                            <XCircle class="h-3.5 w-3.5" />
                            Disabled
                        </span>
                    </div>
                </div>
            </div>

            <!-- Linked Stock Tab -->
            <div
                v-else-if="activeTab === 'linked_stock'"
                class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs"
            >
                <div class="flex items-center gap-2">
                    <Package class="h-5 w-5 text-blue-600" />
                    <h3 class="text-sm font-semibold text-slate-900">
                        Linked Stock
                    </h3>
                </div>

                <div
                    v-if="linkedStock.length === 0"
                    class="mt-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center"
                >
                    <p class="text-sm font-medium text-slate-700">
                        No linked stock records found
                    </p>
                    <p class="mt-1 text-xs text-slate-500">
                        Linked inventory balances will appear here once stock transactions reference this status.
                    </p>
                </div>

                <div v-else class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50">
                            <tr>
                                <th
                                    v-for="col in Object.keys(linkedStock[0])"
                                    :key="col"
                                    class="px-3 py-2 text-left font-semibold text-slate-600 uppercase"
                                >
                                    {{ col }}
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            <tr v-for="(row, idx) in linkedStock" :key="idx">
                                <td
                                    v-for="col in Object.keys(linkedStock[0])"
                                    :key="col"
                                    class="px-3 py-2 text-slate-700"
                                >
                                    {{ row[col] ?? '—' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Activity History Tab -->
            <div
                v-else-if="activeTab === 'activity'"
                class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs"
            >
                <div class="flex items-center gap-2">
                    <History class="h-5 w-5 text-blue-600" />
                    <h3 class="text-sm font-semibold text-slate-900">
                        Activity History
                    </h3>
                </div>

                <div
                    v-if="activityLogs.length === 0"
                    class="mt-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center text-xs text-slate-500"
                >
                    No activity recorded yet.
                </div>

                <ul v-else class="mt-4 divide-y divide-slate-100">
                    <li
                        v-for="log in activityLogs"
                        :key="log.id"
                        class="flex items-start justify-between gap-4 py-3 text-sm"
                    >
                        <div>
                            <p class="font-medium text-slate-900">
                                {{ log.description }}
                            </p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                By {{ log.performer_name }} · Action:
                                <span class="font-mono uppercase">{{ log.action }}</span>
                            </p>
                        </div>
                        <span class="shrink-0 text-xs text-slate-500">
                            {{ log.created_at_formatted || log.created_at }}
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </AppLayout>
</template>
