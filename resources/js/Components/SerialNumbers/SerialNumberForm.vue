<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { CheckCircle2, Info, XCircle } from 'lucide-vue-next';
import SerialLifecycleBadge from '@/Components/SerialNumbers/SerialLifecycleBadge.vue';
import { routes } from '@/lib/routes';
import type {
    SerialNumberFormOptions,
    SerialNumberRecord,
} from '@/types/serialNumbers';

interface Props {
    mode: 'create' | 'edit';
    serialNumber?: SerialNumberRecord;
    formOptions: SerialNumberFormOptions;
    nextCodePreview?: string;
}

const props = defineProps<Props>();

const form = useForm({
    serial_number: props.serialNumber?.serial_number ?? '',
    item_id: props.serialNumber?.item_id ? String(props.serialNumber.item_id) : '',
    internal_reference: props.serialNumber?.internal_reference ?? '',
    description: props.serialNumber?.description ?? '',
    remarks: props.serialNumber?.remarks ?? '',
    lifecycle_status: props.serialNumber?.lifecycle_status ?? 'created',
    warehouse_id: props.serialNumber?.warehouse_id ? String(props.serialNumber.warehouse_id) : '',
    storage_location_id: props.serialNumber?.storage_location_id ? String(props.serialNumber.storage_location_id) : '',
    rack_id: props.serialNumber?.rack_id ? String(props.serialNumber.rack_id) : '',
    stock_status_id: props.serialNumber?.stock_status_id ? String(props.serialNumber.stock_status_id) : '',
    save_and_another: false,
});

const serialAvailable = ref<boolean | null>(null);
const checkingSerial = ref(false);
let checkTimer: ReturnType<typeof setTimeout> | null = null;

