<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import SerialNumberForm from '@/Components/SerialNumbers/SerialNumberForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type { SerialNumberFormOptions } from '@/types/serialNumbers';

defineProps<{
    formOptions: SerialNumberFormOptions;
    nextCodePreview: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Serial Number Master', href: routes.serialNumbers },
    { label: 'Create Serial Number' },
];
</script>

<template>
    <AppLayout title="Create Serial Number" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Create Serial Number"
                description="Register a unique serial number linked to a serial-tracked item."
            >
                <template #actions>
                    <Link
                        :href="routes.serialNumbers"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-4 w-4" aria-hidden="true" />
                        Back to Serial Numbers
                    </Link>
                </template>
            </PageHeader>

            <SerialNumberForm
                mode="create"
                :form-options="formOptions"
                :next-code-preview="nextCodePreview"
            />
        </div>
    </AppLayout>
</template>
