<script setup lang="ts">
export interface StockStatusFormState {
    status_code: string;
    status_name: string;
    description: string;
    status_color: string;
    display_order: number | string;
    status: 'active' | 'inactive';
    available_for_production: boolean;
    available_for_stock_issue: boolean;
    available_for_transfer: boolean;
    available_for_dispatch: boolean;
    allow_stock_reservation: boolean;
    requires_quality_inspection: boolean;
    requires_approval_to_release: boolean;
    allow_stock_adjustment: boolean;
    remarks: string;
}

defineProps<{
    form: StockStatusFormState;
    errors: Record<string, string>;
    nextCodePreview?: string;
    isEdit?: boolean;
}>();

const colorPresets = [
    '#10B981',
    '#3B82F6',
    '#F59E0B',
    '#EF4444',
    '#DC2626',
    '#8B5CF6',
    '#F97316',
    '#6B7280',
    '#475569',
];

const ruleToggles: Array<{
    key: keyof Pick<
        StockStatusFormState,
        | 'available_for_production'
        | 'available_for_stock_issue'
        | 'available_for_transfer'
        | 'available_for_dispatch'
        | 'allow_stock_reservation'
        | 'requires_quality_inspection'
        | 'requires_approval_to_release'
        | 'allow_stock_adjustment'
    >;
    label: string;
    help: string;
}> = [
    {
        key: 'available_for_production',
        label: 'Available for Production',
        help: 'Allow stock with this status to be consumed in production orders.',
    },
    {
        key: 'available_for_stock_issue',
        label: 'Available for Stock Issue',
        help: 'Allow stock to be issued for shop-floor or internal requests.',
    },
    {
        key: 'available_for_transfer',
        label: 'Available for Transfer',
        help: 'Allow stock transfers between warehouses, locations, or racks.',
    },
    {
        key: 'available_for_dispatch',
        label: 'Available for Dispatch',
        help: 'Allow stock to be picked and dispatched to customers.',
    },
    {
        key: 'allow_stock_reservation',
        label: 'Allow Stock Reservation',
        help: 'Allow orders to reserve stock carrying this status.',
    },
    {
        key: 'requires_quality_inspection',
        label: 'Requires Quality Inspection',
        help: 'Flag stock with this status for mandatory quality inspection.',
    },
    {
        key: 'requires_approval_to_release',
        label: 'Requires Approval to Release',
        help: 'Require authorized user approval before releasing stock from this status.',
    },
    {
        key: 'allow_stock_adjustment',
        label: 'Allow Stock Adjustment',
        help: 'Allow stock count or write-off adjustments for this status.',
    },
];
</script>

<template>
    <div class="space-y-6">
        <!-- Basic Information -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-semibold text-slate-900">
                Basic Information
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Define the stock status code, name, category, display color, and active state.
            </p>

            <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label
                        for="ss-code"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Status Code
                    </label>
                    <input
                        id="ss-code"
                        :value="
                            isEdit
                                ? form.status_code
                                : nextCodePreview || form.status_code || 'STS-001'
                        "
                        type="text"
                        maxlength="30"
                        readonly
                        aria-readonly="true"
                        class="mt-1 w-full cursor-not-allowed rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm font-semibold text-slate-600 uppercase focus:outline-none"
                    />
                    <p v-if="errors.status_code" class="mt-1 text-xs text-rose-600">
                        {{ errors.status_code }}
                    </p>
                    <p v-else class="mt-1 text-[11px] text-slate-500">
                        Auto-generated sequential status code.
                    </p>
                </div>

                <div>
                    <label
                        for="ss-name"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Status Name <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="ss-name"
                        v-model="form.status_name"
                        type="text"
                        maxlength="150"
                        required
                        placeholder="e.g. Available, Quality Hold"
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                    <p v-if="errors.status_name" class="mt-1 text-xs text-rose-600">
                        {{ errors.status_name }}
                    </p>
                </div>

                <div>
                    <label
                        for="ss-color"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Status Color
                    </label>
                    <div class="mt-1 flex items-center gap-2">
                        <input
                            id="ss-color-picker"
                            v-model="form.status_color"
                            type="color"
                            class="h-9 w-11 cursor-pointer rounded-lg border border-slate-300 bg-white p-0.5"
                            aria-label="Pick status color"
                        />
                        <input
                            id="ss-color"
                            v-model="form.status_color"
                            type="text"
                            maxlength="30"
                            placeholder="#10B981"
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
                            @click="form.status_color = preset"
                        />
                    </div>
                    <p v-if="errors.status_color" class="mt-1 text-xs text-rose-600">
                        {{ errors.status_color }}
                    </p>
                </div>

                <div>
                    <label
                        for="ss-display-order"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Display Order
                    </label>
                    <input
                        id="ss-display-order"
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
                        for="ss-status"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Status <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="ss-status"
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
                        for="ss-description"
                        class="block text-xs font-medium text-slate-700"
                    >
                        Description
                    </label>
                    <textarea
                        id="ss-description"
                        v-model="form.description"
                        rows="2"
                        maxlength="2000"
                        placeholder="Describe when this stock status applies..."
                        class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 focus:outline-none"
                    />
                    <p v-if="errors.description" class="mt-1 text-xs text-rose-600">
                        {{ errors.description }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Inventory Configuration -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-semibold text-slate-900">
                Inventory Configuration
            </h2>
            <p class="mt-0.5 text-xs text-slate-500">
                Control which inventory operations, quality gates, and release approvals apply to stock in this status.
            </p>

            <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label
                    v-for="rule in ruleToggles"
                    :key="rule.key"
                    class="flex cursor-pointer items-start gap-3 rounded-lg border border-slate-200 p-3 transition hover:border-slate-300 hover:bg-slate-50/70"
                >
                    <input
                        v-model="form[rule.key]"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                    />
                    <div>
                        <span class="block text-sm font-medium text-slate-900">
                            {{ rule.label }}
                        </span>
                        <span class="block text-xs text-slate-500">
                            {{ rule.help }}
                        </span>
                    </div>
                </label>
            </div>
        </section>

        <!-- Additional -->
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-xs">
            <h2 class="text-sm font-semibold text-slate-900">
                Additional Details
            </h2>
            <div class="mt-3">
                <label
                    for="ss-remarks"
                    class="block text-xs font-medium text-slate-700"
                >
                    Remarks
                </label>
                <textarea
                    id="ss-remarks"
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
