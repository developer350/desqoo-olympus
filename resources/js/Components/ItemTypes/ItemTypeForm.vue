<script setup lang="ts">
import { computed, watch } from 'vue';
import { AlertTriangle, Info } from 'lucide-vue-next';

export interface ItemTypeFormState {
    item_type_code: string;
    item_type_name: string;
    description: string;
    status_color: string;
    display_order: number | string;
    status: 'active' | 'inactive';
    maintain_stock: boolean;
    allow_purchase: boolean;
    allow_production: boolean;
    allow_stock_issue: boolean;
    allow_stock_transfer: boolean;
    allow_stock_adjustment: boolean;
    allow_negative_stock: boolean;
    track_batch_lot: boolean;
    track_serial_number: boolean;
    can_be_used_as_bom_component: boolean;
    can_be_produced: boolean;
    can_be_used_in_production: boolean;
    can_be_dispatched: boolean;
    remarks: string;
}

const props = defineProps<{
    form: ItemTypeFormState;
    errors: Record<string, string>;
    nextCodePreview?: string;
    isEdit?: boolean;
    systemKey?: string | null;
}>();

const colorPresets = [
    '#3B82F6',
    '#6366F1',
    '#F59E0B',
    '#8B5CF6',
    '#10B981',
    '#0EA5E9',
    '#14B8A6',
    '#64748B',
    '#EF4444',
];

const stockDependentKeys: Array<
    keyof Pick<
        ItemTypeFormState,
        | 'allow_stock_issue'
        | 'allow_stock_transfer'
        | 'allow_stock_adjustment'
        | 'allow_negative_stock'
        | 'track_batch_lot'
        | 'track_serial_number'
    >
> = [
    'allow_stock_issue',
    'allow_stock_transfer',
    'allow_stock_adjustment',
    'allow_negative_stock',
    'track_batch_lot',
    'track_serial_number',
];

watch(
    () => props.form.maintain_stock,
    (maintained) => {
        if (!maintained) {
            for (const key of stockDependentKeys) {
                props.form[key] = false;
            }
        }
    }
);

const normalizedName = computed(() =>
    props.form.item_type_name.trim().replace(/\s+/g, ' ').toLowerCase()
);

const isScrapMaterial = computed(
    () =>
        props.systemKey === 'scrap' ||
        normalizedName.value === 'scrap material'
);

const isFinishedGoods = computed(
    () =>
        props.systemKey === 'finished_good' ||
        normalizedName.value === 'finished goods'
);

const conflictHints = computed<string[]>(() => {
    const hints: string[] = [];

    if (
        !props.form.maintain_stock &&
        stockDependentKeys.some((k) => props.form[k])
    ) {
        hints.push(
            'Stock-dependent options (Issue, Transfer, Adjustment, Negative Stock, Batch/Lot) must be disabled when Maintain Stock is off.'
        );
    }

    if (props.form.can_be_produced && !props.form.allow_production) {
        hints.push(
            'Can Be Produced requires Allow Production to be enabled.'
        );
    }

    if (
        isScrapMaterial.value &&
        (props.form.allow_production ||
            props.form.can_be_produced ||
            props.form.can_be_used_in_production ||
            props.form.can_be_dispatched)
    ) {
        hints.push(
            'Scrap Material cannot have Production or Dispatch flags enabled.'
        );
    }

    if (isFinishedGoods.value && !props.form.can_be_dispatched) {
        hints.push(
            'Finished Goods must have Can Be Dispatched enabled.'
        );
    }

    return hints;
});

