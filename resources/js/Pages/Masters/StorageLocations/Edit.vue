<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import StorageLocationForm, {
    type StorageLocationFormState,
} from '@/Components/StorageLocations/StorageLocationForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { showErrorToast, showSuccessToast } from '@/lib/confirm';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    StorageLocationParentRef,
    StorageLocationRecord,
    StorageLocationTypeOption,
    StorageLocationUnitRef,
    StorageLocationWarehouseRef,
} from '@/types/storage-locations';

const props = defineProps<{
    storageLocation: StorageLocationRecord;
    locationTypes: StorageLocationTypeOption[];
    warehouses: StorageLocationWarehouseRef[];
    parentLocations: StorageLocationParentRef[];
    units: StorageLocationUnitRef[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Storage Location Master', href: routes.storageLocations },
    {
        label: props.storageLocation.location_name,
        href: routes.storageLocationShow(props.storageLocation.id),
    },
    { label: 'Edit' },
];

const form = reactive<StorageLocationFormState>({
    location_code: props.storageLocation.location_code,
    location_name: props.storageLocation.location_name,
    warehouse_id: String(props.storageLocation.warehouse_id),
    location_type: props.storageLocation.location_type,
    parent_location_id: props.storageLocation.parent_location_id
        ? String(props.storageLocation.parent_location_id)
        : '',
    description: props.storageLocation.description ?? '',
    zone_code: props.storageLocation.zone_code ?? '',
    aisle: props.storageLocation.aisle ?? '',
    row: props.storageLocation.row ?? '',
    area_name: props.storageLocation.area_name ?? '',
    location_barcode: props.storageLocation.location_barcode ?? '',
    allow_stock_receipt: props.storageLocation.allow_stock_receipt,
    allow_stock_issue: props.storageLocation.allow_stock_issue,
    allow_stock_transfer: props.storageLocation.allow_stock_transfer,
    allow_production_issue: props.storageLocation.allow_production_issue,
    allow_finished_goods: props.storageLocation.allow_finished_goods,
    allow_mixed_items: props.storageLocation.allow_mixed_items,
    capacity_tracking: props.storageLocation.capacity_tracking,
    maximum_capacity: props.storageLocation.maximum_capacity ?? '',
    capacity_unit_id: props.storageLocation.capacity_unit_id
        ? String(props.storageLocation.capacity_unit_id)
        : '',
    display_order: props.storageLocation.display_order,
    remarks: props.storageLocation.remarks ?? '',
    status: props.storageLocation.status,
});

const errors = ref<Record<string, string>>({});
const processing = ref(false);

function handleSubmit(): void {
    processing.value = true;
    errors.value = {};

    router.put(
        routes.storageLocationUpdate(props.storageLocation.id),
        {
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
        },
        {
            onSuccess: () => {
                showSuccessToast('Storage location updated successfully.');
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
        }
    );
}
</script>

<template>
    <AppLayout
        :title="`Edit ${storageLocation.location_name}`"
        :breadcrumbs="breadcrumbs"
    >
        <div class="space-y-5">
            <PageHeader
                :title="`Edit ${storageLocation.location_name}`"
                :badge="storageLocation.location_code"
                subtitle="Update storage location configuration, identification, and capacity."
            >
                <template #actions>
                    <Link
                        :href="routes.storageLocationShow(storageLocation.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        Back to Details
                    </Link>
                </template>
            </PageHeader>

            <StorageLocationForm
                mode="edit"
                :form="form"
                :errors="errors"
                :processing="processing"
                :warehouses="warehouses"
                :location-types="locationTypes"
                :parent-locations="parentLocations"
                :units="units"
                :existing-location="storageLocation"
                @submit="handleSubmit"
            />
        </div>
    </AppLayout>
</template>
