<script setup lang="ts">
import { nextTick, onUnmounted, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import ItemTypeForm, {
    type ItemTypeFormState,
} from '@/Components/ItemTypes/ItemTypeForm.vue';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { ItemTypeRecord } from '@/types/item-types';

interface Props {
    open: boolean;
    mode: 'create' | 'edit';
    itemType?: ItemTypeRecord;
    nextCodePreview?: string;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    close: [];
    saved: [];
}>();

const modalContainerRef = ref<HTMLElement | null>(null);
const closeButtonRef = ref<HTMLButtonElement | null>(null);
const previouslyFocused = ref<HTMLElement | null>(null);
const errors = ref<Record<string, string>>({});
const processing = ref(false);

const form = reactive<ItemTypeFormState>({
    item_type_code: '',
    item_type_name: '',
    description: '',
    status_color: '#3B82F6',
    display_order: '',
    status: 'active',
    maintain_stock: true,
    allow_purchase: true,
    allow_production: false,
    allow_stock_issue: true,
    allow_stock_transfer: true,
    allow_stock_adjustment: true,
    allow_negative_stock: false,
    track_batch_lot: false,
    track_serial_number: false,
    can_be_used_as_bom_component: false,
    can_be_produced: false,
    can_be_used_in_production: false,
    can_be_dispatched: false,
    remarks: '',
});

function populateForm(): void {
    errors.value = {};
    if (props.mode === 'edit' && props.itemType) {
        const it = props.itemType;
        form.item_type_code = it.item_type_code;
        form.item_type_name = it.item_type_name;
        form.description = it.description ?? '';
        form.status_color = it.status_color ?? '#3B82F6';
        form.display_order = it.display_order;
        form.status = it.status;
        form.maintain_stock = it.maintain_stock;
        form.allow_purchase = it.allow_purchase;
        form.allow_production = it.allow_production;
        form.allow_stock_issue = it.allow_stock_issue;
        form.allow_stock_transfer = it.allow_stock_transfer;
        form.allow_stock_adjustment = it.allow_stock_adjustment;
        form.allow_negative_stock = it.allow_negative_stock;
        form.track_batch_lot = it.track_batch_lot;
        form.track_serial_number = it.track_serial_number;
        form.can_be_used_as_bom_component = it.can_be_used_as_bom_component;
        form.can_be_produced = it.can_be_produced;
        form.can_be_used_in_production = it.can_be_used_in_production;
        form.can_be_dispatched = it.can_be_dispatched;
        form.remarks = it.remarks ?? '';
    } else {
        form.item_type_code = '';
        form.item_type_name = '';
        form.description = '';
        form.status_color = '#3B82F6';
        form.display_order = '';
        form.status = 'active';
        form.maintain_stock = true;
        form.allow_purchase = true;
        form.allow_production = false;
        form.allow_stock_issue = true;
        form.allow_stock_transfer = true;
        form.allow_stock_adjustment = true;
        form.allow_negative_stock = false;
        form.track_batch_lot = false;
        form.track_serial_number = false;
        form.can_be_used_as_bom_component = false;
        form.can_be_produced = false;
        form.can_be_used_in_production = false;
        form.can_be_dispatched = false;
        form.remarks = '';
    }
}

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            previouslyFocused.value = document.activeElement as HTMLElement | null;
            populateForm();
            nextTick(() => closeButtonRef.value?.focus());
        } else {
            previouslyFocused.value?.focus();
            previouslyFocused.value = null;
        }
    }
);

function onKeydown(e: KeyboardEvent): void {
    if (!props.open) return;

    if (e.key === 'Escape' && !processing.value) {
        emit('close');
        return;
    }

    if (e.key === 'Tab' && modalContainerRef.value) {
        const focusables = Array.from(
            modalContainerRef.value.querySelectorAll<HTMLElement>(
                'a[href], button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), [tabindex]:not([tabindex="-1"])'
            )
        );
        if (focusables.length === 0) return;

        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }
}

window.addEventListener('keydown', onKeydown);
onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown);
});

function submit(): void {
    processing.value = true;
    errors.value = {};

    const payload = {
        ...form,
        display_order: form.display_order === '' ? 0 : Number(form.display_order),
        from_modal: true,
    };

    if (props.mode === 'edit' && props.itemType) {
        router.put(routes.itemTypeUpdate(props.itemType.id), payload, {
            preserveScroll: true,
            onSuccess: () => {
                showSuccessToast('Item type updated.');
                emit('saved');
                emit('close');
            },
            onError: (errs) => {
                errors.value = errs;
                showErrorToast(Object.values(errs)[0] ?? 'Please check the form for errors.');
            },
            onFinish: () => {
                processing.value = false;
            },
        });
    } else {
        router.post(routes.itemTypes, payload, {
            preserveScroll: true,
            onSuccess: () => {
                showSuccessToast('Item type created.');
                emit('saved');
                emit('close');
            },
            onError: (errs) => {
                errors.value = errs;
                showErrorToast(Object.values(errs)[0] ?? 'Please check the form for errors.');
            },
            onFinish: () => {
                processing.value = false;
            },
        });
    }
}
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs"
        role="dialog"
        aria-modal="true"
        aria-labelledby="item-type-modal-title"
        @click.self="!processing && emit('close')"
    >
        <div
            ref="modalContainerRef"
            class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-slate-50 shadow-2xl"
        >
            <div class="flex items-center justify-between border-b border-slate-200 bg-white px-6 py-4">
                <div>
                    <h2
                        id="item-type-modal-title"
                        class="text-base font-semibold text-slate-900"
                    >
                        {{ mode === 'edit' ? 'Edit Item Type' : 'Create Item Type' }}
                    </h2>
                    <p class="text-xs text-slate-500">
                        {{
                            mode === 'edit'
                                ? `Update configuration for ${itemType?.item_type_code ?? ''}`
                                : 'Define a new item type and its inventory & production rules.'
                        }}
                    </p>
                </div>
                <button
                    ref="closeButtonRef"
                    type="button"
                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-700"
                    :disabled="processing"
                    aria-label="Close modal"
                    @click="emit('close')"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <form
                class="flex flex-1 flex-col overflow-hidden"
                @submit.prevent="submit"
            >
                <div class="flex-1 overflow-y-auto p-6">
                    <ItemTypeForm
                        :form="form"
                        :errors="errors"
                        :next-code-preview="nextCodePreview"
                        :is-edit="mode === 'edit'"
                        :system-key="itemType?.system_key"
                    />
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-slate-200 bg-white px-6 py-3.5">
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        :disabled="processing"
                        @click="emit('close')"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-blue-700 disabled:opacity-50"
                        :disabled="processing"
                    >
                        {{
                            processing
                                ? 'Saving...'
                                : mode === 'edit'
                                  ? 'Save Changes'
                                  : 'Create Item Type'
                        }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
