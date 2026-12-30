<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import {
    AlertCircle,
    Boxes,
    Factory,
    ImagePlus,
    Info,
    Package,
    Ruler,
    ShoppingCart,
    Trash2,
    Warehouse,
} from 'lucide-vue-next';
import { routes } from '@/lib/routes';
import type { ItemFormOptions, ItemRecord } from '@/types/items';

interface Props {
    mode: 'create' | 'edit';
    item?: ItemRecord;
    formOptions: ItemFormOptions;
    nextCodePreview?: string;
}

const props = defineProps<Props>();

const form = useForm<{
    item_name: string;
    short_name: string;
    description: string;
    item_category_id: string;
    item_type_id: string;
    item_image: File | null;
    remove_image: boolean;
    internal_reference: string;
    hsn_code: string;
    display_order: string;
    remarks: string;
    status: 'active' | 'inactive';

    stock_uom_id: string;
    purchase_uom_id: string;
    production_uom_id: string;
    sales_uom_id: string;
    allow_decimal_quantity: boolean;
    decimal_precision: number;

    maintain_stock: boolean;
    allow_purchase: boolean;
    allow_stock_issue: boolean;
    allow_stock_transfer: boolean;
    allow_stock_adjustment: boolean;
    allow_negative_stock: boolean;
    track_batch_lot: boolean;
    track_serial_number: boolean;
    default_stock_status_id: string;

    minimum_purchase_quantity: string;
    minimum_order_quantity: string;
    lead_time_days: string;
    purchase_description: string;

    can_be_produced: boolean;
    can_be_used_in_production: boolean;
    production_issue_allowed: boolean;
    production_description: string;

    minimum_stock_level: string;
    maximum_stock_level: string;
    reorder_level: string;
    reorder_quantity: string;
    safety_stock: string;
    default_warehouse_id: string;
    default_storage_location_id: string;
    default_rack_id: string;

    save_and_another: boolean;
}>({
    item_name: props.item?.item_name ?? '',
    short_name: props.item?.short_name ?? '',
    description: props.item?.description ?? '',
    item_category_id: props.item?.item_category_id ? String(props.item.item_category_id) : '',
    item_type_id: props.item?.item_type_id ? String(props.item.item_type_id) : '',
    item_image: null,
    remove_image: false,
    internal_reference: props.item?.internal_reference ?? '',
    hsn_code: props.item?.hsn_code ?? '',
    display_order: props.item?.display_order !== undefined && props.item?.display_order !== null && props.item.display_order !== 0 ? String(props.item.display_order) : '',
    remarks: props.item?.remarks ?? '',
    status: props.item?.status ?? 'active',

    stock_uom_id: props.item?.stock_uom_id ? String(props.item.stock_uom_id) : '',
    purchase_uom_id: props.item?.purchase_uom_id ? String(props.item.purchase_uom_id) : '',
    production_uom_id: props.item?.production_uom_id ? String(props.item.production_uom_id) : '',
    sales_uom_id: props.item?.sales_uom_id ? String(props.item.sales_uom_id) : '',
    allow_decimal_quantity: props.item?.allow_decimal_quantity ?? false,
    decimal_precision: props.item?.decimal_precision ?? 2,

    maintain_stock: props.item?.maintain_stock ?? true,
    allow_purchase: props.item?.allow_purchase ?? true,
    allow_stock_issue: props.item?.allow_stock_issue ?? true,
    allow_stock_transfer: props.item?.allow_stock_transfer ?? true,
    allow_stock_adjustment: props.item?.allow_stock_adjustment ?? true,
    allow_negative_stock: props.item?.allow_negative_stock ?? false,
    track_batch_lot: props.item?.track_batch_lot ?? false,
    track_serial_number: props.item?.track_serial_number ?? false,
    default_stock_status_id: props.item?.default_stock_status_id ? String(props.item.default_stock_status_id) : '',

    minimum_purchase_quantity: props.item?.minimum_purchase_quantity ?? '',
    minimum_order_quantity: props.item?.minimum_order_quantity ?? '',
    lead_time_days: props.item?.lead_time_days !== null && props.item?.lead_time_days !== undefined ? String(props.item.lead_time_days) : '',
    purchase_description: props.item?.purchase_description ?? '',

    can_be_produced: props.item?.can_be_produced ?? false,
    can_be_used_in_production: props.item?.can_be_used_in_production ?? false,
    production_issue_allowed: props.item?.production_issue_allowed ?? false,
    production_description: props.item?.production_description ?? '',

    minimum_stock_level: props.item?.minimum_stock_level ?? '',
    maximum_stock_level: props.item?.maximum_stock_level ?? '',
    reorder_level: props.item?.reorder_level ?? '',
    reorder_quantity: props.item?.reorder_quantity ?? '',
    safety_stock: props.item?.safety_stock ?? '',
    default_warehouse_id: props.item?.default_warehouse_id ? String(props.item.default_warehouse_id) : '',
    default_storage_location_id: props.item?.default_storage_location_id ? String(props.item.default_storage_location_id) : '',
    default_rack_id: props.item?.default_rack_id ? String(props.item.default_rack_id) : '',

    save_and_another: false,
});

