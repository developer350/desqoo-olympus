<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import { routes } from '@/lib/routes';
import type { BaseUnitOption, UnitRecord } from '@/types/units';

interface Props {
    mode: 'create' | 'edit';
    unit?: UnitRecord;
    nextCodePreview?: string;
    baseUnitOptions: BaseUnitOption[];
    isModal?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    unit: undefined,
    nextCodePreview: 'UOM-001',
    isModal: false,
});

const emit = defineEmits<{
    close: [];
    saved: [];
}>();

const form = useForm({
    unit_code: props.mode === 'edit' ? (props.unit?.unit_code ?? '') : '',
    unit_name: props.unit?.unit_name ?? '',
    unit_symbol: props.unit?.unit_symbol ?? '',
    is_base_unit: props.unit?.is_base_unit ?? false,
    base_unit_id: props.unit?.base_unit_id ?? null,
    conversion_factor: props.unit?.conversion_factor ?? '1',
    is_variable_factor: props.unit?.is_variable_factor ?? false,
    allow_decimal_quantity: props.unit?.allow_decimal_quantity ?? false,
    decimal_precision: props.unit?.decimal_precision ?? 0,
    display_order: props.unit?.display_order ?? 0,
    description: props.unit?.description ?? '',
    remarks: props.unit?.remarks ?? '',
    status: props.unit?.status ?? 'active',
    save_and_another: false,
    from_modal: props.isModal,
});

const duplicateCodeError = ref<string | null>(null);
const duplicateSymbolError = ref<string | null>(null);
const codeInputRef = ref<HTMLInputElement | null>(null);
const symbolInputRef = ref<HTMLInputElement | null>(null);
let codeCheckTimer: ReturnType<typeof setTimeout> | null = null;
let symbolCheckTimer: ReturnType<typeof setTimeout> | null = null;

const codeError = computed(() => duplicateCodeError.value || form.errors.unit_code || null);
const symbolError = computed(() => duplicateSymbolError.value || form.errors.unit_symbol || null);

const filteredBaseUnits = computed(() =>
    props.baseUnitOptions.filter((b) => b.id !== props.unit?.id)
);

const selectedBaseUnit = computed(() =>
    filteredBaseUnits.value.find((b) => b.id === Number(form.base_unit_id)) ?? null
);

watch(
    () => form.is_base_unit,
    (isBase) => {
        if (isBase) {
            form.base_unit_id = null;
            form.conversion_factor = '1';
            form.is_variable_factor = false;
        } else if (!form.base_unit_id && filteredBaseUnits.value.length > 0) {
            form.base_unit_id = filteredBaseUnits.value[0].id;
        }
    }
);

watch(
    () => form.allow_decimal_quantity,
    (allowed) => {
        if (!allowed) {
            form.decimal_precision = 0;
        } else if (form.decimal_precision < 1 || form.decimal_precision > 6) {
            form.decimal_precision = 2;
        }
    }
);

async function checkDuplicateCode(): Promise<void> {
    const trimmed = form.unit_code.trim();
    if (!trimmed) {
        duplicateCodeError.value = null;
        return;
    }

    try {
        const response = await axios.get<{ exists: boolean; message: string | null }>(
            routes.unitsCheckCode,
            {
                params: {
                    code: trimmed,
                    ignore_id: props.mode === 'edit' ? props.unit?.id : undefined,
                },
            }
        );
        duplicateCodeError.value = response.data.exists
            ? (response.data.message ?? 'Unit code already exists.')
            : null;
    } catch {
        // Ignore network errors
    }
}

async function checkDuplicateSymbol(): Promise<void> {
    const trimmed = form.unit_symbol.trim();
    if (!trimmed) {
        duplicateSymbolError.value = null;
        return;
    }

    try {
        const response = await axios.get<{ exists: boolean; message: string | null }>(
            routes.unitsCheckSymbol,
            {
                params: {
                    symbol: trimmed,
                    ignore_id: props.mode === 'edit' ? props.unit?.id : undefined,
                },
            }
        );
        duplicateSymbolError.value = response.data.exists
            ? (response.data.message ?? 'Unit symbol already exists.')
            : null;
    } catch {
        // Ignore network errors
    }
}

