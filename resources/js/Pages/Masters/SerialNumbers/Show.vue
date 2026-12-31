<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ArrowRightLeft,
    Download,
    History,
    Paperclip,
    Pencil,
    Trash2,
    Upload,
    X,
} from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import SerialLifecycleBadge from '@/Components/SerialNumbers/SerialLifecycleBadge.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { confirmAction } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    SerialNumberActivityLogRecord,
    SerialNumberAttachmentRecord,
    SerialNumberRecord,
    SerialNumberStatusHistoryRecord,
} from '@/types/serialNumbers';

interface Props {
    serialNumber: SerialNumberRecord;
    statusHistories: SerialNumberStatusHistoryRecord[];
    transactionHistories: Array<Record<string, unknown>>;
    attachments: SerialNumberAttachmentRecord[];
    activityLogs: SerialNumberActivityLogRecord[];
    locationOptions: {
        warehouses: Array<{ id: number; warehouse_code: string; warehouse_name: string }>;
        storageLocations: Array<{ id: number; warehouse_id: number; location_code: string; location_name: string }>;
        racks: Array<{ id: number; warehouse_id: number; master_storage_location_id: number | null; rack_code: string; rack_name: string }>;
        stockStatuses: Array<{ id: number; status_code: string; status_name: string; status_color: string | null }>;
    };
    can: {
        update: boolean;
        delete: boolean;
        transition_status: boolean;
        view_attachments: boolean;
    };
}

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Serial Number Master', href: routes.serialNumbers },
    { label: props.serialNumber.serial_number },
];

type TabKey =
    | 'overview'
    | 'item'
    | 'location'
    | 'transactions'
    | 'status_history'
    | 'attachments'
    | 'activity';

const activeTab = ref<TabKey>('overview');

const tabs = computed(() => {
    const list: Array<{ key: TabKey; label: string }> = [
        { key: 'overview', label: 'Overview' },
        { key: 'item', label: 'Item Information' },
        { key: 'location', label: 'Inventory Location' },
        { key: 'transactions', label: 'Transaction History' },
        { key: 'status_history', label: `Status History (${props.statusHistories.length})` },
    ];
    if (props.can.view_attachments) {
        list.push({ key: 'attachments', label: `Attachments (${props.attachments.length})` });
    }
    list.push({ key: 'activity', label: `Activity History (${props.activityLogs.length})` });
    return list;
});

// Lifecycle Transition Modal
const isTransitionModalOpen = ref(false);
const transitionForm = useForm({
    lifecycle_status: props.serialNumber.allowed_manual_transitions[0]?.value ?? '',
    warehouse_id: props.serialNumber.warehouse_id ? String(props.serialNumber.warehouse_id) : '',
    storage_location_id: props.serialNumber.storage_location_id ? String(props.serialNumber.storage_location_id) : '',
    rack_id: props.serialNumber.rack_id ? String(props.serialNumber.rack_id) : '',
    stock_status_id: props.serialNumber.stock_status_id ? String(props.serialNumber.stock_status_id) : '',
    reason: '',
    remarks: '',
});

const filteredLocations = computed(() => {
    if (!transitionForm.warehouse_id) return [];
    const whId = Number(transitionForm.warehouse_id);
    return props.locationOptions.storageLocations.filter((l) => l.warehouse_id === whId);
});

const filteredRacks = computed(() => {
    if (!transitionForm.warehouse_id) return [];
    const whId = Number(transitionForm.warehouse_id);
    const locId = transitionForm.storage_location_id ? Number(transitionForm.storage_location_id) : null;
    return props.locationOptions.racks.filter((r) => {
        if (r.warehouse_id !== whId) return false;
        if (locId !== null && r.master_storage_location_id !== locId) return false;
        return true;
    });
});

function openTransitionModal(): void {
    transitionForm.lifecycle_status = props.serialNumber.allowed_manual_transitions[0]?.value ?? '';
    transitionForm.warehouse_id = props.serialNumber.warehouse_id ? String(props.serialNumber.warehouse_id) : '';
    transitionForm.storage_location_id = props.serialNumber.storage_location_id ? String(props.serialNumber.storage_location_id) : '';
    transitionForm.rack_id = props.serialNumber.rack_id ? String(props.serialNumber.rack_id) : '';
    transitionForm.stock_status_id = props.serialNumber.stock_status_id ? String(props.serialNumber.stock_status_id) : '';
    transitionForm.reason = '';
    transitionForm.remarks = '';
    transitionForm.clearErrors();
    isTransitionModalOpen.value = true;
}

