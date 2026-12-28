<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import UnitForm from '@/Components/Units/UnitForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type { BaseUnitOption } from '@/types/units';

interface Props {
    nextCodePreview: string;
    baseUnitOptions: BaseUnitOption[];
}

defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Unit of Measurement', href: routes.units },
    { label: 'Create Unit' },
];
</script>

<template>
    <AppLayout title="Create Unit" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                title="Create Unit of Measurement"
                badge="MAST-002"
                description="Define a new base or derived measurement unit with conversion factor and precision."
            >
                <template #actions>
                    <Link
                        :href="routes.units"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                        Back to List
                    </Link>
                </template>
            </PageHeader>

            <UnitForm
                mode="create"
                :next-code-preview="nextCodePreview"
                :base-unit-options="baseUnitOptions"
            />
        </div>
    </AppLayout>
</template>
