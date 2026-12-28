<script setup lang="ts">
import { computed, ref } from 'vue';
import axios from 'axios';
import { Link, useForm } from '@inertiajs/vue3';
import { Save } from 'lucide-vue-next';
import { routes } from '@/lib/routes';
import type {
    ItemCategoryRecord,
    ItemTypeOption,
    ParentCategoryOption,
    UnitOption,
} from '@/types/item-categories';

interface Props {
    mode: 'create' | 'edit';
    category?: ItemCategoryRecord;
    nextCodePreview?: string;
    parentOptions: ParentCategoryOption[];
    itemTypes: ItemTypeOption[];
    unitOptions: UnitOption[];
    preselectedParentId?: number | null;
    isModal?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    category: undefined,
    nextCodePreview: 'CAT-001',
    preselectedParentId: null,
    isModal: false,
});

const emit = defineEmits<{
    close: [];
    saved: [];
}>();

const form = useForm({
    category_code: props.mode === 'edit' ? (props.category?.category_code ?? '') : '',
    category_name: props.category?.category_name ?? '',
    parent_id:
        props.mode === 'edit'
            ? (props.category?.parent_id ?? null)
            : (props.preselectedParentId ?? null),
    description: props.category?.description ?? '',
    default_item_type: props.category?.default_item_type ?? '',
    default_unit_id: props.category?.default_unit_id ?? null,
    track_inventory: props.category?.track_inventory ?? true,
    allow_batch_tracking: props.category?.allow_batch_tracking ?? false,
    allow_serial_tracking: props.category?.allow_serial_tracking ?? false,
    allow_variants: props.category?.allow_variants ?? false,
    display_order: props.category?.display_order ?? 0,
    remarks: props.category?.remarks ?? '',
    status: props.category?.status ?? 'active',
    save_and_another: false,
    from_modal: props.isModal,
});

const duplicateCodeError = ref<string | null>(null);
const isCheckingCode = ref(false);
let codeCheckTimer: ReturnType<typeof setTimeout> | null = null;

const codeError = computed(
    () => duplicateCodeError.value || form.errors.category_code || null
);

const groupedUnitOptions = computed(() => {
    const groups = new Map<string, UnitOption[]>();
    for (const unit of props.unitOptions) {
        const groupName = unit.category_name || 'Other';
        const existing = groups.get(groupName) ?? [];
        existing.push(unit);
        groups.set(groupName, existing);
    }
    return Array.from(groups.entries()).map(([label, options]) => ({
        label,
        options,
    }));
});