const liveCodePreview = ref(props.item?.item_code ?? props.nextCodePreview ?? 'ITM-0001');
const imagePreviewUrl = ref<string | null>(props.item?.image_url ?? null);

const selectedItemType = computed(() => {
    if (!form.item_type_id) return null;
    return props.formOptions.itemTypes.find(
        (t) => String(t.id) === form.item_type_id
    ) ?? null;
});

const filteredLocations = computed(() => {
    if (!form.default_warehouse_id) return [];
    return props.formOptions.storageLocations.filter(
        (loc) => String(loc.warehouse_id) === form.default_warehouse_id
    );
});

const filteredRacks = computed(() => {
    if (!form.default_warehouse_id) return [];
    return props.formOptions.racks.filter((rack) => {
        if (String(rack.warehouse_id) !== form.default_warehouse_id) return false;
        if (form.default_storage_location_id) {
            return String(rack.master_storage_location_id ?? '') === form.default_storage_location_id;
        }
        return true;
    });
});

// When Item Category changes on create, optionally suggest default UOM if not yet set
watch(
    () => form.item_category_id,
    (catId) => {
        if (props.mode !== 'create' || !catId) return;
        const cat = props.formOptions.categories.find((c) => String(c.id) === catId);
        if (cat?.default_unit_id && !form.stock_uom_id) {
            form.stock_uom_id = String(cat.default_unit_id);
        }
    }
);

// When Item Type changes, initialize configuration from Item Type and fetch code preview
watch(
    () => form.item_type_id,
    async (typeId) => {
        const type = props.formOptions.itemTypes.find((t) => String(t.id) === typeId);
        if (!type) return;

        if (props.mode === 'create') {
            form.maintain_stock = type.maintain_stock;
            form.allow_purchase = type.allow_purchase;
            form.allow_stock_issue = type.allow_stock_issue;
            form.allow_stock_transfer = type.allow_stock_transfer;
            form.allow_stock_adjustment = type.allow_stock_adjustment;
            form.allow_negative_stock = type.allow_negative_stock;
            form.track_batch_lot = type.track_batch_lot;
            form.track_serial_number = type.track_serial_number;
            form.can_be_produced = type.can_be_produced;
            form.can_be_used_in_production = type.can_be_used_in_production;
            form.production_issue_allowed =
                type.can_be_used_in_production && type.allow_stock_issue;

            try {
                const res = await fetch(
                    `${routes.itemsPreviewCode}?item_type_id=${encodeURIComponent(typeId)}`,
                    { headers: { Accept: 'application/json' } }
                );
                if (res.ok) {
                    const data = await res.json();
                    if (data.next_code) {
                        liveCodePreview.value = data.next_code;
                    }
                }
            } catch {
                // Keep existing preview
            }
        } else {
            // In edit mode, still clamp disallowed flags
            if (!type.maintain_stock) form.maintain_stock = false;
            if (!type.allow_purchase) form.allow_purchase = false;
            if (!type.allow_stock_issue) form.allow_stock_issue = false;
            if (!type.allow_stock_transfer) form.allow_stock_transfer = false;
            if (!type.allow_stock_adjustment) form.allow_stock_adjustment = false;
            if (!type.allow_negative_stock) form.allow_negative_stock = false;
            if (!type.track_batch_lot) form.track_batch_lot = false;
            if (!type.track_serial_number) form.track_serial_number = false;
            if (!type.can_be_produced) form.can_be_produced = false;
            if (!type.can_be_used_in_production) form.can_be_used_in_production = false;
        }
    }
);

watch(
    () => form.maintain_stock,
    (maintain) => {
        if (!maintain) {
            form.allow_negative_stock = false;
            form.track_batch_lot = false;
            form.track_serial_number = false;
        }
    }
);

