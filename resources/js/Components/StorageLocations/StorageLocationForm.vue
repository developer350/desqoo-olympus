<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import { Info, Save } from 'lucide-vue-next';
import { routes } from '@/lib/routes';
import type {
    StorageLocationParentRef,
    StorageLocationRecord,
    StorageLocationTypeOption,
    StorageLocationUnitRef,
    StorageLocationWarehouseRef,
} from '@/types/storage-locations';

export interface StorageLocationFormState {
    location_code: string;
    location_name: string;
    warehouse_id: string;
    location_type: string;
    parent_location_id: string;
    description: string;
    zone_code: string;
    aisle: string;
    row: string;
    area_name: string;
    location_barcode: string;
    allow_stock_receipt: boolean;
    allow_stock_issue: boolean;
    allow_stock_transfer: boolean;
    allow_production_issue: boolean;
    allow_finished_goods: boolean;
    allow_mixed_items: boolean;
    capacity_tracking: boolean;
    maximum_capacity: string;
    capacity_unit_id: string;
    display_order: number | '';
    remarks: string;
    status: 'active' | 'inactive';
}

const props = defineProps<{
    mode: 'create' | 'edit';
    form: StorageLocationFormState;
    errors: Record<string, string>;
    processing: boolean;
    nextCodePreview?: string;
    warehouses: StorageLocationWarehouseRef[];
    locationTypes: StorageLocationTypeOption[];
    parentLocations: StorageLocationParentRef[];
    units: StorageLocationUnitRef[];
    existingLocation?: StorageLocationRecord;
    isModal?: boolean;
}>();

const emit = defineEmits<{
    (e: 'submit', saveAndAnother: boolean): void;
    (e: 'cancel'): void;
}>();

const duplicateCodeError = ref<string | null>(null);
let codeCheckTimer: ReturnType<typeof setTimeout> | null = null;

const selectedTypeMeta = computed(() =>
    props.locationTypes.find((t) => t.value === props.form.location_type)
);

const restrictedFlags = computed(
    () => selectedTypeMeta.value?.restricted_flags ?? []
);

const restrictionHint = computed(
    () => selectedTypeMeta.value?.restriction_hint ?? null
);

const filteredParents = computed(() => {
    if (!props.form.warehouse_id) return [];
    const wid = Number(props.form.warehouse_id);
    return props.parentLocations.filter((p) => p.warehouse_id === wid);
});

watch(
    () => props.form.warehouse_id,
    (newWarehouseId) => {
        if (!props.form.parent_location_id) return;
        const currentParent = props.parentLocations.find(
            (p) => String(p.id) === props.form.parent_location_id
        );
        if (!currentParent || String(currentParent.warehouse_id) !== newWarehouseId) {
            props.form.parent_location_id = '';
        }
    }
);

watch(
    () => props.form.location_type,
    () => {
        for (const flag of restrictedFlags.value) {
            if (flag in props.form) {
                (props.form as unknown as Record<string, unknown>)[flag] = false;
            }
        }
    }
);

watch(
    () => props.form.location_code,
    (val) => {
        if (codeCheckTimer) clearTimeout(codeCheckTimer);
        const trimmed = val.trim();
        if (!trimmed) {
            duplicateCodeError.value = null;
            return;
        }
        codeCheckTimer = setTimeout(async () => {
            try {
                const { data } = await axios.get(routes.storageLocationsCheckCode, {
                    params: {
                        code: trimmed,
                        ignore_id: props.existingLocation?.id,
                    },
                });
                duplicateCodeError.value = data.available
                    ? null
                    : `Code "${trimmed.toUpperCase()}" is already in use.`;
            } catch {
                duplicateCodeError.value = null;
            }
        }, 300);
    }
);

function isFlagRestricted(flag: string): boolean {
    return restrictedFlags.value.includes(flag);
}
</script>