async function checkDuplicateCode(): Promise<void> {
    const trimmed = form.category_code.trim();
    if (!trimmed) {
        duplicateCodeError.value = null;
        return;
    }

    isCheckingCode.value = true;
    try {
        const response = await axios.get<{ exists: boolean; message: string | null }>(
            routes.itemCategoriesCheckCode,
            {
                params: {
                    code: trimmed,
                    ignore_id: props.mode === 'edit' ? props.category?.id : undefined,
                },
            }
        );
        duplicateCodeError.value = response.data.exists
            ? (response.data.message ?? 'Category code already exists.')
            : null;
    } catch {
        // Ignore network errors during live check; server validation enforces on submit
    } finally {
        isCheckingCode.value = false;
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

function submit(saveAndAnother = false): void {
    if (duplicateCodeError.value) {
        return;
    }
    form.save_and_another = saveAndAnother;
    form.from_modal = props.isModal;

    if (props.mode === 'create') {
        form.post(routes.itemCategories, {
            preserveScroll: true,
            onSuccess: () => {
                if (props.isModal) {
                    if (saveAndAnother) {
                        form.reset();
                        form.parent_id = props.preselectedParentId ?? null;
                        duplicateCodeError.value = null;
                    } else {
                        emit('saved');
                    }
                }
            },
        });
        return;
    }

    if (props.category) {
        form.patch(routes.itemCategoryUpdate(props.category.id), {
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
                    Core identification and description.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <!-- Category Code -->
                <div>
                    <label
                        for="category_code"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Category Code
                    </label>
                    <input
                        id="category_code"
                        v-model="form.category_code"
                        type="text"
                        maxlength="30"
                        :placeholder="mode === 'create' ? `Auto-generated (${nextCodePreview})` : ''"
                        :aria-invalid="codeError ? 'true' : undefined"
                        :aria-describedby="codeError ? 'category_code_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 font-mono text-sm uppercase text-slate-900 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        :class="codeError ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                        @input="onCodeInput"
                        @blur="checkDuplicateCode"
                    />
                    <p v-if="codeError" id="category_code_error" class="mt-1 text-xs text-rose-600">
                        {{ codeError }}
                    </p>
                    <p v-else class="mt-1 text-[11px] text-slate-500">
                        {{ mode === 'create' ? `Leave blank to auto-generate (${nextCodePreview}), or enter a unique code.` : 'Must be unique across all categories.' }}
                    </p>
                </div>

                <!-- Category Name -->
                <div>
                    <label
                        for="category_name"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Category Name <span class="text-rose-600">*</span>
                    </label>
                    <input
                        id="category_name"
                        v-model="form.category_name"
                        type="text"
                        required
                        maxlength="150"
                        placeholder="e.g. Steel Tubes"
                        :aria-invalid="form.errors.category_name ? 'true' : undefined"
                        :aria-describedby="form.errors.category_name ? 'category_name_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-900 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        :class="form.errors.category_name ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    />
                    <p v-if="form.errors.category_name" id="category_name_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.category_name }}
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
                        rows="3"
                        maxlength="2000"
                        placeholder="Optional description of items grouped under this category..."
                        :aria-invalid="form.errors.description ? 'true' : undefined"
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

        <!-- Section B: Inventory Configuration -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="mb-5 border-b border-slate-100 pb-3">
                <h2 class="text-base font-bold text-slate-900">
                    B. Inventory Configuration
                </h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Default classification and inventory tracking behavior for items in this category.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                <!-- Default Item Type -->
                <div>
                    <label
                        for="default_item_type"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Default Item Type
                    </label>
                    <select
                        id="default_item_type"
                        v-model="form.default_item_type"
                        :aria-invalid="form.errors.default_item_type ? 'true' : undefined"
                        :aria-describedby="form.errors.default_item_type ? 'default_item_type_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600/20 focus:outline-none"
                        :class="form.errors.default_item_type ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    >
                        <option value="">None</option>
                        <option
                            v-for="type in itemTypes"
                            :key="type.value"
                            :value="type.value"
                        >
                            {{ type.label }}
                        </option>
                    </select>
                    <p v-if="form.errors.default_item_type" id="default_item_type_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.default_item_type }}
                    </p>
                </div>

                <!-- Default Unit -->
                <div>
                    <label
                        for="default_unit_id"
                        class="block text-xs font-semibold text-slate-700 uppercase tracking-wide"
                    >
                        Default Unit
                    </label>
                    <select
                        id="default_unit_id"
                        v-model="form.default_unit_id"
                        :disabled="unitOptions.length === 0"
                        :aria-invalid="form.errors.default_unit_id ? 'true' : undefined"
                        :aria-describedby="form.errors.default_unit_id ? 'default_unit_id_error' : undefined"
                        class="mt-1.5 w-full rounded-lg border bg-white px-3 py-2 text-sm text-slate-800 focus:ring-2 focus:ring-blue-600/20 focus:outline-none disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400"
                        :class="form.errors.default_unit_id ? 'border-rose-400 focus:border-rose-500' : 'border-slate-300 focus:border-blue-600'"
                    >
                        <option :value="null">
                            {{ unitOptions.length === 0 ? 'Units master not yet configured' : 'None' }}
                        </option>
                        <optgroup
                            v-for="group in groupedUnitOptions"
                            :key="group.label"
                            :label="group.label"
                        >
                            <option
                                v-for="unit in group.options"
                                :key="unit.id"
                                :value="unit.id"
                            >
                                {{ unit.name }}{{ unit.unit_symbol ? ` (${unit.unit_symbol})` : unit.code ? ` (${unit.code})` : '' }}{{ unit.status === 'inactive' ? ' [Inactive]' : '' }}
                            </option>
                        </optgroup>
                    </select>
                    <p v-if="form.errors.default_unit_id" id="default_unit_id_error" class="mt-1 text-xs text-rose-600">
                        {{ form.errors.default_unit_id }}
                    </p>
                </div>
            </div>

            <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.track_inventory"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-sm font-semibold text-slate-800">Track Inventory</span>
                        <span class="block text-[11px] text-slate-500">Maintain stock balances</span>
                    </div>
                </label>

                <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.allow_batch_tracking"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-sm font-semibold text-slate-800">Batch Tracking</span>
                        <span class="block text-[11px] text-slate-500">Enable lot/batch numbers</span>
                    </div>
                </label>

                <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.allow_serial_tracking"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-sm font-semibold text-slate-800">Serial Tracking</span>
                        <span class="block text-[11px] text-slate-500">Track individual serials</span>
                    </div>
                </label>

                <label class="flex items-start gap-3 rounded-lg border border-slate-200 p-3 hover:bg-slate-50 cursor-pointer">
                    <input
                        v-model="form.allow_variants"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-blue-700 focus:ring-blue-600"
                    />
                    <div>
                        <span class="block text-sm font-semibold text-slate-800">Allow Variants</span>
                        <span class="block text-[11px] text-slate-500">Support size/color variants</span>
                    </div>
                </label>
            </div>
        </section>

        <!-- Section C: Additional Information -->
        <section class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs">
            <div class="mb-5 border-b border-slate-100 pb-3">
                <h2 class="text-base font-bold text-slate-900">
                    C. Additional Information
                </h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Display ordering, internal remarks, and active status.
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
                        v-model.number="form.display_order"
                        type="number"
                        min="0"
                        max="999999"
                        :aria-invalid="form.errors.display_order ? 'true' : undefined"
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
                        :aria-invalid="form.errors.status ? 'true' : undefined"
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
                        :aria-invalid="form.errors.remarks ? 'true' : undefined"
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
                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-xs transition-colors hover:bg-slate-50"
                @click="emit('close')"
            >
                Cancel
            </button>
            <Link
                v-else
                :href="routes.itemCategories"
                class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-xs transition-colors hover:bg-slate-50"
            >
                Cancel
            </Link>

            <button
                v-if="mode === 'create'"
                type="button"
                :disabled="form.processing"
                class="inline-flex items-center gap-2 rounded-lg border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-semibold text-blue-700 transition-colors hover:bg-blue-100 disabled:opacity-60"
                @click="submit(true)"
            >
                Save &amp; Add Another
            </button>

            <button
                type="submit"
                :disabled="form.processing"
                class="inline-flex items-center gap-2 rounded-lg bg-blue-700 px-5 py-2 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-blue-800 disabled:opacity-60"
            >
                <Save class="h-4 w-4" aria-hidden="true" />
                {{ form.processing ? 'Saving...' : 'Save Category' }}
            </button>
        </div>
    </form>
</template>
