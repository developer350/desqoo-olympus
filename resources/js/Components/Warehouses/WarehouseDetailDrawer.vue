<script setup lang="ts">
import { nextTick, onUnmounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Edit3, ExternalLink, MapPin, Phone, Star, X } from 'lucide-vue-next';
import WarehouseStatusBadge from '@/Components/Warehouses/WarehouseStatusBadge.vue';
import WarehouseTypeBadge from '@/Components/Warehouses/WarehouseTypeBadge.vue';
import { routes } from '@/lib/routes';
import type { WarehouseRecord } from '@/types/warehouses';

interface Props {
    warehouse: WarehouseRecord | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    close: [];
    edit: [warehouse: WarehouseRecord];
}>();

const closeButtonRef = ref<HTMLButtonElement | null>(null);
const previouslyFocused = ref<HTMLElement | null>(null);

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.warehouse) {
        emit('close');
    }
}

watch(
    () => props.warehouse,
    async (wh) => {
        if (wh) {
            previouslyFocused.value = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            document.body.style.overflow = 'hidden';
            window.addEventListener('keydown', handleKeydown);
            await nextTick();
            closeButtonRef.value?.focus();
        } else {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', handleKeydown);
            previouslyFocused.value?.focus();
            previouslyFocused.value = null;
        }
    }
);

onUnmounted(() => {
    document.body.style.overflow = '';
    window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div
        v-if="warehouse"
        class="fixed inset-0 z-50 flex justify-end bg-slate-950/40 backdrop-blur-[1px]"
        role="dialog"
        aria-modal="true"
        :aria-label="`Warehouse details: ${warehouse.warehouse_name}`"
        @click.self="emit('close')"
    >
        <div class="flex h-full w-full max-w-lg flex-col bg-white shadow-2xl">
            <div class="flex items-start justify-between border-b border-slate-200 px-6 py-4">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-xs font-semibold text-blue-700">
                            {{ warehouse.warehouse_code }}
                        </span>
                        <WarehouseStatusBadge :status="warehouse.status" />
                        <span
                            v-if="warehouse.is_default"
                            class="inline-flex items-center gap-1 rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700"
                        >
                            <Star class="h-3 w-3 fill-blue-600 text-blue-600" aria-hidden="true" />
                            Default
                        </span>
                    </div>
                    <h2 class="mt-1 text-lg font-bold text-slate-900">
                        {{ warehouse.warehouse_name }}
                    </h2>
                    <div class="mt-1">
                        <WarehouseTypeBadge
                            :type="warehouse.warehouse_type"
                            :label="warehouse.warehouse_type_label"
                        />
                    </div>
                </div>
                <button
                    ref="closeButtonRef"
                    type="button"
                    aria-label="Close drawer"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                    @click="emit('close')"
                >
                    <X class="h-5 w-5" aria-hidden="true" />
                </button>
            </div>

            <div class="flex-1 overflow-y-auto p-6 space-y-6 text-sm">
                <div v-if="warehouse.description">
                    <h3 class="text-xs font-semibold text-slate-500 uppercase">Description</h3>
                    <p class="mt-1 text-slate-700 whitespace-pre-line">{{ warehouse.description }}</p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-2">
                    <div class="flex items-center gap-1.5 text-xs font-semibold text-slate-600 uppercase">
                        <MapPin class="h-3.5 w-3.5" aria-hidden="true" />
                        Address
                    </div>
                    <p class="text-slate-800">
                        {{ warehouse.formatted_address || 'No address provided.' }}
                    </p>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-2">
                    <div class="flex items-center gap-1.5 text-xs font-semibold text-slate-600 uppercase">
                        <Phone class="h-3.5 w-3.5" aria-hidden="true" />
                        Contact
                    </div>
                    <dl class="space-y-1 text-xs">
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Contact Person</dt>
                            <dd class="font-semibold text-slate-800">{{ warehouse.contact_person || '—' }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Phone</dt>
                            <dd class="font-semibold text-slate-800">{{ warehouse.contact_number || '—' }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-slate-500">Email</dt>
                            <dd class="font-semibold text-slate-800">{{ warehouse.email || '—' }}</dd>
                        </div>
                    </dl>
                </div>

                <div>
                    <h3 class="text-xs font-semibold text-slate-500 uppercase mb-2">Configuration</h3>
                    <dl class="grid grid-cols-2 gap-2 text-xs">
                        <div class="flex justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                            <span class="text-slate-600">Stock Receipt</span>
                            <strong>{{ warehouse.allow_stock_receipt ? 'Yes' : 'No' }}</strong>
                        </div>
                        <div class="flex justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                            <span class="text-slate-600">Stock Issue</span>
                            <strong>{{ warehouse.allow_stock_issue ? 'Yes' : 'No' }}</strong>
                        </div>
                        <div class="flex justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                            <span class="text-slate-600">Stock Transfer</span>
                            <strong>{{ warehouse.allow_stock_transfer ? 'Yes' : 'No' }}</strong>
                        </div>
                        <div class="flex justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                            <span class="text-slate-600">Production Issue</span>
                            <strong>{{ warehouse.allow_production_issue ? 'Yes' : 'No' }}</strong>
                        </div>
                        <div class="flex justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                            <span class="text-slate-600">FG Storage</span>
                            <strong>{{ warehouse.allow_finished_goods_storage ? 'Yes' : 'No' }}</strong>
                        </div>
                        <div class="flex justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                            <span class="text-slate-600">Negative Stock</span>
                            <strong>{{ warehouse.allow_negative_stock ? 'Yes' : 'No' }}</strong>
                        </div>
                        <div class="flex justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                            <span class="text-slate-600">Storage Locations</span>
                            <strong>{{ warehouse.storage_locations_count }}</strong>
                        </div>
                        <div class="flex justify-between rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                            <span class="text-slate-600">Racks</span>
                            <strong>{{ warehouse.racks_count }}</strong>
                        </div>
                    </dl>
                </div>

                <div class="border-t border-slate-100 pt-4 text-xs text-slate-500 space-y-1">
                    <p>
                        Created: {{ warehouse.created_at_formatted ?? '—' }}
                        <span v-if="warehouse.creator_name">by {{ warehouse.creator_name }}</span>
                    </p>
                    <p>
                        Updated: {{ warehouse.updated_at_formatted ?? '—' }}
                        <span v-if="warehouse.updater_name">by {{ warehouse.updater_name }}</span>
                    </p>
                </div>
            </div>

            <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-6 py-4">
                <Link
                    :href="routes.warehouseShow(warehouse.id)"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-blue-700 hover:underline"
                >
                    <ExternalLink class="h-3.5 w-3.5" aria-hidden="true" />
                    Open Full Detail Page
                </Link>
                <div class="flex items-center gap-2">
                    <button
                        v-if="warehouse.can.update"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-blue-800"
                        @click="emit('edit', warehouse)"
                    >
                        <Edit3 class="h-3.5 w-3.5" aria-hidden="true" />
                        Edit
                    </button>
                    <button
                        type="button"
                        class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        @click="emit('close')"
                    >
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