<template>
    <form class="space-y-5" @submit.prevent="emit('submit', false)">
        <!-- Section 1: Basic Information -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-bold text-slate-900">Basic Information</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Core identity, warehouse assignment, and parent hierarchy.
            </p>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label
                        for="sl-location-code"
                        class="block text-xs font-semibold text-slate-700"
                    >
                        Location Code
                    </label>
                    <input
                        id="sl-location-code"
                        :value="mode === 'create' ? (nextCodePreview || form.location_code) : form.location_code"
                        type="text"
                        maxlength="30"
                        readonly
                        aria-readonly="true"
                        class="mt-1 w-full cursor-not-allowed rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm font-semibold text-slate-600 uppercase focus:outline-none"
                    />
                    <p
                        v-if="errors.location_code"
                        class="mt-1 text-xs text-rose-600"
                    >
                        {{ errors.location_code }}
                    </p>
                    <p v-else class="mt-1 text-[11px] text-slate-500">
                        {{ mode === 'create' ? 'Auto-generated by the system.' : 'Location code cannot be modified.' }}
                    </p>
                </div>

                <div>
                    <label
                        for="sl-location-name"
                        class="block text-xs font-semibold text-slate-700"
                    >
                        Location Name <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="sl-location-name"
                        v-model="form.location_name"
                        type="text"
                        maxlength="150"
                        required
                        placeholder="e.g. Raw Material Zone A"
                        class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                    <p v-if="errors.location_name" class="mt-1 text-xs text-rose-600">
                        {{ errors.location_name }}
                    </p>
                </div>

                <div>
                    <label
                        for="sl-warehouse-id"
                        class="block text-xs font-semibold text-slate-700"
                    >
                        Warehouse <span class="text-rose-600">*</span>
                    </label>
                    <select
                        id="sl-warehouse-id"
                        v-model="form.warehouse_id"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    >
                        <option value="">Select Warehouse</option>
                        <option
                            v-for="wh in warehouses"
                            :key="wh.id"
                            :value="String(wh.id)"
                        >
                            {{ wh.warehouse_code }} — {{ wh.warehouse_name }}
                        </option>
                    </select>
                    <p v-if="errors.warehouse_id" class="mt-1 text-xs text-rose-600">
                        {{ errors.warehouse_id }}
                    </p>
                </div>

                <div>
                    <label
                        for="sl-location-type"
                        class="block text-xs font-semibold text-slate-700"
                    >
                        Location Type <span class="text-rose-600">*</span>
                    </label>
                    <select
                        id="sl-location-type"
                        v-model="form.location_type"
                        required
                        class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    >
                        <option
                            v-for="opt in locationTypes"
                            :key="opt.value"
                            :value="opt.value"
                        >
                            {{ opt.label }}
                        </option>
                    </select>
                    <p v-if="errors.location_type" class="mt-1 text-xs text-rose-600">
                        {{ errors.location_type }}
                    </p>
                </div>

                <div>
                    <label
                        for="sl-parent-id"
                        class="block text-xs font-semibold text-slate-700"
                    >
                        Parent Location
                    </label>
                    <select
                        id="sl-parent-id"
                        v-model="form.parent_location_id"
                        :disabled="!form.warehouse_id"
                        class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none disabled:bg-slate-100 disabled:text-slate-400"
                    >
                        <option value="">
                            {{ form.warehouse_id ? 'None (Root Location)' : 'Select a warehouse first' }}
                        </option>
                        <option
                            v-for="parent in filteredParents"
                            :key="parent.id"
                            :value="String(parent.id)"
                        >
                            {{ parent.location_code }} — {{ parent.location_name }}
                        </option>
                    </select>
                    <p v-if="errors.parent_location_id" class="mt-1 text-xs text-rose-600">
                        {{ errors.parent_location_id }}
                    </p>
                </div>

                <div>
                    <label
                        for="sl-status-basic"
                        class="block text-xs font-semibold text-slate-700"
                    >
                        Status <span class="text-rose-600">*</span>
                    </label>
                    <select
                        id="sl-status-basic"
                        v-model="form.status"
                        class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <p v-if="errors.status" class="mt-1 text-xs text-rose-600">
                        {{ errors.status }}
                    </p>
                </div>

                <div class="sm:col-span-2 lg:col-span-3">
                    <label
                        for="sl-description"
                        class="block text-xs font-semibold text-slate-700"
                    >
                        Description
                    </label>
                    <textarea
                        id="sl-description"
                        v-model="form.description"
                        rows="2"
                        maxlength="2000"
                        placeholder="Optional description of this storage location's purpose..."
                        class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                    <p v-if="errors.description" class="mt-1 text-xs text-rose-600">
                        {{ errors.description }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Section 2: Location Identification -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-bold text-slate-900">Location Identification</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Physical coordinates, barcode, and system-generated QR code.
            </p>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label for="sl-zone-code" class="block text-xs font-semibold text-slate-700">
                        Zone Code
                    </label>
                    <input
                        id="sl-zone-code"
                        v-model="form.zone_code"
                        type="text"
                        maxlength="40"
                        placeholder="e.g. Z-A"
                        class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
                <div>
                    <label for="sl-aisle" class="block text-xs font-semibold text-slate-700">
                        Aisle
                    </label>
                    <input
                        id="sl-aisle"
                        v-model="form.aisle"
                        type="text"
                        maxlength="40"
                        placeholder="e.g. A1"
                        class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
                <div>
                    <label for="sl-row" class="block text-xs font-semibold text-slate-700">
                        Row
                    </label>
                    <input
                        id="sl-row"
                        v-model="form.row"
                        type="text"
                        maxlength="40"
                        placeholder="e.g. R1"
                        class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
                <div>
                    <label for="sl-area-name" class="block text-xs font-semibold text-slate-700">
                        Area Name
                    </label>
                    <input
                        id="sl-area-name"
                        v-model="form.area_name"
                        type="text"
                        maxlength="120"
                        placeholder="e.g. Ground Floor North"
                        class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
            </div>
        </section>

        <!-- Section 3: Storage Configuration -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-bold text-slate-900">Storage Configuration</h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Operational permissions and optional capacity limits.
            </p>

            <div
                v-if="restrictionHint"
                id="sl-type-restriction-hint"
                class="mt-3 flex items-start gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3.5 py-2.5 text-xs text-blue-800"
            >
                <Info class="mt-0.5 h-4 w-4 shrink-0 text-blue-600" aria-hidden="true" />
                <span>{{ restrictionHint }}</span>
            </div>

            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <label
                    class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 text-xs transition"
                    :class="isFlagRestricted('allow_stock_receipt') ? 'cursor-not-allowed bg-slate-50 opacity-60' : 'cursor-pointer hover:bg-slate-50'"
                >
                    <input
                        v-model="form.allow_stock_receipt"
                        type="checkbox"
                        :disabled="isFlagRestricted('allow_stock_receipt')"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <span>
                        <span class="block font-semibold text-slate-900">Allow Stock Receipt</span>
                        <span class="text-slate-500">Permit incoming stock receipts</span>
                    </span>
                </label>

                <label
                    class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 text-xs transition"
                    :class="isFlagRestricted('allow_stock_issue') ? 'cursor-not-allowed bg-slate-50 opacity-60' : 'cursor-pointer hover:bg-slate-50'"
                >
                    <input
                        v-model="form.allow_stock_issue"
                        type="checkbox"
                        :disabled="isFlagRestricted('allow_stock_issue')"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <span>
                        <span class="block font-semibold text-slate-900">Allow Stock Issue</span>
                        <span class="text-slate-500">Permit outward stock issues</span>
                    </span>
                </label>

                <label
                    class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-slate-200 p-3 text-xs transition hover:bg-slate-50"
                >
                    <input
                        v-model="form.allow_stock_transfer"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <span>
                        <span class="block font-semibold text-slate-900">Allow Stock Transfer</span>
                        <span class="text-slate-500">Permit internal transfers</span>
                    </span>
                </label>

                <label
                    class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 text-xs transition"
                    :class="isFlagRestricted('allow_production_issue') ? 'cursor-not-allowed bg-slate-50 opacity-60' : 'cursor-pointer hover:bg-slate-50'"
                >
                    <input
                        v-model="form.allow_production_issue"
                        type="checkbox"
                        :disabled="isFlagRestricted('allow_production_issue')"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <span>
                        <span class="block font-semibold text-slate-900">Allow Production Issue</span>
                        <span class="text-slate-500">Issue materials to shop floor</span>
                    </span>
                </label>

                <label
                    class="flex items-start gap-2.5 rounded-lg border border-slate-200 p-3 text-xs transition"
                    :class="isFlagRestricted('allow_finished_goods') ? 'cursor-not-allowed bg-slate-50 opacity-60' : 'cursor-pointer hover:bg-slate-50'"
                >
                    <input
                        v-model="form.allow_finished_goods"
                        type="checkbox"
                        :disabled="isFlagRestricted('allow_finished_goods')"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <span>
                        <span class="block font-semibold text-slate-900">Allow Finished Goods</span>
                        <span class="text-slate-500">Store completed production output</span>
                    </span>
                </label>

                <label
                    class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-slate-200 p-3 text-xs transition hover:bg-slate-50"
                >
                    <input
                        v-model="form.allow_mixed_items"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <span>
                        <span class="block font-semibold text-slate-900">Allow Mixed Items</span>
                        <span class="text-slate-500">Store multiple SKUs together</span>
                    </span>
                </label>
            </div>

            <div class="mt-4 border-t border-slate-100 pt-4">
                <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-semibold text-slate-900">
                    <input
                        v-model="form.capacity_tracking"
                        type="checkbox"
                        class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    Enable Capacity Tracking
                </label>

                <div
                    v-if="form.capacity_tracking"
                    class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2"
                >
                    <div>
                        <label
                            for="sl-max-capacity"
                            class="block text-xs font-semibold text-slate-700"
                        >
                            Maximum Capacity <span class="text-rose-600">*</span>
                        </label>
                        <input
                            id="sl-max-capacity"
                            v-model="form.maximum_capacity"
                            type="number"
                            min="0.001"
                            step="any"
                            placeholder="e.g. 5000"
                            class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm tabular-nums text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        />
                        <p v-if="errors.maximum_capacity" class="mt-1 text-xs text-rose-600">
                            {{ errors.maximum_capacity }}
                        </p>
                    </div>

                    <div>
                        <label
                            for="sl-capacity-unit"
                            class="block text-xs font-semibold text-slate-700"
                        >
                            Capacity Unit <span class="text-rose-600">*</span>
                        </label>
                        <select
                            id="sl-capacity-unit"
                            v-model="form.capacity_unit_id"
                            class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        >
                            <option value="">Select Unit (UOM)</option>
                            <option
                                v-for="u in units"
                                :key="u.id"
                                :value="String(u.id)"
                            >
                                {{ u.unit_name }} ({{ u.unit_symbol }}) — {{ u.unit_code }}
                            </option>
                        </select>
                        <p v-if="errors.capacity_unit_id" class="mt-1 text-xs text-rose-600">
                            {{ errors.capacity_unit_id }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Section 4: Additional -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-bold text-slate-900">Additional</h2>
            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label
                        for="sl-display-order"
                        class="block text-xs font-semibold text-slate-700"
                    >
                        Display Order
                    </label>
                    <input
                        id="sl-display-order"
                        v-model="form.display_order"
                        type="number"
                        min="0"
                        placeholder="0"
                        class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm tabular-nums text-slate-900 placeholder:text-slate-400 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
                <div>
                    <label
                        for="sl-status-additional"
                        class="block text-xs font-semibold text-slate-700"
                    >
                        Status
                    </label>
                    <select
                        id="sl-status-additional"
                        v-model="form.status"
                        class="mt-1 w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label
                        for="sl-remarks"
                        class="block text-xs font-semibold text-slate-700"
                    >
                        Remarks
                    </label>
                    <textarea
                        id="sl-remarks"
                        v-model="form.remarks"
                        rows="2"
                        maxlength="2000"
                        placeholder="Internal notes or handling instructions..."
                        class="mt-1 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                    />
                </div>
            </div>
        </section>

        <!-- Actions -->
        <div class="flex flex-wrap items-center justify-end gap-3">
            <button
                v-if="isModal"
                type="button"
                class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                @click="emit('cancel')"
            >
                Cancel
            </button>
            <Link
                v-else
                :href="routes.storageLocations"
                class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
            >
                Cancel
            </Link>
            <button
                v-if="mode === 'create'"
                type="button"
                :disabled="processing || !!duplicateCodeError"
                class="rounded-lg border border-blue-700 bg-white px-4 py-2 text-sm font-semibold text-blue-700 transition hover:bg-blue-50 disabled:opacity-50"
                @click="emit('submit', true)"
            >
                Save &amp; Add Another
            </button>
            <button
                type="submit"
                :disabled="processing || !!duplicateCodeError"
                class="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-5 py-2 text-sm font-semibold text-white transition hover:bg-blue-800 disabled:opacity-50"
            >
                <Save class="h-4 w-4" aria-hidden="true" />
                {{
                    processing
                        ? 'Saving...'
                        : mode === 'create'
                          ? 'Create Storage Location'
                          : 'Save Changes'
                }}
            </button>
        </div>
    </form>
</template>