watch(
    () => form.serial_number,
    (val) => {
        if (checkTimer) clearTimeout(checkTimer);
        const trimmed = val.trim();
        if (!trimmed) {
            serialAvailable.value = null;
            return;
        }
        checkTimer = setTimeout(async () => {
            checkingSerial.value = true;
            try {
                const params = new URLSearchParams({ serial_number: trimmed });
                if (props.serialNumber?.id) {
                    params.set('ignore_id', String(props.serialNumber.id));
                }
                const res = await fetch(`${routes.serialNumbersCheckSerial}?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                });
                if (res.ok) {
                    const data = await res.json();
                    serialAvailable.value = Boolean(data.available);
                }
            } catch {
                serialAvailable.value = null;
            } finally {
                checkingSerial.value = false;
            }
        }, 300);
    },
);

const selectedItem = computed(() => {
    const id = Number(form.item_id);
    if (!id) return null;
    return props.formOptions.items.find((i) => i.id === id) ?? null;
});

watch(
    () => form.item_id,
    (newVal) => {
        if (props.mode !== 'create' || !newVal) return;
        const item = props.formOptions.items.find((i) => i.id === Number(newVal));
        if (!item) return;

        if (!form.warehouse_id && item.default_warehouse_id) {
            form.warehouse_id = String(item.default_warehouse_id);
        }
        if (!form.storage_location_id && item.default_storage_location_id) {
            form.storage_location_id = String(item.default_storage_location_id);
        }
        if (!form.rack_id && item.default_rack_id) {
            form.rack_id = String(item.default_rack_id);
        }
        if (!form.stock_status_id && item.default_stock_status_id) {
            form.stock_status_id = String(item.default_stock_status_id);
        }
    },
);

const filteredLocations = computed(() => {
    if (!form.warehouse_id) return [];
    const whId = Number(form.warehouse_id);
    return props.formOptions.storageLocations.filter((l) => l.warehouse_id === whId);
});

const filteredRacks = computed(() => {
    if (!form.warehouse_id) return [];
    const whId = Number(form.warehouse_id);
    const locId = form.storage_location_id ? Number(form.storage_location_id) : null;
    return props.formOptions.racks.filter((r) => {
        if (r.warehouse_id !== whId) return false;
        if (locId !== null && r.master_storage_location_id !== locId) return false;
        return true;
    });
});

function onWarehouseChange(): void {
    form.storage_location_id = '';
    form.rack_id = '';
}

function onLocationChange(): void {
    form.rack_id = '';
}

const isItemLocked = computed(
    () => props.mode === 'edit' && Boolean(props.serialNumber?.has_linked_history),
);

function submit(saveAndAnother = false): void {
    form.save_and_another = saveAndAnother;
    if (props.mode === 'create') {
        form.post(routes.serialNumbers, { preserveScroll: true });
    } else if (props.serialNumber) {
        form.put(routes.serialNumberUpdate(props.serialNumber.id), { preserveScroll: true });
    }
}
</script>

<template>
    <form class="space-y-6" @submit.prevent="submit(false)">
        <!-- Section 1: Basic Information -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Basic Information</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Each serial number uniquely identifies exactly one tracked unit in inventory.
            </p>

            <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label for="sn-serial-code" class="block text-xs font-medium text-slate-700">
                        Serial Code (Auto-Generated)
                    </label>
                    <input
                        id="sn-serial-code"
                        type="text"
                        readonly
                        :value="serialNumber?.serial_code || nextCodePreview || 'Auto-generated'"
                        class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 font-mono text-sm text-slate-600 focus:outline-none"
                    />
                    <p class="mt-1 text-[11px] text-slate-500">
                        System-generated unique identifier (read-only).
                    </p>
                </div>

                <div>
                    <label for="sn-serial-number" class="block text-xs font-medium text-slate-700">
                        Serial Number <span class="text-red-500">*</span>
                    </label>
                    <input
                        id="sn-serial-number"
                        v-model="form.serial_number"
                        type="text"
                        required
                        maxlength="100"
                        placeholder="Enter serial number"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                    />
                    <div class="mt-1 flex items-center gap-1 text-xs">
                        <span v-if="checkingSerial" class="text-slate-400">Checking availability...</span>
                        <span v-else-if="serialAvailable === true" class="inline-flex items-center gap-1 text-emerald-600">
                            <CheckCircle2 class="h-3.5 w-3.5" aria-hidden="true" />
                            Serial number is available
                        </span>
                        <span v-else-if="serialAvailable === false" class="inline-flex items-center gap-1 text-red-600">
                            <XCircle class="h-3.5 w-3.5" aria-hidden="true" />
                            Serial number already exists
                        </span>
                    </div>
                    <p v-if="form.errors.serial_number" class="mt-1 text-xs text-red-600">
                        {{ form.errors.serial_number }}
                    </p>
                </div>

                <div>
                    <label for="sn-item-id" class="block text-xs font-medium text-slate-700">
                        Item <span class="text-red-500">*</span>
                    </label>
                    <select
                        id="sn-item-id"
                        v-model="form.item_id"
                        required
                        :disabled="isItemLocked || formOptions.items.length === 0"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 disabled:bg-slate-100 disabled:text-slate-500"
                    >
                        <option value="">
                            {{ formOptions.items.length === 0 ? 'No active items available' : 'Select an item...' }}
                        </option>
                        <option v-for="item in formOptions.items" :key="item.id" :value="String(item.id)">
                            {{ item.item_code }} — {{ item.item_name }}
                        </option>
                    </select>
                    <p v-if="formOptions.items.length === 0" class="mt-1 text-xs text-amber-700">
                        No active items found.
                        <Link :href="routes.items" class="font-medium text-blue-600 underline hover:text-blue-700">
                            Go to Item Master
                        </Link>
                        to create an active item first.
                    </p>
                    <p v-else-if="isItemLocked" class="mt-1 text-[11px] text-slate-500">
                        Item cannot be changed after lifecycle history exists.
                    </p>
                    <p v-if="form.errors.item_id" class="mt-1 text-xs text-red-600">
                        {{ form.errors.item_id }}
                    </p>
                </div>

                <div>
                    <label for="sn-internal-ref" class="block text-xs font-medium text-slate-700">
                        Internal Reference
                    </label>
                    <input
                        id="sn-internal-ref"
                        v-model="form.internal_reference"
                        type="text"
                        maxlength="100"
                        placeholder="Optional internal tag"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                    />
                    <p v-if="form.errors.internal_reference" class="mt-1 text-xs text-red-600">
                        {{ form.errors.internal_reference }}
                    </p>
                </div>

                <div v-if="mode === 'create'">
                    <label for="sn-lifecycle" class="block text-xs font-medium text-slate-700">
                        Initial Lifecycle Status
                    </label>
                    <select
                        id="sn-lifecycle"
                        v-model="form.lifecycle_status"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                    >
                        <option
                            v-for="opt in formOptions.initialLifecycleOptions"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </option>
                    </select>
                    <p v-if="form.errors.lifecycle_status" class="mt-1 text-xs text-red-600">
                        {{ form.errors.lifecycle_status }}
                    </p>
                </div>

                <div v-else>
                    <span class="block text-xs font-medium text-slate-700">Current Lifecycle Status</span>
                    <div class="mt-2 flex items-center gap-2">
                        <SerialLifecycleBadge
                            :status="serialNumber?.lifecycle_status || 'created'"
                            :label="serialNumber?.lifecycle_status_label"
                        />
                        <span class="inline-flex items-center gap-1 text-[11px] text-slate-500">
                            <Info class="h-3.5 w-3.5" aria-hidden="true" />
                            Controlled transitions via Detail view
                        </span>
                    </div>
                </div>

                <div class="sm:col-span-2 lg:col-span-3">
                    <label for="sn-description" class="block text-xs font-medium text-slate-700">
                        Description
                    </label>
                    <textarea
                        id="sn-description"
                        v-model="form.description"
                        rows="2"
                        maxlength="5000"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                    />
                </div>

                <div class="sm:col-span-2 lg:col-span-3">
                    <label for="sn-remarks" class="block text-xs font-medium text-slate-700">
                        Remarks
                    </label>
                    <textarea
                        id="sn-remarks"
                        v-model="form.remarks"
                        rows="2"
                        maxlength="5000"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                    />
                </div>
            </div>
        </section>

        <!-- Section 2: Item Information (Read-Only from Item Master) -->
        <section class="rounded-xl border border-slate-200 bg-slate-50/70 p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Item Information (From Item Master)</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Read-only attributes inherited from the selected Item Master record.
            </p>
            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <p class="text-[11px] font-medium uppercase text-slate-500">Item Code</p>
                    <p class="mt-1 font-mono text-sm font-semibold text-slate-900">
                        {{ selectedItem?.item_code || serialNumber?.item_code || '—' }}
                    </p>
                </div>
                <div>
                    <p class="text-[11px] font-medium uppercase text-slate-500">Item Name</p>
                    <p class="mt-1 text-sm font-medium text-slate-900">
                        {{ selectedItem?.item_name || serialNumber?.item_name || '—' }}
                    </p>
                </div>
                <div>
                    <p class="text-[11px] font-medium uppercase text-slate-500">Item Category</p>
                    <p class="mt-1 text-sm text-slate-700">
                        {{ selectedItem?.category_name || serialNumber?.item_category_name || '—' }}
                    </p>
                </div>
                <div>
                    <p class="text-[11px] font-medium uppercase text-slate-500">Item Type</p>
                    <p class="mt-1 text-sm text-slate-700">
                        {{ selectedItem?.item_type_name || serialNumber?.item_type_name || '—' }}
                    </p>
                </div>
                <div>
                    <p class="text-[11px] font-medium uppercase text-slate-500">Stock UOM</p>
                    <p class="mt-1 text-sm text-slate-700">
                        {{ selectedItem?.stock_uom_name || serialNumber?.stock_uom_name || '—' }}
                        <span v-if="selectedItem?.stock_uom_symbol || serialNumber?.stock_uom_symbol" class="text-xs text-slate-500">
                            ({{ selectedItem?.stock_uom_symbol || serialNumber?.stock_uom_symbol }})
                        </span>
                    </p>
                </div>
            </div>
        </section>

        <!-- Section 3: Inventory Location -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Inventory Location</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Assign warehouse, storage location, rack, and stock status. Current quantity is system-managed.
            </p>

            <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label for="sn-warehouse" class="block text-xs font-medium text-slate-700">Warehouse</label>
                    <select
                        id="sn-warehouse"
                        v-model="form.warehouse_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                        @change="onWarehouseChange"
                    >
                        <option value="">None</option>
                        <option v-for="wh in formOptions.warehouses" :key="wh.id" :value="String(wh.id)">
                            {{ wh.warehouse_code }} — {{ wh.warehouse_name }}
                        </option>
                    </select>
                    <p v-if="form.errors.warehouse_id" class="mt-1 text-xs text-red-600">{{ form.errors.warehouse_id }}</p>
                </div>

                <div>
                    <label for="sn-location" class="block text-xs font-medium text-slate-700">Storage Location</label>
                    <select
                        id="sn-location"
                        v-model="form.storage_location_id"
                        :disabled="!form.warehouse_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 disabled:bg-slate-100"
                        @change="onLocationChange"
                    >
                        <option value="">None</option>
                        <option v-for="loc in filteredLocations" :key="loc.id" :value="String(loc.id)">
                            {{ loc.location_code }} — {{ loc.location_name }}
                        </option>
                    </select>
                    <p v-if="form.errors.storage_location_id" class="mt-1 text-xs text-red-600">{{ form.errors.storage_location_id }}</p>
                </div>

                <div>
                    <label for="sn-rack" class="block text-xs font-medium text-slate-700">Rack</label>
                    <select
                        id="sn-rack"
                        v-model="form.rack_id"
                        :disabled="!form.warehouse_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20 disabled:bg-slate-100"
                    >
                        <option value="">None</option>
                        <option v-for="rack in filteredRacks" :key="rack.id" :value="String(rack.id)">
                            {{ rack.rack_code }} — {{ rack.rack_name }}
                        </option>
                    </select>
                    <p v-if="form.errors.rack_id" class="mt-1 text-xs text-red-600">{{ form.errors.rack_id }}</p>
                </div>

                <div>
                    <label for="sn-stock-status" class="block text-xs font-medium text-slate-700">Current Stock Status</label>
                    <select
                        id="sn-stock-status"
                        v-model="form.stock_status_id"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/20"
                    >
                        <option value="">None</option>
                        <option v-for="ss in formOptions.stockStatuses" :key="ss.id" :value="String(ss.id)">
                            {{ ss.status_name }}
                        </option>
                    </select>
                    <p v-if="form.errors.stock_status_id" class="mt-1 text-xs text-red-600">{{ form.errors.stock_status_id }}</p>
                </div>

                <div>
                    <span class="block text-xs font-medium text-slate-700">Current Quantity (System)</span>
                    <input
                        type="text"
                        readonly
                        :value="serialNumber ? Number(serialNumber.current_quantity) : 0"
                        class="mt-1 w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 font-mono text-sm text-slate-600"
                    />
                </div>
            </div>
        </section>

        <!-- Actions -->
        <div class="flex flex-wrap items-center justify-end gap-3">
            <Link
                :href="mode === 'edit' && serialNumber ? routes.serialNumberShow(serialNumber.id) : routes.serialNumbers"
                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
            >
                Cancel
            </Link>
            <button
                v-if="mode === 'create'"
                type="button"
                :disabled="form.processing"
                class="rounded-lg border border-blue-600 bg-white px-4 py-2 text-sm font-medium text-blue-600 hover:bg-blue-50 disabled:opacity-50"
                @click="submit(true)"
            >
                Save &amp; Create Another
            </button>
            <button
                type="submit"
                :disabled="form.processing"
                class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:opacity-50"
            >
                {{ form.processing ? 'Saving...' : mode === 'create' ? 'Create Serial Number' : 'Save Changes' }}
            </button>
        </div>
    </form>
</template>
