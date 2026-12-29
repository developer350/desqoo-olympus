<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import RackForm, { type RackFormState } from '@/Components/Racks/RackForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    RackRecord,
    RackStorageLocationRef,
    RackTypeOption,
    RackUnitRef,
    RackWarehouseRef,
} from '@/types/racks';

const props = defineProps<{
    rack: RackRecord;
    rackTypes: RackTypeOption[];
    warehouses: RackWarehouseRef[];
    storageLocations: RackStorageLocationRef[];
    units: RackUnitRef[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Rack Management Master', href: routes.racks },
    { label: props.rack.rack_name, href: routes.rackShow(props.rack.id) },
    { label: 'Edit' },
];

const form = ref<RackFormState>({
    rack_code: props.rack.rack_code,
    rack_name: props.rack.rack_name,
    warehouse_id: String(props.rack.warehouse_id),
    master_storage_location_id: props.rack.master_storage_location_id
        ? String(props.rack.master_storage_location_id)
        : '',
    rack_type: props.rack.rack_type,
    description: props.rack.description ?? '',
    status: props.rack.status,
    zone_code: props.rack.zone_code ?? '',
    aisle: props.rack.aisle ?? '',
    row: props.rack.row ?? '',
    rack_number: props.rack.rack_number ?? '',
    shelf_count: props.rack.shelf_count,
    bin_count: props.rack.bin_count,
    capacity_tracking: props.rack.capacity_tracking,
    maximum_capacity: props.rack.maximum_capacity ?? '',
    capacity_unit_id: props.rack.capacity_unit_id
        ? String(props.rack.capacity_unit_id)
        : '',
    max_weight_per_shelf: props.rack.max_weight_per_shelf ?? '',
    display_order: props.rack.display_order,
    remarks: props.rack.remarks ?? '',
});

const errors = ref<Record<string, string>>({});
const processing = ref(false);

function handleSubmit(): void {
    processing.value = true;
    errors.value = {};

    router.put(routes.rackUpdate(props.rack.id), form.value, {
        onSuccess: () => {
            showSuccessToast('Rack updated successfully.');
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
</script>

<template>
    <AppLayout :title="`Edit ${rack.rack_name}`" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                :title="`Edit ${rack.rack_name}`"
                :description="`Update configuration for ${rack.rack_code}.`"
            >
                <template #actions>
                    <Link
                        :href="routes.rackShow(rack.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 shadow-xs hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        Back to Details
                    </Link>
                </template>
            </PageHeader>

            <RackForm
                mode="edit"
                :form="form"
                :errors="errors"
                :processing="processing"
                :warehouses="warehouses"
                :storage-locations="storageLocations"
                :rack-types="rackTypes"
                :units="units"
                :existing-rack="rack"
                @submit="handleSubmit"
            />
        </div>
    </AppLayout>
</template>