function submitTransition(): void {
    transitionForm.post(routes.serialNumberTransition(props.serialNumber.id), {
        preserveScroll: true,
        onSuccess: () => {
            isTransitionModalOpen.value = false;
        },
    });
}

// Attachments
const attachmentInput = ref<HTMLInputElement | null>(null);
const attachmentForm = useForm<{ file: File | null }>({ file: null });

function onAttachmentSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const selected = input.files?.[0] ?? null;
    if (!selected) return;

    attachmentForm.file = selected;
    attachmentForm.post(routes.serialNumberAttachmentsStore(props.serialNumber.id), {
        preserveScroll: true,
        forceFormData: true,
        onFinish: () => {
            attachmentForm.reset();
            if (attachmentInput.value) attachmentInput.value.value = '';
        },
    });
}

async function deleteAttachment(att: SerialNumberAttachmentRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Delete Attachment?',
        text: `Remove "${att.file_name}"?`,
        confirmButtonText: 'Delete',
        icon: 'warning',
    });
    if (!confirmed) return;

    router.delete(routes.serialNumberAttachmentDelete(props.serialNumber.id, att.id), {
        preserveScroll: true,
    });
}

async function deleteRecord(): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Delete Serial Number?',
        text: `Permanently delete "${props.serialNumber.serial_number}"?`,
        confirmButtonText: 'Delete',
        icon: 'warning',
    });
    if (!confirmed) return;

    router.delete(routes.serialNumberDelete(props.serialNumber.id));
}
</script>

