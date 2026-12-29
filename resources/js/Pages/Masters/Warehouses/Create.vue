<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import WarehouseForm from '@/Components/Warehouses/WarehouseForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type { WarehouseTypeOption } from '@/types/warehouses';

interface Props {
    nextCodePreview: string;
    warehouseTypes: WarehouseTypeOption[];
}

defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Warehouse Master', href: routes.warehouses },
    { label: 'Create Warehouse' },
];
</script>

<template>
    <AppLayout title="Create Warehouse" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Create Warehouse"
                badge="MAST-005"
                description="Register a new warehouse or store with address, contact, and inventory configuration."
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
                mode="create"
                :next-code-preview="nextCodePreview"
                :warehouse-types="warehouseTypes"
            />
        </div>
    </AppLayout>
</template>
