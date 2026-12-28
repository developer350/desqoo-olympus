<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import UnitForm from '@/Components/Units/UnitForm.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type { BaseUnitOption, UnitRecord } from '@/types/units';

interface Props {
    unit: UnitRecord;
    baseUnitOptions: BaseUnitOption[];
}

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Unit of Measurement', href: routes.units },
    { label: props.unit.unit_name, href: routes.unitShow(props.unit.id) },
    { label: 'Edit' },
];
</script>

<template>
    <AppLayout :title="`Edit ${unit.unit_name}`" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader
                :title="`Edit ${unit.unit_name}`"
                :badge="unit.unit_code"
                description="Update unit configuration, conversion factor, or decimal precision."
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
                mode="edit"
                :unit="unit"
                :base-unit-options="baseUnitOptions"
            />
        </div>
    </AppLayout>
</template>
