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
    StorageLocationTypeOption,
    StorageLocationUnitRef,
    StorageLocationWarehouseRef,
} from '@/types/storage-locations';

const props = defineProps<{
    nextCodePreview: string;
    locationTypes: StorageLocationTypeOption[];
    warehouses: StorageLocationWarehouseRef[];
    parentLocations: StorageLocationParentRef[];
    units: StorageLocationUnitRef[];
    defaultWarehouseId?: string | number | null;
    defaultParentId?: string | number | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Storage Location Master', href: routes.storageLocations },
    { label: 'New Storage Location' },
];

const form = reactive<StorageLocationFormState>({
    location_code: '',
    location_name: '',
    warehouse_id: props.defaultWarehouseId ? String(props.defaultWarehouseId) : '',
    location_type: props.locationTypes[0]?.value ?? 'main_storage_area',
    parent_location_id: props.defaultParentId ? String(props.defaultParentId) : '',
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

const errors = ref<Record<string, string>>({});
const processing = ref(false);

function handleSubmit(saveAndAnother: boolean): void {
    processing.value = true;
    errors.value = {};

    router.post(
        routes.storageLocations,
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
            save_and_another: saveAndAnother,
        },
        {
            onSuccess: () => {
                showSuccessToast('Storage location created successfully.');
                if (saveAndAnother) {
                    form.location_code = '';
                    form.location_name = '';
                    form.parent_location_id = '';
                    form.description = '';
                    form.location_barcode = '';
                    form.remarks = '';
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
        }
    );
}
</script>

<template>
    <AppLayout title="New Storage Location" :breadcrumbs="breadcrumbs">
        <div class="space-y-5">
            <PageHeader
                title="New Storage Location"
                badge="MAST-006"
                subtitle="Create a warehouse storage zone, aisle, bay, or specialized area."
            >
                <template #actions>
                    <Link
                        :href="routes.storageLocations"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        Back to List
                    </Link>
                </template>
            </PageHeader>

            <StorageLocationForm
                mode="create"
                :form="form"
                :errors="errors"
                :processing="processing"
                :next-code-preview="nextCodePreview"
                :warehouses="warehouses"
                :location-types="locationTypes"
                :parent-locations="parentLocations"
                :units="units"
                @submit="handleSubmit"
            />
        </div>
    </AppLayout>
</template>
