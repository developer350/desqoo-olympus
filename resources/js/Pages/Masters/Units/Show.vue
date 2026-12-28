<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Edit3 } from 'lucide-vue-next';
import PageHeader from '@/Components/PageHeader.vue';
import UnitStatusBadge from '@/Components/Units/UnitStatusBadge.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { routes } from '@/lib/routes';
import type { BreadcrumbItem } from '@/types/navigation';
import type { UnitRecord } from '@/types/units';

interface Props {
    unit: UnitRecord;
    derivedUnits: UnitRecord[];
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
        toggle_status: boolean;
    };
}

const props = defineProps<Props>();

const breadcrumbs: BreadcrumbItem[] = [
    { label: 'Masters' },
    { label: 'Unit of Measurement', href: routes.units },
    { label: props.unit.unit_name },
];
</script>

<template>
    <AppLayout :title="unit.unit_name" :breadcrumbs="breadcrumbs">
        <div class="space-y-6">
            <PageHeader :title="`${unit.unit_name} (${unit.unit_symbol})`" :badge="unit.unit_code">
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="routes.units"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                            Back to List
                        </Link>
                        <Link
                            v-if="can.update"
                            :href="routes.unitEdit(unit.id)"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                        >
                            <Edit3 class="h-3.5 w-3.5" aria-hidden="true" />
                            Edit Unit
                        </Link>
                    </div>
                </template>
            </PageHeader>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="space-y-6 lg:col-span-2">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-5">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                            <h2 class="text-base font-bold text-slate-900">Unit Overview</h2>
                            <div class="flex items-center gap-2">
                                <span
                                    v-if="unit.is_base_unit"
                                    class="rounded-full bg-indigo-50 px-2.5 py-0.5 text-xs font-semibold text-indigo-700 border border-indigo-200"
                                >
                                    Base Unit
                                </span>
                                <UnitStatusBadge :status="unit.status" />
                            </div>
                        </div>

                        <div class="rounded-xl border border-blue-200 bg-blue-50/70 p-4">
                            <span class="text-xs font-semibold uppercase tracking-wide text-blue-700">
                                Conversion Formula
                            </span>
                            <p v-if="unit.is_base_unit" class="mt-1 font-mono text-sm font-semibold text-blue-950">
                                1 {{ unit.unit_symbol }} = 1 {{ unit.unit_symbol }} (Base Unit)
                            </p>
                            <p v-else class="mt-1 font-mono text-sm font-semibold text-blue-950">
                                1 {{ unit.unit_symbol }} = {{ unit.conversion_factor }} × {{ unit.base_unit?.unit_symbol ?? 'Base' }}
                            </p>
                        </div>

                        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-3 text-sm">
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Unit Code</dt>
                                <dd class="mt-1 font-mono font-semibold text-blue-700">{{ unit.unit_code }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Symbol</dt>
                                <dd class="mt-1 font-mono text-slate-900">{{ unit.unit_symbol }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Display Order</dt>
                                <dd class="mt-1 text-slate-900">{{ unit.display_order }}</dd>
                            </div>
                        </dl>

                        <div v-if="unit.description" class="border-t border-slate-100 pt-4">
                            <h3 class="text-xs font-semibold text-slate-500 uppercase">Description</h3>
                            <p class="mt-1 text-sm text-slate-700 whitespace-pre-line">{{ unit.description }}</p>
                        </div>

                        <div v-if="unit.remarks" class="border-t border-slate-100 pt-4">
                            <h3 class="text-xs font-semibold text-slate-500 uppercase">Remarks</h3>
                            <p class="mt-1 text-sm text-slate-700 whitespace-pre-line">{{ unit.remarks }}</p>
                        </div>
                    </div>

                    <div
                        v-if="derivedUnits.length > 0"
                        class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-4"
                    >
                        <h2 class="text-base font-bold text-slate-900">
                            Derived Units ({{ derivedUnits.length }})
                        </h2>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                                <thead class="bg-slate-50 font-semibold text-slate-600">
                                    <tr>
                                        <th class="px-3 py-2">Code</th>
                                        <th class="px-3 py-2">Name</th>
                                        <th class="px-3 py-2">Symbol</th>
                                        <th class="px-3 py-2">Factor</th>
                                        <th class="px-3 py-2">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="child in derivedUnits" :key="child.id">
                                        <td class="px-3 py-2 font-mono font-semibold text-blue-700">
                                            <Link :href="routes.unitShow(child.id)" class="hover:underline">
                                                {{ child.unit_code }}
                                            </Link>
                                        </td>
                                        <td class="px-3 py-2 font-semibold text-slate-900">{{ child.unit_name }}</td>
                                        <td class="px-3 py-2 font-mono">{{ child.unit_symbol }}</td>
                                        <td class="px-3 py-2 font-mono">{{ child.conversion_factor }}</td>
                                        <td class="px-3 py-2"><UnitStatusBadge :status="child.status" /></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="space-y-6">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-3">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Precision &amp; Rules</h3>
                        <ul class="space-y-2 text-sm text-slate-700">
                            <li class="flex justify-between">
                                <span>Allow Decimals</span>
                                <strong>{{ unit.allow_decimal_quantity ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Decimal Precision</span>
                                <strong>{{ unit.decimal_precision }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Variable Factor</span>
                                <strong>{{ unit.is_variable_factor ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Linked Usage</span>
                                <strong>{{ unit.linked_items_count }}</strong>
                            </li>
                        </ul>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-2 text-xs text-slate-500">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Audit Trail</h3>
                        <p>
                            Created: {{ unit.created_at_formatted ?? '—' }}
                            <span v-if="unit.creator_name">by {{ unit.creator_name }}</span>
                        </p>
                        <p>
                            Updated: {{ unit.updated_at_formatted ?? '—' }}
                            <span v-if="unit.updater_name">by {{ unit.updater_name }}</span>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
