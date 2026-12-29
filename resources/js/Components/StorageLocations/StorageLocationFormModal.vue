<script setup lang="ts">
import { nextTick, onUnmounted, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import StorageLocationForm, {
    type StorageLocationFormState,
} from '@/Components/StorageLocations/StorageLocationForm.vue';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type {
    StorageLocationParentRef,
    StorageLocationRecord,
    StorageLocationTypeOption,
    StorageLocationUnitRef,
    StorageLocationWarehouseRef,
} from '@/types/storage-locations';

interface Props {
    open: boolean;
    mode: 'create' | 'edit';
    location?: StorageLocationRecord;
    nextCodePreview?: string;
    warehouses: StorageLocationWarehouseRef[];
    locationTypes: StorageLocationTypeOption[];
    parentLocations: StorageLocationParentRef[];
    units: StorageLocationUnitRef[];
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

const form = reactive<StorageLocationFormState>({
    location_code: '',
    location_name: '',
    warehouse_id: '',
    location_type: props.locationTypes[0]?.value ?? 'main_storage_area',
    parent_location_id: '',
    description: '',
    zone_code: '',
    aisle: '',
    row: '',
    area_name: '',
    location_barcode: '',
    allow_stock_receipt: true,
    allow_stock_issue: true,
    allow_stock_transfer: true,
    allow_production_issue: false,
    allow_finished_goods: false,
    allow_mixed_items: true,
    capacity_tracking: false,
    maximum_capacity: '',
    capacity_unit_id: '',
    display_order: '',
    remarks: '',
    status: 'active',
});

function populateForm(): void {
    errors.value = {};
    if (props.mode === 'edit' && props.location) {
        const loc = props.location;
        form.location_code = loc.location_code;
        form.location_name = loc.location_name;
        form.warehouse_id = String(loc.warehouse_id);
        form.location_type = loc.location_type;
        form.parent_location_id = loc.parent_location_id
            ? String(loc.parent_location_id)
            : '';
        form.description = loc.description ?? '';
        form.zone_code = loc.zone_code ?? '';
        form.aisle = loc.aisle ?? '';
        form.row = loc.row ?? '';
        form.area_name = loc.area_name ?? '';
        form.location_barcode = loc.location_barcode ?? '';
        form.allow_stock_receipt = loc.allow_stock_receipt;
        form.allow_stock_issue = loc.allow_stock_issue;
        form.allow_stock_transfer = loc.allow_stock_transfer;
        form.allow_production_issue = loc.allow_production_issue;
        form.allow_finished_goods = loc.allow_finished_goods;
        form.allow_mixed_items = loc.allow_mixed_items;
        form.capacity_tracking = loc.capacity_tracking;
        form.maximum_capacity = loc.maximum_capacity ?? '';
        form.capacity_unit_id = loc.capacity_unit_id
            ? String(loc.capacity_unit_id)
            : '';
        form.display_order = loc.display_order;
        form.remarks = loc.remarks ?? '';
        form.status = loc.status;
    } else {
        form.location_code = '';
        form.location_name = '';
        form.warehouse_id = '';
        form.location_type = props.locationTypes[0]?.value ?? 'main_storage_area';
        form.parent_location_id = '';
        form.description = '';
        form.zone_code = '';
        form.aisle = '';
        form.row = '';
        form.area_name = '';
        form.location_barcode = '';
        form.allow_stock_receipt = true;
        form.allow_stock_issue = true;
        form.allow_stock_transfer = true;
        form.allow_production_issue = false;
        form.allow_finished_goods = false;
        form.allow_mixed_items = true;
        form.capacity_tracking = false;
        form.maximum_capacity = '';
        form.capacity_unit_id = '';
        form.display_order = '';
        form.remarks = '';
        form.status = 'active';
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.open) {
        emit('close');
    }
}

watch(
    () => props.open,
    async (isOpen) => {
        if (isOpen) {
            populateForm();
            previouslyFocused.value =
                document.activeElement instanceof HTMLElement
                    ? document.activeElement
                    : null;
            document.body.style.overflow = 'hidden';
            window.addEventListener('keydown', handleKeydown);
            await nextTick();
            closeButtonRef.value?.focus();
        } else {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', handleKeydown);
            previouslyFocused.value?.focus();
            previouslyFocused.value = null;
        }
    }
);

watch(
    () => props.location,
    () => {
        if (props.open) {
            populateForm();
        }
    }
);

onUnmounted(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', handleKeydown);
});

function handleSubmit(saveAndAnother: boolean): void {
    processing.value = true;
    errors.value = {};

    const payload = {
        ...form,
        warehouse_id: form.warehouse_id ? Number(form.warehouse_id) : null,
        parent_location_id: form.parent_location_id
            ? Number(form.parent_location_id)
            : null,
        maximum_capacity:
            form.capacity_tracking && form.maximum_capacity !== ''
                ? Number(form.maximum_capacity)
                : null,
        capacity_unit_id:
            form.capacity_tracking && form.capacity_unit_id !== ''
                ? Number(form.capacity_unit_id)
                : null,
        display_order:
            form.display_order !== '' ? Number(form.display_order) : 0,
        save_and_another: saveAndAnother,
        from_modal: true,
    };

    if (props.mode === 'create') {
        router.post(routes.storageLocations, payload, {
            preserveScroll: true,
            onSuccess: () => {
                showSuccessToast('Storage location created successfully.');
                if (saveAndAnother) {
                    const keepWarehouse = form.warehouse_id;
                    populateForm();
                    form.warehouse_id = keepWarehouse;
                } else {
                    emit('saved');
                    emit('close');
                }
            },
            onError: (errs) => {
                errors.value = errs;
                showErrorToast(
                    Object.values(errs)[0] ?? 'Please check the form for errors.'
                );
            },
            onFinish: () => {
                processing.value = false;
            },
        });
    } else if (props.location) {
        router.put(routes.storageLocationUpdate(props.location.id), payload, {
            preserveScroll: true,
            onSuccess: () => {
                showSuccessToast('Storage location updated successfully.');
                emit('saved');
                emit('close');
            },
            onError: (errs) => {
                errors.value = errs;
                showErrorToast(
                    Object.values(errs)[0] ?? 'Please check the form for errors.'
                );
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
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        :aria-label="
            mode === 'create'
                ? 'Create Storage Location'
                : 'Edit Storage Location'
        "
        @click.self="emit('close')"
    >
        <div
            class="flex max-h-[92vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-slate-50 shadow-2xl"
        >
            <div
                class="flex items-center justify-between border-b border-slate-200 bg-white px-6 py-4"
            >
                <div>
                    <h2 class="text-base font-bold text-slate-900">
                        {{
                            mode === 'create'
                                ? 'Create Storage Location'
                                : `Edit ${location?.location_name}`
                        }}
                    </h2>
                    <p class="text-xs text-slate-500">
                        {{
                            mode === 'create'
                                ? 'MAST-006 · Add a new warehouse storage location.'
                                : location?.location_code
                        }}
                    </p>
                </div>
                <button
                    ref="closeButtonRef"
                    type="button"
                    aria-label="Close modal"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    @click="emit('close')"
                >
                    <X class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-6">
                <StorageLocationForm
                    :mode="mode"
                    :form="form"
                    :errors="errors"
                    :processing="processing"
                    :next-code-preview="nextCodePreview"
                    :warehouses="warehouses"
                    :location-types="locationTypes"
                    :parent-locations="
                        mode === 'edit' && location
                            ? parentLocations.filter((p) => p.id !== location?.id)
                            : parentLocations
                    "
                    :units="units"
                    :existing-location="location"
                    :is-modal="true"
                    @submit="handleSubmit"
                    @cancel="emit('close')"
                />
            </div>
        </div>
    </div>
</template>