function onCodeInput(): void {
    duplicateCodeError.value = null;
    if (codeCheckTimer) {
        clearTimeout(codeCheckTimer);
    }
    codeCheckTimer = setTimeout(() => {
        void checkDuplicateCode();
    }, 300);
}

function onSymbolInput(): void {
    duplicateSymbolError.value = null;
    if (symbolCheckTimer) {
        clearTimeout(symbolCheckTimer);
    }
    symbolCheckTimer = setTimeout(() => {
        void checkDuplicateSymbol();
    }, 300);
}

function onDisplayOrderInput(event: Event): void {
    const raw = (event.target as HTMLInputElement).value;
    form.display_order = raw === '' ? 0 : Number(raw);
}

function submit(saveAndAnother = false): void {
    if (duplicateCodeError.value) {
        codeInputRef.value?.focus();
        return;
    }

    if (duplicateSymbolError.value) {
        symbolInputRef.value?.focus();
        return;
    }

    form.save_and_another = saveAndAnother;
    form.from_modal = props.isModal;

    if (props.mode === 'create') {
        form.post(routes.units, {
            preserveScroll: true,
            onSuccess: () => {
                if (props.isModal) {
                    emit('saved');
                }
            },
        });
    } else if (props.unit) {
        form.put(routes.unitUpdate(props.unit.id), {
            preserveScroll: true,
            onSuccess: () => {
                if (props.isModal) {
                    emit('saved');
                }
            },
        });
    }
}
</script>

