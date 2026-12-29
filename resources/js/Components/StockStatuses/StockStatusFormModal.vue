<script setup lang="ts">
import { nextTick, onUnmounted, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import StockStatusForm, {
    type StockStatusFormState,
} from '@/Components/StockStatuses/StockStatusForm.vue';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { StockStatusRecord } from '@/types/stock-statuses';

interface Props {
    open: boolean;
    mode: 'create' | 'edit';
    stockStatus?: StockStatusRecord;
    nextCodePreview?: string;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    close: [];
    saved: [];
}>();

const closeButtonRef = ref<HTMLButtonElement | null>(null);
const previouslyFocused = ref<HTMLElement | null>(null);
const errors = ref<Record<string, string>>({});
const processing = ref(false);

const form = reactive<StockStatusFormState>({
    status_code: '',
    status_name: '',
    description: '',
    status_color: '#10B981',
    display_order: '',
    status: 'active',
    available_for_production: false,
    available_for_stock_issue: false,
    available_for_transfer: false,
    available_for_dispatch: false,
    allow_stock_reservation: false,
    requires_quality_inspection: false,
    requires_approval_to_release: false,
    allow_stock_adjustment: false,
    remarks: '',
});

function populateForm(): void {
    errors.value = {};
    if (props.mode === 'edit' && props.stockStatus) {
        const s = props.stockStatus;
        form.status_code = s.status_code;
        form.status_name = s.status_name;
        form.description = s.description ?? '';
        form.status_color = s.status_color ?? '#10B981';
        form.display_order = s.display_order;
        form.status = s.status;
        form.available_for_production = s.available_for_production;
        form.available_for_stock_issue = s.available_for_stock_issue;
        form.available_for_transfer = s.available_for_transfer;
        form.available_for_dispatch = s.available_for_dispatch;
        form.allow_stock_reservation = s.allow_stock_reservation;
        form.requires_quality_inspection = s.requires_quality_inspection;
        form.requires_approval_to_release = s.requires_approval_to_release;
        form.allow_stock_adjustment = s.allow_stock_adjustment;
        form.remarks = s.remarks ?? '';
    } else {
        form.status_code = '';
        form.status_name = '';
        form.description = '';
        form.status_color = '#10B981';
        form.display_order = '';
        form.status = 'active';
        form.available_for_production = false;
        form.available_for_stock_issue = false;
        form.available_for_transfer = false;
        form.available_for_dispatch = false;
        form.allow_stock_reservation = false;
        form.requires_quality_inspection = false;
        form.requires_approval_to_release = false;
        form.allow_stock_adjustment = false;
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
    if (e.key === 'Escape' && props.open && !processing.value) {
        emit('close');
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

    if (props.mode === 'edit' && props.stockStatus) {
        router.put(routes.stockStatusUpdate(props.stockStatus.id), payload, {
            preserveScroll: true,
            onSuccess: () => {
                showSuccessToast('Stock status updated.');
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
        router.post(routes.stockStatuses, payload, {
            preserveScroll: true,
            onSuccess: () => {
                showSuccessToast('Stock status created.');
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
        :aria-label="mode === 'edit' ? 'Edit Stock Status' : 'Create Stock Status'"
    >
        <div
            class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 shadow-xl"
        >
            <div
                class="flex items-center justify-between border-b border-slate-200 bg-white px-6 py-4"
            >
                <div>
                    <h2 class="text-base font-semibold text-slate-900">
                        {{ mode === 'edit' ? 'Edit Stock Status' : 'Create Stock Status' }}
                    </h2>
                    <p class="text-xs text-slate-500">
                        {{
                            mode === 'edit' && stockStatus
                                ? `Updating ${stockStatus.status_name} (${stockStatus.status_code})`
                                : 'Define a new stock status and its inventory rules.'
                        }}
                    </p>
                </div>
                <button
                    ref="closeButtonRef"
                    type="button"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                    aria-label="Close modal"
                    :disabled="processing"
                    @click="emit('close')"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <form
                class="flex-1 overflow-y-auto p-6"
                @submit.prevent="submit"
            >
                <StockStatusForm
                    :form="form"
                    :errors="errors"
                    :next-code-preview="nextCodePreview"
                    :is-edit="mode === 'edit'"
                />

                <div
                    class="mt-6 flex items-center justify-end gap-3 border-t border-slate-200 pt-4"
                >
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
                        class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-blue-700 disabled:opacity-50"
                        :disabled="processing"
                    >
                        {{
                            processing
                                ? 'Saving...'
                                : mode === 'edit'
                                  ? 'Save Changes'
                                  : 'Create Stock Status'
                        }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