const inventoryToggles: Array<{
    key: keyof Pick<
        ItemTypeFormState,
        | 'maintain_stock'
        | 'allow_purchase'
        | 'allow_production'
        | 'allow_stock_issue'
        | 'allow_stock_transfer'
        | 'allow_stock_adjustment'
        | 'allow_negative_stock'
        | 'track_batch_lot'
    >;
    label: string;
    help: string;
    requiresMaintainStock?: boolean;
}> = [
    {
        key: 'maintain_stock',
        label: 'Maintain Stock',
        help: 'Track inventory balances and stock ledger entries for items of this type.',
    },
    {
        key: 'allow_purchase',
        label: 'Allow Purchase',
        help: 'Permit items of this type to be procured via purchase orders and GRNs.',
    },
    {
        key: 'allow_production',
        label: 'Allow Production',
        help: 'Allow production orders to manufacture items of this type.',
    },
    {
        key: 'allow_stock_issue',
        label: 'Allow Stock Issue',
        help: 'Allow issuing stock for production or internal consumption.',
        requiresMaintainStock: true,
    },
    {
        key: 'allow_stock_transfer',
        label: 'Allow Stock Transfer',
        help: 'Allow transferring stock between warehouses, locations, or racks.',
        requiresMaintainStock: true,
    },
    {
        key: 'allow_stock_adjustment',
        label: 'Allow Stock Adjustment',
        help: 'Allow quantity adjustments during cycle counts or write-offs.',
        requiresMaintainStock: true,
    },
    {
        key: 'allow_negative_stock',
        label: 'Allow Negative Stock',
        help: 'Permit stock issues even when on-hand quantity drops below zero.',
        requiresMaintainStock: true,
    },
    {
        key: 'track_batch_lot',
        label: 'Track Batch / Lot',
        help: 'Enforce batch or lot number tracking on receipts and issues.',
        requiresMaintainStock: true,
    },
];

const productionToggles: Array<{
    key: keyof Pick<
        ItemTypeFormState,
        | 'can_be_produced'
        | 'can_be_used_in_production'
        | 'can_be_dispatched'
    >;
    label: string;
    help: string;
}> = [
    {
        key: 'can_be_produced',
        label: 'Can Be Produced',
        help: 'Mark items of this type as manufacturable output (requires Allow Production).',
    },
    {
        key: 'can_be_used_in_production',
        label: 'Can Be Used in Production',
        help: 'Allow items of this type to be consumed during manufacturing.',
    },
    {
        key: 'can_be_dispatched',
        label: 'Can Be Dispatched',
        help: 'Allow items of this type to be picked and shipped to customers.',
    },
];
</script>

