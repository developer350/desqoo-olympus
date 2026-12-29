<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { X } from 'lucide-vue-next';
import RackForm, { type RackFormState } from '@/Components/Racks/RackForm.vue';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type {
    RackRecord,
    RackStorageLocationRef,
    RackTypeOption,
    RackUnitRef,
    RackWarehouseRef,
} from '@/types/racks';

const props = defineProps<{
    open: boolean;
    mode: 'create' | 'edit';
    rack?: RackRecord;
    nextCodePreview?: string;
    warehouses: RackWarehouseRef[];
    storageLocations: RackStorageLocationRef[];
    rackTypes: RackTypeOption[];
    units: RackUnitRef[];
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'saved'): void;
}>();

function makeInitialState(): RackFormState {
    const r = props.mode === 'edit' ? props.rack : undefined;
    return {
        rack_code: r?.rack_code ?? '',
        rack_name: r?.rack_name ?? '',
        warehouse_id: r ? String(r.warehouse_id) : '',
        master_storage_location_id: r?.master_storage_location_id
            ? String(r.master_storage_location_id)
            : '',
        rack_type: r?.rack_type ?? props.rackTypes[0]?.value ?? 'heavy_duty',
        description: r?.description ?? '',
        status: r?.status ?? 'active',
        zone_code: r?.zone_code ?? '',
        aisle: r?.aisle ?? '',
        row: r?.row ?? '',
        rack_number: r?.rack_number ?? '',
        shelf_count: r?.shelf_count ?? 1,
        bin_count: r?.bin_count ?? 1,
        capacity_tracking: r?.capacity_tracking ?? false,
        maximum_capacity: r?.maximum_capacity ?? '',
        capacity_unit_id: r?.capacity_unit_id ? String(r.capacity_unit_id) : '',
        max_weight_per_shelf: r?.max_weight_per_shelf ?? '',
        display_order: r?.display_order ?? '',
        remarks: r?.remarks ?? '',
    };
}

const form = ref<RackFormState>(makeInitialState());
const errors = ref<Record<string, string>>({});
const processing = ref(false);

watch(
    () => [props.open, props.mode, props.rack?.id],
    () => {
        if (props.open) {
            form.value = makeInitialState();
            errors.value = {};
        }
    }
);

function handleSubmit(saveAndAnother: boolean): void {
    processing.value = true;
    errors.value = {};

    const payload = {
        ...form.value,
        from_modal: true,
        save_and_another: saveAndAnother,
    };

    if (props.mode === 'create') {
        router.post(routes.racks, payload, {
            preserveScroll: true,
            onSuccess: () => {
                showSuccessToast('Rack created successfully.');
                emit('saved');
                if (saveAndAnother) {
                    const whId = form.value.warehouse_id;
                    const locId = form.value.master_storage_location_id;
                    form.value = makeInitialState();
                    form.value.warehouse_id = whId;
                    form.value.master_storage_location_id = locId;
                } else {
                    emit('close');
                }
            },
            onError: (e) => {
                errors.value = e as Record<string, string>;
                showErrorToast(Object.values(e)[0] ?? 'Please fix the validation errors.');
            },
            onFinish: () => {
                processing.value = false;
            },
        });
    } else if (props.rack) {
        router.put(routes.rackUpdate(props.rack.id), payload, {
            preserveScroll: true,
            onSuccess: () => {
                showSuccessToast('Rack updated successfully.');
                emit('saved');
                emit('close');
            },
            onError: (e) => {
                errors.value = e as Record<string, string>;
                showErrorToast(Object.values(e)[0] ?? 'Please fix the validation errors.');
            },
            onFinish: () => {
                processing.value = false;
            },
        });
    }
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
            role="dialog"
            aria-modal="true"
            aria-label="Rack form modal"
            @click.self="emit('close')"
        >
            <div class="flex max-h-[92vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-slate-50 shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-200 bg-white px-6 py-4">
                    <div>
                        <h2 class="text-lg font-semibold text-slate-900">
                            {{ mode === 'create' ? 'Add Rack' : `Edit Rack — ${rack?.rack_code}` }}
                        </h2>
                        <p class="text-xs text-slate-500">
                            Configure rack identification, warehouse location, and capacity settings.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                        aria-label="Close modal"
                        @click="emit('close')"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>
                <div class="overflow-y-auto p-6">
                    <RackForm
                        :mode="mode"
                        :form="form"
                        :errors="errors"
                        :processing="processing"
                        :next-code-preview="nextCodePreview"
                        :warehouses="warehouses"
                        :storage-locations="storageLocations"
                        :rack-types="rackTypes"
                        :units="units"
                        :existing-rack="rack"
                        :is-modal="true"
                        @submit="handleSubmit"
                        @cancel="emit('close')"
                    />
                </div>
            </div>
        </div>
    </Teleport>
</template>