<template>
    <AppLayout :title="serialNumber.serial_number" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                :title="serialNumber.serial_number"
                :description="`${serialNumber.item_code || ''} — ${serialNumber.item_name || ''}`"
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="routes.serialNumbers"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                            Back
                        </Link>
                        <button
                            v-if="can.transition_status && serialNumber.allowed_manual_transitions.length > 0"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-300 bg-indigo-50 px-3 py-2 text-xs font-medium text-indigo-700 hover:bg-indigo-100"
                            @click="openTransitionModal"
                        >
                            <ArrowRightLeft class="h-4 w-4" aria-hidden="true" />
                            Transition Lifecycle
                        </button>
                        <Link
                            v-if="can.update"
                            :href="routes.serialNumberEdit(serialNumber.id)"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-medium text-white hover:bg-blue-700"
                        >
                            <Pencil class="h-4 w-4" aria-hidden="true" />
                            Edit
                        </Link>
                        <button
                            v-if="can.delete"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-red-300 bg-white px-3 py-2 text-xs font-medium text-red-700 hover:bg-red-50"
                            @click="deleteRecord"
                        >
                            <Trash2 class="h-4 w-4" aria-hidden="true" />
                            Delete
                        </button>
                    </div>
                </template>
            </PageHeader>

            <!-- Status Summary Strip -->
            <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white px-5 py-3 shadow-sm">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-medium text-slate-500">Lifecycle:</span>
                    <SerialLifecycleBadge
                        :status="serialNumber.lifecycle_status"
                        :label="serialNumber.lifecycle_status_label"
                    />
                </div>
                <span class="text-slate-300">|</span>
                <div class="text-xs text-slate-600">
                    System Qty:
                    <span class="font-mono font-semibold text-slate-900">
                        {{ Number(serialNumber.current_quantity) }}
                    </span>
                    <span v-if="serialNumber.stock_uom_symbol"> {{ serialNumber.stock_uom_symbol }}</span>
                </div>
                <span class="text-slate-300">|</span>
                <div class="text-xs text-slate-600">
                    Transaction Selectable:
                    <span
                        class="font-semibold"
                        :class="serialNumber.selectable_for_transaction ? 'text-emerald-700' : 'text-slate-500'"
                    >
                        {{ serialNumber.selectable_for_transaction ? 'Yes' : 'No' }}
                    </span>
                </div>
            </div>

            <!-- Tabs -->
            <div class="border-b border-slate-200">
                <nav class="-mb-px flex flex-wrap gap-2" aria-label="Serial number sections">
                    <button
                        v-for="tab in tabs"
                        :key="tab.key"
                        type="button"
                        class="border-b-2 px-3 py-2.5 text-xs font-medium transition"
                        :class="
                            activeTab === tab.key
                                ? 'border-blue-600 text-blue-600'
                                : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'
                        "
                        @click="activeTab = tab.key"
                    >
                        {{ tab.label }}
                    </button>
                </nav>
            </div>

            <!-- Tab 1: Overview -->
            <div v-if="activeTab === 'overview'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h3 class="text-sm font-semibold text-slate-900">Serial Identification</h3>
                <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-slate-500">Serial Code</dt>
                        <dd class="mt-0.5 font-mono text-sm font-semibold text-slate-700">{{ serialNumber.serial_code || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Serial Number</dt>
                        <dd class="mt-0.5 font-mono text-sm font-semibold text-slate-900">{{ serialNumber.serial_number }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Internal Reference</dt>
                        <dd class="mt-0.5 text-sm text-slate-800">{{ serialNumber.internal_reference || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Created</dt>
                        <dd class="mt-0.5 text-sm text-slate-700">
                            {{ serialNumber.created_at_formatted || '—' }}
                            <span v-if="serialNumber.creator_name">by {{ serialNumber.creator_name }}</span>
                        </dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-500">Description</dt>
                        <dd class="mt-0.5 whitespace-pre-line text-sm text-slate-700">{{ serialNumber.description || '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-500">Remarks</dt>
                        <dd class="mt-0.5 whitespace-pre-line text-sm text-slate-700">{{ serialNumber.remarks || '—' }}</dd>
                    </div>
                </dl>
            </div>

            <!-- Tab 2: Item Information -->
            <div v-else-if="activeTab === 'item'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-slate-900">Linked Item Master Details</h3>
                    <Link
                        :href="routes.itemShow(serialNumber.item_id)"
                        class="text-xs font-medium text-blue-600 hover:underline"
                    >
                        View Item Master &rarr;
                    </Link>
                </div>
                <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <dt class="text-xs text-slate-500">Item Code</dt>
                        <dd class="mt-0.5 font-mono text-sm font-semibold text-slate-900">{{ serialNumber.item_code || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Item Name</dt>
                        <dd class="mt-0.5 text-sm font-medium text-slate-900">{{ serialNumber.item_name || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Item Category</dt>
                        <dd class="mt-0.5 text-sm text-slate-800">{{ serialNumber.item_category_name || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Item Type</dt>
                        <dd class="mt-0.5 text-sm text-slate-800">{{ serialNumber.item_type_name || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Stock UOM</dt>
                        <dd class="mt-0.5 text-sm text-slate-800">
                            {{ serialNumber.stock_uom_name || '—' }}
                            <span v-if="serialNumber.stock_uom_symbol">({{ serialNumber.stock_uom_symbol }})</span>
                        </dd>
                    </div>
                </dl>
            </div>

            <!-- Tab 3: Inventory Location -->
            <div v-else-if="activeTab === 'location'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h3 class="text-sm font-semibold text-slate-900">Current Inventory Location</h3>
                <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <div>
                        <dt class="text-xs text-slate-500">Warehouse</dt>
                        <dd class="mt-0.5 text-sm font-medium text-slate-900">{{ serialNumber.warehouse_name || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Storage Location</dt>
                        <dd class="mt-0.5 text-sm text-slate-800">{{ serialNumber.storage_location_name || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Rack</dt>
                        <dd class="mt-0.5 text-sm text-slate-800">{{ serialNumber.rack_name || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Stock Status</dt>
                        <dd class="mt-0.5 text-sm text-slate-800">{{ serialNumber.stock_status_name || '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Current Quantity (System)</dt>
                        <dd class="mt-0.5 font-mono text-sm font-semibold text-slate-900">
                            {{ Number(serialNumber.current_quantity) }}
                        </dd>
                    </div>
                </dl>
            </div>

            <!-- Tab 4: Transaction History -->
            <div v-else-if="activeTab === 'transactions'" class="rounded-xl border border-slate-200 bg-white p-10 text-center shadow-sm">
                <History class="mx-auto h-10 w-10 text-slate-300" aria-hidden="true" />
                <p class="mt-2 text-sm font-medium text-slate-900">No Stock Transactions Recorded</p>
                <p class="mt-1 text-xs text-slate-500">
                    Inventory receipts, issues, transfers, and production movements for this serial number will appear here once stock transaction modules record movements.
                </p>
            </div>

            <!-- Tab 7: Status History -->
            <div v-else-if="activeTab === 'status_history'" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                    <thead class="bg-slate-50 font-semibold uppercase text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Date &amp; Time</th>
                            <th class="px-4 py-3">Transition</th>
                            <th class="px-4 py-3">Location</th>
                            <th class="px-4 py-3">Reason / Remarks</th>
                            <th class="px-4 py-3">Changed By</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="statusHistories.length === 0">
                            <td colspan="5" class="px-4 py-8 text-center text-slate-500">No status history recorded.</td>
                        </tr>
                        <tr v-for="h in statusHistories" :key="h.id">
                            <td class="px-4 py-3 text-slate-600">{{ h.created_at_formatted }}</td>
                            <td class="px-4 py-3">
                                <span v-if="h.from_lifecycle_status_label" class="text-slate-500">
                                    {{ h.from_lifecycle_status_label }} &rarr;
                                </span>
                                <SerialLifecycleBadge
                                    :status="h.to_lifecycle_status"
                                    :label="h.to_lifecycle_status_label"
                                />
                            </td>
                            <td class="px-4 py-3 text-slate-700">
                                {{ h.to_warehouse_name || '—' }}
                                <span v-if="h.to_storage_location_name"> / {{ h.to_storage_location_name }}</span>
                                <span v-if="h.to_rack_name"> / {{ h.to_rack_name }}</span>
                            </td>
                            <td class="px-4 py-3 text-slate-700">
                                <div>{{ h.reason || '—' }}</div>
                                <div v-if="h.remarks" class="text-[11px] text-slate-500">{{ h.remarks }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ h.changer_name || 'System' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Tab 8: Attachments -->
            <div v-else-if="activeTab === 'attachments'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="text-sm font-semibold text-slate-900">Attachments</h3>
                    <div v-if="can.update">
                        <input
                            ref="attachmentInput"
                            type="file"
                            class="hidden"
                            @change="onAttachmentSelected"
                        />
                        <button
                            type="button"
                            :disabled="attachmentForm.processing"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            @click="attachmentInput?.click()"
                        >
                            <Upload class="h-3.5 w-3.5" aria-hidden="true" />
                            {{ attachmentForm.processing ? 'Uploading...' : 'Upload Attachment' }}
                        </button>
                    </div>
                </div>

                <div v-if="attachments.length === 0" class="py-10 text-center text-xs text-slate-500">
                    <Paperclip class="mx-auto h-8 w-8 text-slate-300" aria-hidden="true" />
                    <p class="mt-2">No attachments uploaded for this serial number.</p>
                </div>

                <ul v-else class="mt-4 divide-y divide-slate-100">
                    <li v-for="att in attachments" :key="att.id" class="flex items-center justify-between py-3 text-xs">
                        <div>
                            <p class="font-medium text-slate-900">{{ att.file_name }}</p>
                            <p class="text-[11px] text-slate-500">
                                {{ Math.max(1, Math.round(att.file_size / 1024)) }} KB &bull;
                                Uploaded {{ att.created_at_formatted }}
                                <span v-if="att.uploader_name">by {{ att.uploader_name }}</span>
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <a
                                :href="att.download_url"
                                class="inline-flex items-center gap-1 rounded border border-slate-200 px-2.5 py-1 text-slate-700 hover:bg-slate-50"
                            >
                                <Download class="h-3.5 w-3.5" aria-hidden="true" />
                                Download
                            </a>
                            <button
                                v-if="can.update"
                                type="button"
                                class="rounded border border-red-200 px-2 py-1 text-red-600 hover:bg-red-50"
                                @click="deleteAttachment(att)"
                            >
                                Delete
                            </button>
                        </div>
                    </li>
                </ul>
            </div>

            <!-- Tab 9: Activity History -->
            <div v-else-if="activeTab === 'activity'" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <ul class="divide-y divide-slate-100">
                    <li v-if="activityLogs.length === 0" class="px-6 py-8 text-center text-xs text-slate-500">
                        No activity logs recorded.
                    </li>
                    <li v-for="log in activityLogs" :key="log.id" class="px-6 py-4 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold uppercase text-slate-800">{{ log.action }}</span>
                            <span class="text-slate-500">{{ log.created_at_formatted }}</span>
                        </div>
                        <p class="mt-1 text-slate-700">{{ log.description }}</p>
                        <p v-if="log.performer_name" class="mt-1 text-[11px] text-slate-500">
                            Performed by {{ log.performer_name }}
                        </p>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Controlled Lifecycle Transition Modal -->
        <div
            v-if="isTransitionModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="sn-transition-title"
        >
            <div class="w-full max-w-lg overflow-hidden rounded-xl bg-white shadow-xl">
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <h2 id="sn-transition-title" class="text-base font-semibold text-slate-900">
                        Transition Lifecycle Status
                    </h2>
                    <button
                        type="button"
                        class="rounded-md p-1 text-slate-400 hover:bg-slate-100"
                        @click="isTransitionModalOpen = false"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <form class="space-y-4 px-6 py-4" @submit.prevent="submitTransition">
                    <div>
                        <label for="tr-lifecycle" class="block text-xs font-medium text-slate-700">
                            Target Lifecycle Status <span class="text-red-500">*</span>
                        </label>
                        <select
                            id="tr-lifecycle"
                            v-model="transitionForm.lifecycle_status"
                            required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option
                                v-for="opt in serialNumber.allowed_manual_transitions"
                                :key="opt.value"
                                :value="opt.value"
                            >
                                {{ opt.label }}
                            </option>
                        </select>
                        <p v-if="transitionForm.errors.lifecycle_status" class="mt-1 text-xs text-red-600">
                            {{ transitionForm.errors.lifecycle_status }}
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label for="tr-warehouse" class="block text-xs font-medium text-slate-700">Warehouse</label>
                            <select
                                id="tr-warehouse"
                                v-model="transitionForm.warehouse_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                @change="transitionForm.storage_location_id = ''; transitionForm.rack_id = ''"
                            >
                                <option value="">None</option>
                                <option v-for="wh in locationOptions.warehouses" :key="wh.id" :value="String(wh.id)">
                                    {{ wh.warehouse_name }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label for="tr-location" class="block text-xs font-medium text-slate-700">Storage Location</label>
                            <select
                                id="tr-location"
                                v-model="transitionForm.storage_location_id"
                                :disabled="!transitionForm.warehouse_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-100"
                                @change="transitionForm.rack_id = ''"
                            >
                                <option value="">None</option>
                                <option v-for="loc in filteredLocations" :key="loc.id" :value="String(loc.id)">
                                    {{ loc.location_name }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label for="tr-rack" class="block text-xs font-medium text-slate-700">Rack</label>
                            <select
                                id="tr-rack"
                                v-model="transitionForm.rack_id"
                                :disabled="!transitionForm.warehouse_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-100"
                            >
                                <option value="">None</option>
                                <option v-for="rack in filteredRacks" :key="rack.id" :value="String(rack.id)">
                                    {{ rack.rack_name }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label for="tr-stock-status" class="block text-xs font-medium text-slate-700">Stock Status</label>
                            <select
                                id="tr-stock-status"
                                v-model="transitionForm.stock_status_id"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="">None</option>
                                <option v-for="ss in locationOptions.stockStatuses" :key="ss.id" :value="String(ss.id)">
                                    {{ ss.status_name }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label for="tr-reason" class="block text-xs font-medium text-slate-700">Reason</label>
                        <input
                            id="tr-reason"
                            v-model="transitionForm.reason"
                            type="text"
                            maxlength="255"
                            placeholder="Reason for status transition"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>

                    <div>
                        <label for="tr-remarks" class="block text-xs font-medium text-slate-700">Remarks</label>
                        <textarea
                            id="tr-remarks"
                            v-model="transitionForm.remarks"
                            rows="2"
                            maxlength="2000"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>

                    <div class="flex justify-end gap-2 border-t border-slate-200 pt-3">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            @click="isTransitionModalOpen = false"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="transitionForm.processing"
                            class="rounded-lg bg-indigo-600 px-4 py-2 text-xs font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                        >
                            {{ transitionForm.processing ? 'Updating...' : 'Confirm Transition' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