<template>
    <div class="space-y-6">
        <!-- Conflict / Dependency Hints -->
        <div
            v-if="conflictHints.length > 0"
            class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-800"
            role="alert"
        >
            <div class="flex items-start gap-2.5">
                <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                <div class="space-y-1">
                    <p class="font-semibold">Configuration Rule Conflict</p>
                    <ul class="list-disc space-y-0.5 pl-4">
                        <li v-for="(hint, idx) in conflictHints" :key="idx">
                            {{ hint }}
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Basic Information -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-semibold text-slate-900">
                Basic Information
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Define the item type code, name, display color, order, and active state.
            </p>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label
                        for="it-code"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Item Type Code
                    </label>
                    <input
                        id="it-code"
                        :value="
                            isEdit
                                ? form.item_type_code
                                : nextCodePreview || form.item_type_code || 'ITP-001'
                        "
                        type="text"
                        maxlength="30"
                        readonly
                        aria-readonly="true"
                        class="mt-1 w-full cursor-not-allowed rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm font-semibold text-slate-600 uppercase focus:outline-none"
                    />
                    <p v-if="errors.item_type_code" class="mt-1 text-xs text-rose-600">
                        {{ errors.item_type_code }}
                    </p>
                    <p v-else class="mt-1 text-[11px] text-slate-500">
                        Auto-generated sequential item type code.
                    </p>
                </div>

                <div>
                    <label
                        for="it-name"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Item Type Name <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="it-name"
                        v-model="form.item_type_name"
                        type="text"
                        maxlength="150"
                        required
                        placeholder="e.g. Raw Material, Semi-Finished Goods"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                    <p v-if="errors.item_type_name" class="mt-1 text-xs text-rose-600">
                        {{ errors.item_type_name }}
                    </p>
                </div>

                <div>
                    <label
                        for="it-color"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Status Color
                    </label>
                    <div class="mt-1 flex items-center gap-2">
                        <input
                            id="it-color-picker"
                            v-model="form.status_color"
                            type="color"
                            class="h-9 w-11 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5"
                            aria-label="Pick status color"
                        />
                        <input
                            id="it-color"
                            v-model="form.status_color"
                            type="text"
                            maxlength="30"
                            placeholder="#3B82F6"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm text-slate-900 uppercase focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                        />
                    </div>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <button
                            v-for="preset in colorPresets"
                            :key="preset"
                            type="button"
                            class="h-5 w-5 rounded-full ring-1 ring-slate-300 transition hover:scale-110"
                            :class="{
                                'ring-2 ring-slate-900 ring-offset-1':
                                    form.status_color.toUpperCase() === preset,
                            }"
                            :style="{ backgroundColor: preset }"
                            :title="preset"
                            :aria-label="`Select color ${preset}`"
                            :aria-pressed="form.status_color?.toUpperCase() === preset.toUpperCase()"
                            @click="form.status_color = preset"
                        />
                    </div>
                    <p v-if="errors.status_color" class="mt-1 text-xs text-rose-600">
                        {{ errors.status_color }}
                    </p>
                </div>

                <div>
                    <label
                        for="it-display-order"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Display Order
                    </label>
                    <input
                        id="it-display-order"
                        v-model="form.display_order"
                        type="number"
                        min="0"
                        max="999999"
                        placeholder="0"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                    <p v-if="errors.display_order" class="mt-1 text-xs text-rose-600">
                        {{ errors.display_order }}
                    </p>
                </div>

                <div>
                    <label
                        for="it-status"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Status <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="it-status"
                        v-model="form.status"
                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <p v-if="errors.status" class="mt-1 text-xs text-rose-600">
                        {{ errors.status }}
                    </p>
                </div>

                <div class="sm:col-span-2">
                    <label
                        for="it-description"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Description
                    </label>
                    <textarea
                        id="it-description"
                        v-model="form.description"
                        rows="2"
                        maxlength="2000"
                        placeholder="Describe how items of this type are classified and used..."
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                    <p v-if="errors.description" class="mt-1 text-xs text-rose-600">
                        {{ errors.description }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Inventory Configuration (9 toggles) -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">
                        Inventory Configuration
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Control stock maintenance, procurement, movement permissions, and traceability.
                    </p>
                </div>
                <span
                    v-if="!form.maintain_stock"
                    class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600"
                >
                    <Info class="h-3.5 w-3.5" />
                    Non-stock: movement &amp; tracking flags disabled
                </span>
            </div>

            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label
                    v-for="toggle in inventoryToggles"
                    :key="toggle.key"
                    class="flex items-start gap-3 rounded-lg border p-3 transition"
                    :class="
                        toggle.requiresMaintainStock && !form.maintain_stock
                            ? 'cursor-not-allowed border-slate-100 bg-slate-50 opacity-60'
                            : 'cursor-pointer border-slate-200 hover:border-slate-300 hover:bg-slate-50/70'
                    "
                >
                    <input
                        v-model="form[toggle.key]"
                        type="checkbox"
                        :disabled="
                            Boolean(toggle.requiresMaintainStock && !form.maintain_stock)
                        "
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500 disabled:cursor-not-allowed"
                    />
                    <div>
                        <span class="block text-sm font-medium text-slate-900">
                            {{ toggle.label }}
                        </span>
                        <span class="block text-xs text-slate-500">
                            {{ toggle.help }}
                        </span>
                        <p
                            v-if="errors[toggle.key]"
                            class="mt-1 text-xs text-rose-600"
                        >
                            {{ errors[toggle.key] }}
                        </p>
                    </div>
                </label>
            </div>
        </section>

        <!-- Production & Dispatch Configuration (3 toggles) -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-semibold text-slate-900">
                Production &amp; Dispatch Configuration
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Define manufacturing eligibility and customer dispatch rules.
            </p>

            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label
                    v-for="toggle in productionToggles"
                    :key="toggle.key"
                    class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 p-3 transition hover:border-slate-300 hover:bg-slate-50/70"
                >
                    <input
                        v-model="form[toggle.key]"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                    />
                    <div>
                        <span class="block text-sm font-medium text-slate-900">
                            {{ toggle.label }}
                        </span>
                        <span class="block text-xs text-slate-500">
                            {{ toggle.help }}
                        </span>
                        <p
                            v-if="errors[toggle.key]"
                            class="mt-1 text-xs text-rose-600"
                        >
                            {{ errors[toggle.key] }}
                        </p>
                    </div>
                </label>
            </div>
        </section>

        <!-- Additional Details -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-semibold text-slate-900">
                Additional Details
            </h2>
            <div class="mt-3">
                <label
                    for="it-remarks"
                    class="block text-xs font-medium text-slate-700"
                >
                    Remarks
                </label>
                <textarea
                    id="it-remarks"
                    v-model="form.remarks"
                    rows="2"
                    maxlength="2000"
                    placeholder="Optional internal notes or SOP references..."
                    class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                />
                <p v-if="errors.remarks" class="mt-1 text-xs text-rose-600">
                    {{ errors.remarks }}
                </p>
            </div>
        </section>
    </div>
</template>
