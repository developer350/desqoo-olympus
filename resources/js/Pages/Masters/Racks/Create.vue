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
    RackStorageLocationRef,
    RackTypeOption,
    RackUnitRef,
    RackWarehouseRef,
} from '@/types/racks';

const props = defineProps<{
    nextCodePreview: string;
    rackTypes: RackTypeOption[];
    warehouses: RackWarehouseRef[];
    storageLocations: RackStorageLocationRef[];
    units: RackUnitRef[];
    defaultWarehouseId?: string | number | null;
    defaultStorageLocationId?: string | number | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Rack Management Master', href: routes.racks },
    { label: 'Add Rack' },
];

const form = ref<RackFormState>({
    rack_code: '',
    rack_name: '',
    warehouse_id: props.defaultWarehouseId ? String(props.defaultWarehouseId) : '',
    master_storage_location_id: props.defaultStorageLocationId
        ? String(props.defaultStorageLocationId)
        : '',
    rack_type: props.rackTypes[0]?.value ?? 'heavy_duty',
    description: '',
    status: 'active',
    zone_code: '',
    aisle: '',
    row: '',
    rack_number: '',
    shelf_count: 1,
    bin_count: 1,
    capacity_tracking: false,
    maximum_capacity: '',
    capacity_unit_id: '',
    max_weight_per_shelf: '',
    display_order: '',
    remarks: '',
});

const errors = ref<Record<string, string>>({});
const processing = ref(false);

function handleSubmit(saveAndAnother: boolean): void {
    processing.value = true;
    errors.value = {};

    router.post(
        routes.racks,
        { ...form.value, save_and_another: saveAndAnother },
        {
            onSuccess: () => {
                showSuccessToast('Rack created successfully.');
            },
            onError: (e) => {
                errors.value = e as Record<string, string>;
                showErrorToast(Object.values(e)[0] ?? 'Please fix the validation errors.');
            },
            onFinish: () => {
                processing.value = false;
            },
        }
    );
}
</script>

<template>
    <AppLayout title="Add Rack" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Add Rack"
                description="Create a new warehouse rack and link it to a warehouse and storage location."
            >
                <template #actions>
                    <Link
                        :href="routes.racks"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 shadow-xs hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        Back to Racks
                    </Link>
                </template>
            </PageHeader>

            <RackForm
                mode="create"
                :form="form"
                :errors="errors"
                :processing="processing"
                :next-code-preview="nextCodePreview"
                :warehouses="warehouses"
                :storage-locations="storageLocations"
                :rack-types="rackTypes"
                :units="units"
                @submit="handleSubmit"
            />
        </div>
    </AppLayout>
</template>