<template>
    <form class="space-y-6" @submit.prevent="submit(false)">
        <!-- Section A: Basic Information -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="mb-5 border-b border-slate-100 pb-3">
                <h2 class="text-base font-bold text-slate-900">
                    A. Basic Information
                </h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Unit code, display name, and symbol.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <!-- Unit Code -->
                <div>
                    <label
                        for="unit_code"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Unit Code
                    </label>
                    <input
                        id="unit_code"
                        ref="codeInputRef"
                        :value="mode === 'create' ? nextCodePreview : form.unit_code"
                        type="text"
                        maxlength="30"
                        readonly
                        :aria-invalid="Boolean(codeError)"
                        :aria-describedby="codeError ? 'unit_code_error' : undefined"
                        class="mt-1.5 w-full cursor-not-allowed rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 font-mono text-sm text-slate-600 focus:outline-none"
                    />
                    <p v-if="codeError" id="unit_code_error" class="mt-1 text-xs text-rose-600">{{ codeError }}</p>
                    <p v-else-if="mode === 'create'" class="mt-1 text-[11px] text-slate-500">
                        Auto-generated system code.
                    </p>
                </div>

                <!-- Unit Symbol -->
                <div>
                    <label
                        for="unit_symbol"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Unit Symbol <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="unit_symbol"
                        ref="symbolInputRef"
                        v-model="form.unit_symbol"
                        type="text"
                        required
                        maxlength="20"
                        placeholder="e.g., kg, pcs, m²"
                        :aria-invalid="Boolean(symbolError)"
                        :aria-describedby="symbolError ? 'unit_symbol_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 font-mono text-sm text-slate-900 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        :class="symbolError ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                        @input="onSymbolInput"
                        @blur="checkDuplicateSymbol"
                    />
                    <p v-if="symbolError" id="unit_symbol_error" class="mt-1 text-xs text-rose-600">{{ symbolError }}</p>
                </div>

                <!-- Unit Name -->
                <div class="md:col-span-2">
                    <label
                        for="unit_name"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Unit Name <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="unit_name"
                        v-model="form.unit_name"
                        type="text"
                        required
                        maxlength="100"
                        placeholder="e.g., Kilogram, Square Metre"
                        :aria-invalid="Boolean(form.errors.unit_name)"
                        :aria-describedby="form.errors.unit_name ? 'unit_name_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-900 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        :class="form.errors.unit_name ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    />
                    <p v-if="form.errors.unit_name" id="unit_name_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.unit_name }}
                    </p>
                </div>

                <!-- Description -->
                <div class="md:col-span-2">
                    <label
                        for="description"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Description
                    </label>
                    <textarea
                        id="description"
                        v-model="form.description"
                        rows="2"
                        maxlength="2000"
                        placeholder="Optional description of how this unit is used..."
                        :aria-invalid="Boolean(form.errors.description)"
                        :aria-describedby="form.errors.description ? 'description_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-900 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        :class="form.errors.description ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    />
                    <p v-if="form.errors.description" id="description_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.description }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Section B: Unit Configuration -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-5">
            <div class="border-b border-slate-100 pb-3">
                <h2 class="text-base font-bold text-slate-900">
                    B. Unit Configuration
                </h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Base unit relationship, conversion factor, and decimal quantity precision.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <!-- Is Base Unit -->
                <div class="md:col-span-2">
                    <label class="inline-flex items-center gap-3 rounded-lg border border-slate-200 px-4 py-3 cursor-pointer hover:bg-slate-50">
                        <input
                            v-model="form.is_base_unit"
                            type="checkbox"
                            :aria-invalid="Boolean(form.errors.is_base_unit)"
                            :aria-describedby="form.errors.is_base_unit ? 'is_base_unit_error' : undefined"
                            class="h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                        />
                        <div>
                            <span class="block text-sm font-semibold text-slate-800">Base Unit</span>
                            <span class="block text-xs text-slate-500">
                                A base unit anchors conversion for its derived units (factor is locked to 1).
                            </span>
                        </div>
                    </label>
                    <p v-if="form.errors.is_base_unit" id="is_base_unit_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.is_base_unit }}
                    </p>
                </div>

                <!-- Base Unit -->
                <div>
                    <label
                        for="base_unit_id"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Base Unit
                    </label>
                    <select
                        id="base_unit_id"
                        v-model="form.base_unit_id"
                        :disabled="form.is_base_unit"
                        :aria-invalid="Boolean(form.errors.base_unit_id)"
                        :aria-describedby="form.errors.base_unit_id ? 'base_unit_id_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600/20 focus:outline-none disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400"
                        :class="form.errors.base_unit_id ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    >
                        <option :value="null">
                            {{ form.is_base_unit ? 'Self (Base Unit)' : 'Select base unit...' }}
                        </option>
                        <option v-for="base in filteredBaseUnits" :key="base.id" :value="base.id">
                            {{ base.unit_name }} ({{ base.unit_symbol }})
                        </option>
                    </select>
                    <p v-if="form.errors.base_unit_id" id="base_unit_id_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.base_unit_id }}
                    </p>
                </div>

                <!-- Conversion Factor -->
                <div>
                    <label
                        for="conversion_factor"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Conversion Factor
                    </label>
                    <input
                        id="conversion_factor"
                        v-model="form.conversion_factor"
                        type="text"
                        inputmode="decimal"
                        :disabled="form.is_base_unit"
                        :aria-invalid="Boolean(form.errors.conversion_factor)"
                        :aria-describedby="form.errors.conversion_factor ? 'conversion_factor_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 font-mono text-sm text-slate-900 focus:ring-2 focus:ring-blue-600/20 focus:outline-none disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400"
                        :class="form.errors.conversion_factor ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    />
                    <p v-if="form.errors.conversion_factor" id="conversion_factor_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.conversion_factor }}
                    </p>
                </div>
            </div>

            <!-- Live Conversion Banner -->
            <div class="rounded-xl border border-blue-200 bg-blue-50/70 px-4 py-3 text-sm text-blue-950">
                <span class="text-xs font-semibold uppercase tracking-wide text-blue-700">Live Preview:</span>
                <span v-if="form.is_base_unit" class="ml-2 font-mono font-semibold">
                    1 {{ form.unit_symbol || 'Unit' }} = 1 × {{ form.unit_symbol || 'Unit' }} (Base Unit)
                </span>
                <span v-else class="ml-2 font-mono font-semibold">
                    1 {{ form.unit_symbol || 'Unit' }} = {{ form.conversion_factor || '1' }} × {{ selectedBaseUnit?.unit_symbol || 'Base Unit' }}
                </span>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 cursor-pointer hover:bg-slate-50" :class="{ 'opacity-50 pointer-events-none': form.is_base_unit }">
                    <input
                        v-model="form.is_variable_factor"
                        type="checkbox"
                        :disabled="form.is_base_unit"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-sm font-semibold text-slate-800">Variable Factor</span>
                        <span class="block text-[11px] text-slate-500">Conversion depends on item (e.g., Box/Set)</span>
                    </div>
                </label>

                <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 cursor-pointer hover:bg-slate-50">
                    <input
                        v-model="form.allow_decimal_quantity"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-sm font-semibold text-slate-800">Allow Decimal Quantity</span>
                        <span class="block text-[11px] text-slate-500">Permit fractional quantities</span>
                    </div>
                </label>

                <div>
                    <label
                        for="decimal_precision"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Decimal Precision (1–6)
                    </label>
                    <input
                        id="decimal_precision"
                        v-model.number="form.decimal_precision"
                        type="number"
                        :min="form.allow_decimal_quantity ? 1 : 0"
                        :max="form.allow_decimal_quantity ? 6 : 0"
                        :disabled="!form.allow_decimal_quantity"
                        :aria-invalid="Boolean(form.errors.decimal_precision)"
                        :aria-describedby="form.errors.decimal_precision ? 'decimal_precision_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-900 focus:ring-2 focus:ring-blue-600/20 focus:outline-none disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400"
                        :class="form.errors.decimal_precision ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    />
                    <p v-if="form.errors.decimal_precision" id="decimal_precision_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.decimal_precision }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Section C: Additional Information -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="mb-5 border-b border-slate-100 pb-3">
                <h2 class="text-base font-bold text-slate-900">
                    C. Additional Information
                </h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Display ordering, remarks, and active status.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <div>
                    <label
                        for="display_order"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Display Order
                    </label>
                    <input
                        id="display_order"
                        :value="form.display_order === 0 ? '' : form.display_order"
                        type="number"
                        min="0"
                        max="999999"
                        placeholder="0"
                        @input="onDisplayOrderInput"
                        :aria-invalid="Boolean(form.errors.display_order)"
                        :aria-describedby="form.errors.display_order ? 'display_order_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-900 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        :class="form.errors.display_order ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    />
                    <p v-if="form.errors.display_order" id="display_order_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.display_order }}
                    </p>
                </div>

                <div>
                    <label
                        for="status"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Status
                    </label>
                    <select
                        id="status"
                        v-model="form.status"
                        :aria-invalid="Boolean(form.errors.status)"
                        :aria-describedby="form.errors.status ? 'status_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        :class="form.errors.status ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                    <p v-if="form.errors.status" id="status_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.status }}
                    </p>
                </div>

                <div class="md:col-span-2">
                    <label
                        for="remarks"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Remarks
                    </label>
                    <textarea
                        id="remarks"
                        v-model="form.remarks"
                        rows="2"
                        maxlength="2000"
                        placeholder="Optional internal notes..."
                        :aria-invalid="Boolean(form.errors.remarks)"
                        :aria-describedby="form.errors.remarks ? 'remarks_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-900 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        :class="form.errors.remarks ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    />
                    <p v-if="form.errors.remarks" id="remarks_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.remarks }}
                    </p>
                </div>
            </div>
        </section>

        <!-- Actions -->
        <div class="flex flex-wrap items-center justify-end gap-3">
            <button
                v-if="isModal"
                type="button"
                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                @click="emit('close')"
            >
                Cancel
            </button>
            <Link
                v-else
                :href="routes.units"
                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
                Cancel
            </Link>
            <button
                v-if="mode === 'create'"
                type="button"
                :disabled="form.processing"
                class="rounded-lg border border-blue-300 bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-800 hover:bg-blue-100 disabled:opacity-50"
                @click="submit(true)"
            >
                Save &amp; Add Another
            </button>
            <button
                type="submit"
                :disabled="form.processing"
                class="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-blue-800 disabled:opacity-50"
            >
                <Save class="h-4 w-4" aria-hidden="true" />
                {{ form.processing ? 'Saving...' : mode === 'create' ? 'Create Unit' : 'Update Unit' }}
            </button>
        </div>
    </form>
</template>
