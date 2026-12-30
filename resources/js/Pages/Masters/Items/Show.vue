<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Boxes,
    CheckCircle2,
    Download,
    Edit3,
    FileText,
    Package,
    Power,
    Trash2,
    Upload,
    Warehouse,
    XCircle,
} from 'lucide-vue-next';
import ItemStatusBadge from '@/Components/Items/ItemStatusBadge.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    confirmAction,
    showErrorToast,
    showSuccessToast,
} from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type {
    ItemActivityLogRecord,
    ItemAttachmentRecord,
    ItemRecord,
    ItemStockOverview,
} from '@/types/items';
import type { BreadcrumbItem } from '@/types/navigation';

type TabKey =
    | 'overview'
    | 'inventory'
    | 'purchase'
    | 'production'
    | 'stock'
    | 'warehouse'
    | 'batch_serial'
    | 'attachments'
    | 'activity';

const props = defineProps<{
    item: ItemRecord;
    stockOverview: ItemStockOverview | null;
    attachments: ItemAttachmentRecord[];
    activityLogs: ItemActivityLogRecord[];
    can: {
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
        view_stock: boolean;
        view_attachments: boolean;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Item Master', href: routes.items },
    { label: props.item.item_name },
];

const activeTab = ref<TabKey>('overview');

const tabs = computed(() => {
    const list: Array<{ key: TabKey; label: string; count?: number }> = [
        { key: 'overview', label: 'Overview' },
        { key: 'inventory', label: 'Inventory Configuration' },
        { key: 'purchase', label: 'Purchase Information' },
        { key: 'production', label: 'Production Information' },
    ];

    if (props.can.view_stock) {
        list.push({ key: 'stock', label: 'Stock Overview' });
    }

    list.push({ key: 'warehouse', label: 'Warehouse & Storage' });
    list.push({ key: 'batch_serial', label: 'Batch / Serial History' });

    if (props.can.view_attachments) {
        list.push({
            key: 'attachments',
            label: 'Attachments',
            count: props.attachments.length,
        });
    }

    list.push({
        key: 'activity',
        label: 'Activity History',
        count: props.activityLogs.length,
    });

    return list;
});

const attachmentForm = useForm<{
    file: File | null;
    document_type: string;
    title: string;
    remarks: string;
}>({
    file: null,
    document_type: 'supporting_document',
    title: '',
    remarks: '',
});

function onAttachmentFileChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    attachmentForm.file = input.files?.[0] ?? null;
}

function uploadAttachment(): void {
    if (!attachmentForm.file) return;
    attachmentForm.post(routes.itemAttachmentsStore(props.item.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            attachmentForm.reset();
            showSuccessToast('Document uploaded.');
        },
        onError: () => showErrorToast('Failed to upload document.'),
    });
}

async function removeAttachment(att: ItemAttachmentRecord): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Remove Attachment?',
        text: `Remove "${att.file_name}"?`,
        confirmButtonText: 'Remove',
        icon: 'warning',
    });
    if (!confirmed) return;

    router.delete(routes.itemAttachmentDelete(props.item.id, att.id), {
        preserveScroll: true,
        onSuccess: () => showSuccessToast('Document removed.'),
        onError: () => showErrorToast('Failed to remove document.'),
    });
}

async function handleToggleStatus(): Promise<void> {
    const nextStatus = props.item.status === 'active' ? 'inactive' : 'active';
    const verb = nextStatus === 'active' ? 'Activate' : 'Deactivate';

    const confirmed = await confirmAction({
        title: `${verb} Item?`,
        text:
            nextStatus === 'inactive'
                ? `Deactivate "${props.item.item_name}" (${props.item.item_code})?`
                : `Activate "${props.item.item_name}" (${props.item.item_code})?`,
        confirmButtonText: verb,
        icon: nextStatus === 'inactive' ? 'warning' : 'question',
    });

    if (!confirmed) return;

    router.patch(
        routes.itemToggleStatus(props.item.id),
        { status: nextStatus },
        { preserveScroll: true }
    );
}

