<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import WarehouseForm from '@/Components/Warehouses/WarehouseForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type { WarehouseRecord, WarehouseTypeOption } from '@/types/warehouses';

interface Props {
    warehouse: WarehouseRecord;
    warehouseTypes: WarehouseTypeOption[];
}

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Warehouse Master', href: routes.warehouses },
    { label: props.warehouse.warehouse_name, href: routes.warehouseShow(props.warehouse.id) },
    { label: 'Edit' },
];
</script>

<template>
    <AppLayout :title="`Edit ${warehouse.warehouse_name}`" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                :title="`Edit ${warehouse.warehouse_name}`"
                :badge="warehouse.warehouse_code"
                description="Update warehouse details, address, contact information, or inventory flags."
            >
                <template #actions>
                    <Link
                        :href="routes.warehouses"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        Back to List
                    </Link>
                </template>
            </PageHeader>

            <WarehouseForm
                mode="edit"
                :warehouse="warehouse"
                :warehouse-types="warehouseTypes"
            />
        </div>
    </AppLayout>
</template>
