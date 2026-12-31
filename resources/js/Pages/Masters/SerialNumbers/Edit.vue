<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import SerialNumberForm from '@/Components/SerialNumbers/SerialNumberForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type {
    SerialNumberFormOptions,
    SerialNumberRecord,
} from '@/types/serialNumbers';

const props = defineProps<{
    serialNumber: SerialNumberRecord;
    formOptions: SerialNumberFormOptions;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Serial Number Master', href: routes.serialNumbers },
    { label: props.serialNumber.serial_number, href: routes.serialNumberShow(props.serialNumber.id) },
    { label: 'Edit' },
];
</script>

<template>
    <AppLayout :title="`Edit ${serialNumber.serial_number}`" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                :title="`Edit ${serialNumber.serial_number}`"
                :description="`Item: ${serialNumber.item_code || ''} — ${serialNumber.item_name || ''}`"
            >
                <template #actions>
                    <Link
                        :href="routes.serialNumberShow(serialNumber.id)"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        Back to Details
                    </Link>
                </template>
            </PageHeader>

            <SerialNumberForm
                mode="edit"
                :serial-number="serialNumber"
                :form-options="formOptions"
            />
        </div>
    </AppLayout>
</template>