async function handleDelete(): Promise<void> {
    const confirmed = await confirmAction({
        title: 'Delete Item?',
        text: `Delete "${props.item.item_name}" (${props.item.item_code})?`,
        confirmButtonText: 'Delete',
        icon: 'warning',
    });
    if (!confirmed) return;

    router.delete(routes.itemDelete(props.item.id));
}

function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}
</script>

<template>
    <AppLayout :title="item.item_name" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                :title="item.item_name"
                :description="`${item.item_code} • ${item.category_name ?? '—'} • ${item.item_type_name ?? '—'}`"
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <ItemStatusBadge :status="item.status" />

                        <Link
                            :href="routes.items"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                            Back
                        </Link>

                        <Link
                            v-if="can.update"
                            :href="routes.itemEdit(item.id)"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-700"
                        >
                            <Edit3 class="h-4 w-4" aria-hidden="true" />
                            Edit
                        </Link>

                        <button
                            v-if="can.toggle_status"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                            @click="handleToggleStatus"
                        >
                            <Power class="h-4 w-4" aria-hidden="true" />
                            {{ item.status === 'active' ? 'Deactivate' : 'Activate' }}
                        </button>

                        <button
                            v-if="can.delete"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700 hover:bg-red-100"
                            @click="handleDelete"
                        >
                            <Trash2 class="h-4 w-4" aria-hidden="true" />
                            Delete
                        </button>
                    </div>
                </template>
            </PageHeader>

            <!-- Tabs -->
            <div class="border-b border-slate-200">
                <nav class="-mb-px flex space-x-6 overflow-x-auto" aria-label="Item detail tabs">
                    <button
                        v-for="tab in tabs"
                        :key="tab.key"
                        type="button"
                        class="shrink-0 border-b-2 px-1 py-3 text-xs font-semibold whitespace-nowrap transition-colors"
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
                            class="ml-1.5 rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600"
                        >
                            {{ tab.count }}
                        </span>
                    </button>
                </nav>
            </div>

            <!-- Tab 1: Overview -->
            <div v-if="activeTab === 'overview'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                    <div class="flex aspect-square items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50">
                        <img
                            v-if="item.image_url"
                            :src="item.image_url"
                            :alt="item.item_name"
                            class="h-full w-full object-cover"
                        />
                        <Package v-else class="h-16 w-16 text-slate-300" aria-hidden="true" />
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs lg:col-span-2">
                    <h3 class="mb-4 text-sm font-semibold text-slate-900">Item Summary</h3>
                    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 text-sm">
                        <div>
                            <dt class="text-xs text-slate-500">Item Code</dt>
                            <dd class="mt-0.5 font-mono font-semibold text-slate-900">{{ item.item_code }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Item Name</dt>
                            <dd class="mt-0.5 font-medium text-slate-900">{{ item.item_name }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Short Name</dt>
                            <dd class="mt-0.5 text-slate-800">{{ item.short_name ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Category</dt>
                            <dd class="mt-0.5 text-slate-800">{{ item.category_name ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Item Type</dt>
                            <dd class="mt-0.5 text-slate-800">{{ item.item_type_name ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Stock UOM</dt>
                            <dd class="mt-0.5 text-slate-800">
                                {{ item.stock_uom_name ? `${item.stock_uom_name} (${item.stock_uom_symbol})` : '—' }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Internal Reference</dt>
                            <dd class="mt-0.5 text-slate-800">{{ item.internal_reference ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">HSN Code</dt>
                            <dd class="mt-0.5 font-mono text-slate-800">{{ item.hsn_code ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Created Date</dt>
                            <dd class="mt-0.5 text-slate-800">{{ item.created_at_formatted ?? '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">Updated Date</dt>
                            <dd class="mt-0.5 text-slate-800">{{ item.updated_at_formatted ?? '—' }}</dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs text-slate-500">Description</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-slate-800">{{ item.description ?? '—' }}</dd>
                        </div>
                    </dl>
                </div>
            </div>

            <!-- Tab 2: Inventory Configuration -->
            <div v-else-if="activeTab === 'inventory'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                <h3 class="mb-4 text-sm font-semibold text-slate-900">Inventory & Tracking Rules</h3>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div
                        v-for="rule in [
                            { label: 'Maintain Stock', val: item.maintain_stock },
                            { label: 'Purchase Permission', val: item.allow_purchase },
                            { label: 'Stock Issue Permission', val: item.allow_stock_issue },
                            { label: 'Stock Transfer Permission', val: item.allow_stock_transfer },
                            { label: 'Stock Adjustment Permission', val: item.allow_stock_adjustment },
                            { label: 'Negative Stock Permission', val: item.allow_negative_stock },
                            { label: 'Batch / Lot Tracking', val: item.track_batch_lot },
                            { label: 'Serial Number Tracking', val: item.track_serial_number },
                        ]"
                        :key="rule.label"
                        class="flex items-center justify-between rounded-lg border border-slate-200 p-3.5"
                    >
                        <span class="text-sm font-medium text-slate-700">{{ rule.label }}</span>
                        <span class="inline-flex items-center gap-1 text-xs font-semibold" :class="rule.val ? 'text-emerald-700' : 'text-slate-500'">
                            <CheckCircle2 v-if="rule.val" class="h-4 w-4 text-emerald-600" aria-hidden="true" />
                            <XCircle v-else class="h-4 w-4 text-slate-400" aria-hidden="true" />
                            {{ rule.val ? 'Enabled' : 'Disabled' }}
                        </span>
                    </div>
                </div>
                <div class="mt-5 border-t border-slate-100 pt-4 text-sm">
                    <span class="text-xs text-slate-500">Default Stock Status: </span>
                    <span class="font-medium text-slate-900">{{ item.default_stock_status_name ?? 'System Default' }}</span>
                </div>
            </div>

            <!-- Tab 3: Purchase Information -->
            <div v-else-if="activeTab === 'purchase'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                <h3 class="mb-4 text-sm font-semibold text-slate-900">Purchase Information</h3>
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">Purchase Allowed</dt>
                        <dd class="mt-0.5 font-medium text-slate-900">{{ item.allow_purchase ? 'Yes' : 'No' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Purchase UOM</dt>
                        <dd class="mt-0.5 text-slate-800">{{ item.purchase_uom_name ? `${item.purchase_uom_name} (${item.purchase_uom_symbol})` : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Minimum Purchase Quantity</dt>
                        <dd class="mt-0.5 font-mono text-slate-800">{{ item.minimum_purchase_quantity ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Minimum Order Quantity (MOQ)</dt>
                        <dd class="mt-0.5 font-mono text-slate-800">{{ item.minimum_order_quantity ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Lead Time (Days)</dt>
                        <dd class="mt-0.5 text-slate-800">{{ item.lead_time_days ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Preferred Supplier</dt>
                        <dd class="mt-0.5 text-slate-500">Supplier Master not yet integrated</dd>
                    </div>
                    <div class="sm:col-span-2 lg:col-span-3">
                        <dt class="text-xs text-slate-500">Purchase Description</dt>
                        <dd class="mt-0.5 whitespace-pre-line text-slate-800">{{ item.purchase_description ?? '—' }}</dd>
                    </div>
                </dl>
            </div>

            <!-- Tab 4: Production Information (NO BOM) -->
            <div v-else-if="activeTab === 'production'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                <h3 class="mb-4 text-sm font-semibold text-slate-900">Production Information</h3>
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">Can Be Produced</dt>
                        <dd class="mt-0.5 font-medium text-slate-900">{{ item.can_be_produced ? 'Yes' : 'No' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Can Be Used in Production</dt>
                        <dd class="mt-0.5 font-medium text-slate-900">{{ item.can_be_used_in_production ? 'Yes' : 'No' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Production Issue Allowed</dt>
                        <dd class="mt-0.5 font-medium text-slate-900">{{ item.production_issue_allowed ? 'Yes' : 'No' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Production UOM</dt>
                        <dd class="mt-0.5 text-slate-800">{{ item.production_uom_name ? `${item.production_uom_name} (${item.production_uom_symbol})` : '—' }}</dd>
                    </div>
                    <div class="sm:col-span-2 lg:col-span-4">
                        <dt class="text-xs text-slate-500">Production Description</dt>
                        <dd class="mt-0.5 whitespace-pre-line text-slate-800">{{ item.production_description ?? '—' }}</dd>
                    </div>
                </dl>
            </div>

            <!-- Tab 5: Stock Overview -->
            <div v-else-if="activeTab === 'stock'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                <div v-if="!stockOverview || !stockOverview.integrated" class="py-10 text-center">
                    <Boxes class="mx-auto h-10 w-10 text-slate-300" aria-hidden="true" />
                    <p class="mt-2 text-sm font-medium text-slate-900">Inventory Stock Balances Not Yet Integrated</p>
                    <p class="mt-1 text-xs text-slate-500">
                        Stock balances (Total, Available, Reserved, Quality Hold, Rejected, Damaged) will appear here once inventory transactions are enabled.
                    </p>
                </div>
                <div v-else class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-xs text-slate-500">Total Stock</p>
                        <p class="mt-1 font-mono text-lg font-bold text-slate-900">{{ stockOverview.total_stock }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-xs text-slate-500">Available</p>
                        <p class="mt-1 font-mono text-lg font-bold text-emerald-700">{{ stockOverview.available_stock }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-xs text-slate-500">Reserved</p>
                        <p class="mt-1 font-mono text-lg font-bold text-amber-700">{{ stockOverview.reserved_stock }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-xs text-slate-500">Quality Hold</p>
                        <p class="mt-1 font-mono text-lg font-bold text-blue-700">{{ stockOverview.quality_hold_stock }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-xs text-slate-500">Rejected</p>
                        <p class="mt-1 font-mono text-lg font-bold text-red-700">{{ stockOverview.rejected_stock }}</p>
                    </div>
                    <div class="rounded-lg border border-slate-200 p-3">
                        <p class="text-xs text-slate-500">Damaged</p>
                        <p class="mt-1 font-mono text-lg font-bold text-slate-700">{{ stockOverview.damaged_stock }}</p>
                    </div>
                </div>
            </div>

            <!-- Tab 6: Warehouse & Storage -->
            <div v-else-if="activeTab === 'warehouse'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                <h3 class="mb-4 flex items-center gap-2 text-sm font-semibold text-slate-900">
                    <Warehouse class="h-4 w-4 text-blue-600" aria-hidden="true" />
                    Default Storage Assignment & Stock Levels
                </h3>
                <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3 text-sm">
                    <div>
                        <dt class="text-xs text-slate-500">Default Warehouse</dt>
                        <dd class="mt-0.5 font-medium text-slate-900">
                            {{ item.default_warehouse_name ? `${item.default_warehouse_name} (${item.default_warehouse_code})` : 'Not assigned' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Default Storage Location</dt>
                        <dd class="mt-0.5 font-medium text-slate-900">
                            {{ item.default_storage_location_name ? `${item.default_storage_location_name} (${item.default_storage_location_code})` : 'Not assigned' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Default Rack</dt>
                        <dd class="mt-0.5 font-medium text-slate-900">
                            {{ item.default_rack_name ? `${item.default_rack_name} (${item.default_rack_code})` : 'Not assigned' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Minimum Stock Level</dt>
                        <dd class="mt-0.5 font-mono text-slate-800">{{ item.minimum_stock_level ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Maximum Stock Level</dt>
                        <dd class="mt-0.5 font-mono text-slate-800">{{ item.maximum_stock_level ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Reorder Level / Qty / Safety Stock</dt>
                        <dd class="mt-0.5 font-mono text-slate-800">
                            {{ item.reorder_level ?? '—' }} / {{ item.reorder_quantity ?? '—' }} / {{ item.safety_stock ?? '—' }}
                        </dd>
                    </div>
                </dl>
            </div>

            <!-- Tab 7: Batch / Serial History -->
            <div v-else-if="activeTab === 'batch_serial'" class="rounded-xl border border-slate-200 bg-white p-10 text-center shadow-xs">
                <Package class="mx-auto h-10 w-10 text-slate-300" aria-hidden="true" />
                <p class="mt-2 text-sm font-medium text-slate-900">No Batch or Serial Records</p>
                <p class="mt-1 text-xs text-slate-500">
                    Batch / Lot ({{ item.track_batch_lot ? 'Enabled' : 'Disabled' }}) and Serial Number ({{ item.track_serial_number ? 'Enabled' : 'Disabled' }}) history will populate once inventory receiving and production modules record tracked transactions.
                </p>
            </div>

            <!-- Tab 8: Attachments -->
            <div v-else-if="activeTab === 'attachments'" class="space-y-6">
                <div v-if="can.update" class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                    <h3 class="mb-4 text-sm font-semibold text-slate-900">Upload Document</h3>
                    <form class="grid grid-cols-1 gap-4 md:grid-cols-4" @submit.prevent="uploadAttachment">
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Document Type</label>
                            <select
                                v-model="attachmentForm.document_type"
                                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-900"
                            >
                                <option value="supporting_document">Supporting Document</option>
                                <option value="purchase_reference">Purchase Reference</option>
                                <option value="internal_material">Internal Material Document</option>
                                <option value="handling_instruction">Handling Instruction</option>
                                <option value="item_image">Item Image</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Title (Optional)</label>
                            <input
                                v-model="attachmentForm.title"
                                type="text"
                                maxlength="150"
                                class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-xs text-slate-900"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700">File</label>
                            <input
                                type="file"
                                accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.jpg,.jpeg,.png,.webp"
                                class="mt-1 block w-full text-xs text-slate-600"
                                @change="onAttachmentFileChange"
                            />
                        </div>
                        <div class="flex items-end">
                            <button
                                type="submit"
                                :disabled="!attachmentForm.file || attachmentForm.processing"
                                class="inline-flex w-full items-center justify-center gap-1.5 rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                            >
                                <Upload class="h-4 w-4" aria-hidden="true" />
                                {{ attachmentForm.processing ? 'Uploading...' : 'Upload' }}
                            </button>
                        </div>
                    </form>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                    <h3 class="mb-4 text-sm font-semibold text-slate-900">Uploaded Documents</h3>
                    <div v-if="attachments.length === 0" class="py-8 text-center text-xs text-slate-500">
                        No documents uploaded for this item yet.
                    </div>
                    <ul v-else class="divide-y divide-slate-100">
                        <li
                            v-for="att in attachments"
                            :key="att.id"
                            class="flex flex-wrap items-center justify-between gap-3 py-3"
                        >
                            <div class="flex items-center gap-3">
                                <FileText class="h-5 w-5 text-slate-400" aria-hidden="true" />
                                <div>
                                    <p class="text-sm font-medium text-slate-900">{{ att.title || att.file_name }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ att.file_name }} • {{ formatBytes(att.file_size) }} • Uploaded by {{ att.uploader_name ?? 'System' }} on {{ att.created_at_formatted }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <a
                                    :href="att.download_url"
                                    class="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                >
                                    <Download class="h-3.5 w-3.5" aria-hidden="true" />
                                    Download
                                </a>
                                <button
                                    v-if="can.update"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-red-200 bg-red-50 px-2.5 py-1.5 text-xs font-medium text-red-700 hover:bg-red-100"
                                    @click="removeAttachment(att)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                                    Remove
                                </button>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Tab 9: Activity History -->
            <div v-else-if="activeTab === 'activity'" class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
                <h3 class="mb-4 text-sm font-semibold text-slate-900">Activity History</h3>
                <div v-if="activityLogs.length === 0" class="py-8 text-center text-xs text-slate-500">
                    No activity recorded yet.
                </div>
                <ul v-else class="space-y-4">
                    <li
                        v-for="log in activityLogs"
                        :key="log.id"
                        class="flex items-start justify-between gap-4 border-b border-slate-100 pb-3 last:border-b-0"
                    >
                        <div>
                            <span class="inline-block rounded bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-semibold text-slate-700 uppercase">
                                {{ log.action }}
                            </span>
                            <p class="mt-1 text-sm text-slate-800">{{ log.description }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                By {{ log.performer_name ?? 'System' }}
                            </p>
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
