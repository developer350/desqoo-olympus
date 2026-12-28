<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft, Edit3 } from 'lucide-vue-next';
import CategoryStatusBadge from '@/Components/ItemCategories/CategoryStatusBadge.vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { routes } from '@/lib/routes';
import type { ItemCategoryRecord } from '@/types/item-categories';
import type { BreadcrumbItem } from '@/types/navigation';

interface Props {
    category: ItemCategoryRecord;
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
    { label: 'Item Category Master', href: routes.itemCategories },
    { label: props.category.category_name },
];
</script>

<template>
    <AppLayout
        :title="category.category_name"
        :breadcrumbs="breadcrumbs"
    >
        <div class="space-y-6">
            <PageHeader
                :title="category.category_name"
                :badge="category.category_code"
            >
                <template #actions>
                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="routes.itemCategories"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <ArrowLeft class="h-3.5 w-3.5" aria-hidden="true" />
                            Back to List
                        </Link>
                        <Link
                            v-if="can.update"
                            :href="routes.itemCategoryEdit(category.id)"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                        >
                            <Edit3 class="h-3.5 w-3.5" aria-hidden="true" />
                            Edit Category
                        </Link>
                    </div>
                </template>
            </PageHeader>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <!-- Details Card -->
                <div class="space-y-6 lg:col-span-2">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-5">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                            <h2 class="text-base font-bold text-slate-900">Category Overview</h2>
                            <CategoryStatusBadge :status="category.status" />
                        </div>

                        <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 text-sm">
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Category Code</dt>
                                <dd class="mt-1 font-mono font-semibold text-blue-700">{{ category.category_code }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Default Item Type</dt>
                                <dd class="mt-1 text-slate-900">{{ category.default_item_type_label ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Default Unit</dt>
                                <dd class="mt-1 text-slate-900">
                                    {{
                                        category.default_unit
                                            ? `${category.default_unit.unit_name} (${category.default_unit.unit_symbol})`
                                            : '—'
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Display Order</dt>
                                <dd class="mt-1 text-slate-900">{{ category.display_order }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-slate-500 uppercase">Linked Items</dt>
                                <dd class="mt-1 text-slate-900">{{ category.items_count }}</dd>
                            </div>
                        </dl>

                        <div v-if="category.description" class="border-t border-slate-100 pt-4">
                            <h3 class="text-xs font-semibold text-slate-500 uppercase">Description</h3>
                            <p class="mt-1 text-sm text-slate-700 whitespace-pre-line">{{ category.description }}</p>
                        </div>

                        <div v-if="category.remarks" class="border-t border-slate-100 pt-4">
                            <h3 class="text-xs font-semibold text-slate-500 uppercase">Remarks</h3>
                            <p class="mt-1 text-sm text-slate-700 whitespace-pre-line">{{ category.remarks }}</p>
                        </div>
                    </div>
                </div>

                <!-- Sidebar Column -->
                <div class="space-y-6">
                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-3">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Inventory Flags</h3>
                        <ul class="space-y-2 text-sm text-slate-700">
                            <li class="flex justify-between">
                                <span>Track Inventory</span>
                                <strong>{{ category.track_inventory ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Batch Tracking</span>
                                <strong>{{ category.allow_batch_tracking ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Serial Tracking</span>
                                <strong>{{ category.allow_serial_tracking ? 'Yes' : 'No' }}</strong>
                            </li>
                            <li class="flex justify-between">
                                <span>Allow Variants</span>
                                <strong>{{ category.allow_variants ? 'Yes' : 'No' }}</strong>
                            </li>
                        </ul>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-xs space-y-2 text-xs text-slate-500">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Audit Trail</h3>
                        <p>
                            Created: {{ category.created_at_formatted ?? '—' }}
                            <span v-if="category.creator_name">by {{ category.creator_name }}</span>
                        </p>
                        <p>
                            Updated: {{ category.updated_at_formatted ?? '—' }}
                            <span v-if="category.updater_name">by {{ category.updater_name }}</span>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