watch(
    () => form.default_warehouse_id,
    () => {
        const validLoc = filteredLocations.value.some(
            (l) => String(l.id) === form.default_storage_location_id
        );
        if (!validLoc) {
            form.default_storage_location_id = '';
        }
        const validRack = filteredRacks.value.some(
            (r) => String(r.id) === form.default_rack_id
        );
        if (!validRack) {
            form.default_rack_id = '';
        }
    }
);

watch(
    () => form.default_storage_location_id,
    () => {
        const validRack = filteredRacks.value.some(
            (r) => String(r.id) === form.default_rack_id
        );
        if (!validRack) {
            form.default_rack_id = '';
        }
    }
);

function onImageChange(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    if (!file) return;
    form.item_image = file;
    form.remove_image = false;
    imagePreviewUrl.value = URL.createObjectURL(file);
}

function clearImage(): void {
    form.item_image = null;
    form.remove_image = true;
    imagePreviewUrl.value = null;
}

function submit(saveAndAnother = false): void {
    form.save_and_another = saveAndAnother;

    if (props.mode === 'create') {
        form.post(routes.items, {
            forceFormData: true,
            preserveScroll: true,
        });
    } else if (props.item) {
        form.transform((data) => ({
            ...data,
            _method: 'PUT',
        })).post(routes.itemUpdate(props.item.id), {
            forceFormData: true,
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <form class="space-y-6" @submit.prevent="submit(false)">
        <!-- Error Banner -->
        <div
            v-if="Object.keys(form.errors).length > 0"
            class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"
        >
            <div class="flex items-start gap-2.5">
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-red-600" aria-hidden="true" />
                <div>
                    <p class="font-semibold">Please fix the following validation errors:</p>
                    <ul class="mt-1 list-disc space-y-0.5 pl-4 text-xs">
                        <li v-for="(msg, field) in form.errors" :key="field">
                            {{ msg }}
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- SECTION A: BASIC INFORMATION -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="mb-5 flex items-center gap-2.5 border-b border-slate-100 pb-3">
                <Info class="h-5 w-5 text-blue-600" aria-hidden="true" />
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Section A – Basic Information</h2>
                    <p class="text-xs text-slate-500">Core item identity, classification, and image.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
                <!-- Item Code (Read-Only Auto-generated) -->
                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        Item Code
                    </label>
                    <input
                        type="text"
                        :value="liveCodePreview"
                        readonly
                        disabled
                        class="mt-1.5 block w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 font-mono text-sm font-semibold text-slate-700"
                    />
                    <p class="mt-1 text-xs text-slate-500">
                        {{ mode === 'create' ? 'Auto-generated based on Item Type.' : 'Item Code cannot be changed.' }}
                    </p>
                </div>

                <!-- Item Name -->
                <div>
                    <label for="item_name" class="block text-sm font-medium text-slate-700">
                        Item Name <span class="text-red-500">*</span>
                    </label>
                    <input
                        id="item_name"
                        v-model="form.item_name"
                        type="text"
                        required
                        maxlength="150"
                        placeholder="e.g., MDF Board 18mm"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                    <p v-if="form.errors.item_name" class="mt-1 text-xs text-red-600">{{ form.errors.item_name }}</p>
                </div>

                <!-- Short Name -->
                <div>
                    <label for="short_name" class="block text-sm font-medium text-slate-700">
                        Short Name
                    </label>
                    <input
                        id="short_name"
                        v-model="form.short_name"
                        type="text"
                        maxlength="80"
                        placeholder="e.g., MDF-18"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                </div>

                <!-- Item Category -->
                <div>
                    <label for="item_category_id" class="block text-sm font-medium text-slate-700">
                        Item Category <span class="text-red-500">*</span>
                    </label>
                    <select
                        id="item_category_id"
                        v-model="form.item_category_id"
                        required
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    >
                        <option value="">Select Category</option>
                        <option
                            v-for="cat in formOptions.categories"
                            :key="cat.id"
                            :value="String(cat.id)"
                        >
                            {{ cat.category_name }} ({{ cat.category_code }}){{ cat.status !== 'active' ? ' [Inactive]' : '' }}
                        </option>
                    </select>
                    <p v-if="form.errors.item_category_id" class="mt-1 text-xs text-red-600">{{ form.errors.item_category_id }}</p>
                </div>

                <!-- Item Type -->
                <div>
                    <label for="item_type_id" class="block text-sm font-medium text-slate-700">
                        Item Type <span class="text-red-500">*</span>
                    </label>
                    <select
                        id="item_type_id"
                        v-model="form.item_type_id"
                        required
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    >
                        <option value="">Select Item Type</option>
                        <option
                            v-for="type in formOptions.itemTypes"
                            :key="type.id"
                            :value="String(type.id)"
                        >
                            {{ type.item_type_name }} ({{ type.item_type_code }}){{ type.status !== 'active' ? ' [Inactive]' : '' }}
                        </option>
                    </select>
                    <p v-if="form.errors.item_type_id" class="mt-1 text-xs text-red-600">{{ form.errors.item_type_id }}</p>
                </div>

                <!-- Status -->
                <div>
                    <label for="status" class="block text-sm font-medium text-slate-700">
                        Status <span class="text-red-500">*</span>
                    </label>
                    <select
                        id="status"
                        v-model="form.status"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>

                <!-- Internal Reference -->
                <div>
                    <label for="internal_reference" class="block text-sm font-medium text-slate-700">
                        Internal Reference
                    </label>
                    <input
                        id="internal_reference"
                        v-model="form.internal_reference"
                        type="text"
                        maxlength="100"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                </div>

                <!-- HSN Code -->
                <div>
                    <label for="hsn_code" class="block text-sm font-medium text-slate-700">
                        HSN Code
                    </label>
                    <input
                        id="hsn_code"
                        v-model="form.hsn_code"
                        type="text"
                        maxlength="30"
                        placeholder="e.g., 44111400"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                    <p v-if="form.errors.hsn_code" class="mt-1 text-xs text-red-600">{{ form.errors.hsn_code }}</p>
                </div>

                <!-- Display Order -->
                <div>
                    <label for="display_order" class="block text-sm font-medium text-slate-700">
                        Display Order
                    </label>
                    <input
                        id="display_order"
                        v-model="form.display_order"
                        type="number"
                        placeholder="0"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                </div>

                <!-- Item Image -->
                <div class="lg:col-span-2">
                    <label class="block text-sm font-medium text-slate-700">Item Image</label>
                    <div class="mt-1.5 flex items-center gap-4">
                        <div class="flex h-16 w-16 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50">
                            <img
                                v-if="imagePreviewUrl"
                                :src="imagePreviewUrl"
                                alt="Item preview"
                                class="h-full w-full object-cover"
                            />
                            <Package v-else class="h-6 w-6 text-slate-400" aria-hidden="true" />
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                <ImagePlus class="h-4 w-4" aria-hidden="true" />
                                Upload Image
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="sr-only"
                                    @change="onImageChange"
                                />
                            </label>
                            <button
                                v-if="imagePreviewUrl"
                                type="button"
                                class="inline-flex items-center gap-1 rounded-lg border border-red-200 bg-red-50 px-2.5 py-2 text-xs font-medium text-red-700 hover:bg-red-100"
                                @click="clearImage"
                            >
                                <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                                Remove
                            </button>
                            <span class="text-xs text-slate-500">JPG, PNG, or WebP up to 2 MB</span>
                        </div>
                    </div>
                    <p v-if="form.errors.item_image" class="mt-1 text-xs text-red-600">{{ form.errors.item_image }}</p>
                </div>

                <!-- Description -->
                <div class="md:col-span-2 lg:col-span-3">
                    <label for="description" class="block text-sm font-medium text-slate-700">
                        Description
                    </label>
                    <textarea
                        id="description"
                        v-model="form.description"
                        rows="2"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                </div>

                <!-- Remarks -->
                <div class="md:col-span-2 lg:col-span-3">
                    <label for="remarks" class="block text-sm font-medium text-slate-700">
                        Remarks
                    </label>
                    <textarea
                        id="remarks"
                        v-model="form.remarks"
                        rows="2"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                </div>
            </div>
        </section>

        <!-- SECTION B: UNIT CONFIGURATION -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="mb-5 flex items-center gap-2.5 border-b border-slate-100 pb-3">
                <Ruler class="h-5 w-5 text-indigo-600" aria-hidden="true" />
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Section B – Unit Configuration</h2>
                    <p class="text-xs text-slate-500">Stock, purchase, production, and dispatch UOMs from UOM Master.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label for="stock_uom_id" class="block text-sm font-medium text-slate-700">
                        Stock UOM <span v-if="form.maintain_stock" class="text-red-500">*</span>
                    </label>
                    <select
                        id="stock_uom_id"
                        v-model="form.stock_uom_id"
                        :required="form.maintain_stock"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                    >
                        <option value="">Select Stock UOM</option>
                        <option v-for="u in formOptions.uoms" :key="u.id" :value="String(u.id)">
                            {{ u.unit_name }} ({{ u.unit_symbol }})
                        </option>
                    </select>
                    <p v-if="form.errors.stock_uom_id" class="mt-1 text-xs text-red-600">{{ form.errors.stock_uom_id }}</p>
                </div>

                <div>
                    <label for="purchase_uom_id" class="block text-sm font-medium text-slate-700">
                        Purchase UOM
                    </label>
                    <select
                        id="purchase_uom_id"
                        v-model="form.purchase_uom_id"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                    >
                        <option value="">Same as Stock / Optional</option>
                        <option v-for="u in formOptions.uoms" :key="u.id" :value="String(u.id)">
                            {{ u.unit_name }} ({{ u.unit_symbol }})
                        </option>
                    </select>
                </div>

                <div>
                    <label for="production_uom_id" class="block text-sm font-medium text-slate-700">
                        Production UOM
                    </label>
                    <select
                        id="production_uom_id"
                        v-model="form.production_uom_id"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                    >
                        <option value="">Same as Stock / Optional</option>
                        <option v-for="u in formOptions.uoms" :key="u.id" :value="String(u.id)">
                            {{ u.unit_name }} ({{ u.unit_symbol }})
                        </option>
                    </select>
                </div>

                <div>
                    <label for="sales_uom_id" class="block text-sm font-medium text-slate-700">
                        Sales / Dispatch UOM
                    </label>
                    <select
                        id="sales_uom_id"
                        v-model="form.sales_uom_id"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                    >
                        <option value="">Same as Stock / Optional</option>
                        <option v-for="u in formOptions.uoms" :key="u.id" :value="String(u.id)">
                            {{ u.unit_name }} ({{ u.unit_symbol }})
                        </option>
                    </select>
                </div>

                <div class="flex items-center pt-6">
                    <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
                        <input
                            v-model="form.allow_decimal_quantity"
                            type="checkbox"
                            class="h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                        />
                        Allow Decimal Quantity
                    </label>
                </div>

                <div>
                    <label for="decimal_precision" class="block text-sm font-medium text-slate-700">
                        Decimal Precision
                    </label>
                    <input
                        id="decimal_precision"
                        v-model.number="form.decimal_precision"
                        type="number"
                        min="0"
                        max="6"
                        :disabled="!form.allow_decimal_quantity"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 disabled:bg-slate-100"
                    />
                </div>
            </div>
        </section>

        <!-- SECTION C: INVENTORY CONFIGURATION -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="mb-5 flex items-center gap-2.5 border-b border-slate-100 pb-3">
                <Boxes class="h-5 w-5 text-emerald-600" aria-hidden="true" />
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Section C – Inventory Configuration</h2>
                    <p class="text-xs text-slate-500">
                        Initialized from Item Type rules. Restricted options cannot be enabled if disallowed by Item Type.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.maintain_stock"
                        type="checkbox"
                        :disabled="selectedItemType !== null && !selectedItemType.maintain_stock"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Maintain Stock</span>
                </label>

                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.allow_purchase"
                        type="checkbox"
                        :disabled="selectedItemType !== null && !selectedItemType.allow_purchase"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Allow Purchase</span>
                </label>

                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.allow_stock_issue"
                        type="checkbox"
                        :disabled="selectedItemType !== null && !selectedItemType.allow_stock_issue"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Allow Stock Issue</span>
                </label>

                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.allow_stock_transfer"
                        type="checkbox"
                        :disabled="selectedItemType !== null && !selectedItemType.allow_stock_transfer"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Allow Stock Transfer</span>
                </label>

                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.allow_stock_adjustment"
                        type="checkbox"
                        :disabled="selectedItemType !== null && !selectedItemType.allow_stock_adjustment"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Allow Stock Adjustment</span>
                </label>

                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.allow_negative_stock"
                        type="checkbox"
                        :disabled="!form.maintain_stock || (selectedItemType !== null && !selectedItemType.allow_negative_stock)"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Allow Negative Stock</span>
                </label>

                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.track_batch_lot"
                        type="checkbox"
                        :disabled="!form.maintain_stock || (selectedItemType !== null && !selectedItemType.track_batch_lot)"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Track Batch / Lot</span>
                </label>

                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.track_serial_number"
                        type="checkbox"
                        :disabled="!form.maintain_stock || (selectedItemType !== null && !selectedItemType.track_serial_number)"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Track Serial Number</span>
                </label>
            </div>

            <div class="mt-4 max-w-md">
                <label for="default_stock_status_id" class="block text-sm font-medium text-slate-700">
                    Default Stock Status
                </label>
                <select
                    id="default_stock_status_id"
                    v-model="form.default_stock_status_id"
                    class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                >
                    <option value="">None / Use System Default</option>
                    <option
                        v-for="ss in formOptions.stockStatuses"
                        :key="ss.id"
                        :value="String(ss.id)"
                    >
                        {{ ss.status_name }} ({{ ss.status_code }})
                    </option>
                </select>
            </div>
        </section>

        <!-- SECTION D: PURCHASE CONFIGURATION -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="mb-5 flex items-center gap-2.5 border-b border-slate-100 pb-3">
                <ShoppingCart class="h-5 w-5 text-amber-600" aria-hidden="true" />
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Section D – Purchase Configuration</h2>
                    <p class="text-xs text-slate-500">Procurement thresholds and lead times.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label for="minimum_purchase_quantity" class="block text-sm font-medium text-slate-700">
                        Min Purchase Quantity
                    </label>
                    <input
                        id="minimum_purchase_quantity"
                        v-model="form.minimum_purchase_quantity"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    />
                </div>

                <div>
                    <label for="minimum_order_quantity" class="block text-sm font-medium text-slate-700">
                        Min Order Quantity (MOQ)
                    </label>
                    <input
                        id="minimum_order_quantity"
                        v-model="form.minimum_order_quantity"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    />
                </div>

                <div>
                    <label for="lead_time_days" class="block text-sm font-medium text-slate-700">
                        Lead Time (Days)
                    </label>
                    <input
                        id="lead_time_days"
                        v-model="form.lead_time_days"
                        type="number"
                        min="0"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        Preferred Supplier
                    </label>
                    <input
                        type="text"
                        disabled
                        value="Supplier Master not yet available"
                        class="mt-1.5 block w-full rounded-lg border border-slate-200 bg-slate-100 px-3 py-2 text-xs text-slate-500"
                    />
                </div>

                <div class="md:col-span-2 lg:col-span-4">
                    <label for="purchase_description" class="block text-sm font-medium text-slate-700">
                        Purchase Description
                    </label>
                    <textarea
                        id="purchase_description"
                        v-model="form.purchase_description"
                        rows="2"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    />
                </div>
            </div>
        </section>

        <!-- SECTION E: PRODUCTION CONFIGURATION (NO BOM) -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="mb-5 flex items-center gap-2.5 border-b border-slate-100 pb-3">
                <Factory class="h-5 w-5 text-purple-600" aria-hidden="true" />
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Section E – Production Configuration</h2>
                    <p class="text-xs text-slate-500">Manufacturing & material issue permissions.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.can_be_produced"
                        type="checkbox"
                        :disabled="selectedItemType !== null && !selectedItemType.can_be_produced"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Can Be Produced</span>
                </label>

                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.can_be_used_in_production"
                        type="checkbox"
                        :disabled="selectedItemType !== null && !selectedItemType.can_be_used_in_production"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Can Be Used in Production</span>
                </label>

                <label class="flex items-center gap-2.5 rounded-lg border border-slate-200 p-3 text-sm">
                    <input
                        v-model="form.production_issue_allowed"
                        type="checkbox"
                        :disabled="selectedItemType !== null && (!selectedItemType.can_be_used_in_production || !selectedItemType.allow_stock_issue)"
                        class="h-4 w-4 rounded border-slate-300 text-blue-600"
                    />
                    <span class="font-medium text-slate-800">Production Issue Allowed</span>
                </label>
            </div>

            <div class="mt-4">
                <label for="production_description" class="block text-sm font-medium text-slate-700">
                    Production Description
                </label>
                <textarea
                    id="production_description"
                    v-model="form.production_description"
                    rows="2"
                    class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                />
            </div>
        </section>

        <!-- SECTION F: STOCK CONTROL -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="mb-5 flex items-center gap-2.5 border-b border-slate-100 pb-3">
                <Warehouse class="h-5 w-5 text-cyan-600" aria-hidden="true" />
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Section F – Stock Control & Default Storage</h2>
                    <p class="text-xs text-slate-500">Stock thresholds (in Stock UOM) and default storage hierarchy.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label for="minimum_stock_level" class="block text-sm font-medium text-slate-700">
                        Minimum Stock Level
                    </label>
                    <input
                        id="minimum_stock_level"
                        v-model="form.minimum_stock_level"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    />
                </div>

                <div>
                    <label for="maximum_stock_level" class="block text-sm font-medium text-slate-700">
                        Maximum Stock Level
                    </label>
                    <input
                        id="maximum_stock_level"
                        v-model="form.maximum_stock_level"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    />
                </div>

                <div>
                    <label for="reorder_level" class="block text-sm font-medium text-slate-700">
                        Reorder Level
                    </label>
                    <input
                        id="reorder_level"
                        v-model="form.reorder_level"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    />
                    <p v-if="form.errors.reorder_level" class="mt-1 text-xs text-red-600">{{ form.errors.reorder_level }}</p>
                </div>

                <div>
                    <label for="reorder_quantity" class="block text-sm font-medium text-slate-700">
                        Reorder Quantity
                    </label>
                    <input
                        id="reorder_quantity"
                        v-model="form.reorder_quantity"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    />
                </div>

                <div>
                    <label for="safety_stock" class="block text-sm font-medium text-slate-700">
                        Safety Stock
                    </label>
                    <input
                        id="safety_stock"
                        v-model="form.safety_stock"
                        type="number"
                        step="0.0001"
                        min="0"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900"
                    />
                </div>
            </div>

            <div class="mt-5 grid grid-cols-1 gap-5 md:grid-cols-3">
                <div>
                    <label for="default_warehouse_id" class="block text-sm font-medium text-slate-700">
                        Default Warehouse
                    </label>
                    <select
                        id="default_warehouse_id"
                        v-model="form.default_warehouse_id"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900"
                    >
                        <option value="">None</option>
                        <option
                            v-for="wh in formOptions.warehouses"
                            :key="wh.id"
                            :value="String(wh.id)"
                        >
                            {{ wh.warehouse_name }} ({{ wh.warehouse_code }})
                        </option>
                    </select>
                </div>

                <div>
                    <label for="default_storage_location_id" class="block text-sm font-medium text-slate-700">
                        Default Storage Location
                    </label>
                    <select
                        id="default_storage_location_id"
                        v-model="form.default_storage_location_id"
                        :disabled="!form.default_warehouse_id"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 disabled:bg-slate-100"
                    >
                        <option value="">None</option>
                        <option
                            v-for="loc in filteredLocations"
                            :key="loc.id"
                            :value="String(loc.id)"
                        >
                            {{ loc.location_name }} ({{ loc.location_code }})
                        </option>
                    </select>
                </div>

                <div>
                    <label for="default_rack_id" class="block text-sm font-medium text-slate-700">
                        Default Rack
                    </label>
                    <select
                        id="default_rack_id"
                        v-model="form.default_rack_id"
                        :disabled="!form.default_warehouse_id"
                        class="mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 disabled:bg-slate-100"
                    >
                        <option value="">None</option>
                        <option
                            v-for="rack in filteredRacks"
                            :key="rack.id"
                            :value="String(rack.id)"
                        >
                            {{ rack.rack_name }} ({{ rack.rack_code }})
                        </option>
                    </select>
                </div>
            </div>
        </section>

        <!-- Form Actions -->
        <div class="flex flex-wrap items-center justify-end gap-3">
            <Link
                :href="routes.items"
                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
            >
                Cancel
            </Link>
            <button
                v-if="mode === 'create'"
                type="button"
                :disabled="form.processing"
                class="rounded-lg border border-blue-600 bg-white px-4 py-2 text-sm font-medium text-blue-700 hover:bg-blue-50 disabled:opacity-50"
                @click="submit(true)"
            >
                Save & Create Another
            </button>
            <button
                type="submit"
                :disabled="form.processing"
                class="rounded-lg bg-blue-600 px-5 py-2 text-sm font-medium text-white shadow-xs hover:bg-blue-700 disabled:opacity-50"
            >
                {{ form.processing ? 'Saving...' : mode === 'create' ? 'Create Item' : 'Update Item' }}
            </button>
        </div>
    </form>
</template>
