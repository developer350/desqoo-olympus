<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Edit3, ExternalLink, X } from 'lucide-vue-next';
import CategoryStatusBadge from '@/Components/ItemCategories/CategoryStatusBadge.vue';
import { routes } from '@/lib/routes';
import type { ItemCategoryRecord } from '@/types/item-categories';

interface Props {
    category: ItemCategoryRecord | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    close: [];
    edit: [category: ItemCategoryRecord];
}>();

const closeButtonRef = ref<HTMLButtonElement | null>(null);
let previouslyFocused: HTMLElement | null = null;
let previousOverflow = '';

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.category !== null) {
        emit('close');
    }
}

watch(
    () => props.category,
    async (next, prev) => {
        if (next && !prev) {
            previouslyFocused = document.activeElement as HTMLElement | null;
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            window.addEventListener('keydown', onKeydown);
            await nextTick();
            closeButtonRef.value?.focus();
        } else if (!next && prev) {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', onKeydown);
            previouslyFocused?.focus();
            previouslyFocused = null;
        }
    }
);

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    if (props.category !== null) {
        document.body.style.overflow = previousOverflow;
    }
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="category"
            class="fixed inset-0 z-50 flex justify-end bg-slate-900/40 backdrop-blur-[1px]"
            @click.self="emit('close')"
        >
            <aside
                role="dialog"
                aria-modal="true"
                aria-labelledby="category-drawer-title"
                class="flex h-full w-full max-w-lg flex-col bg-white text-slate-900 shadow-2xl"
            >
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
                    <div>
                        <span class="font-mono text-xs font-semibold text-blue-700">
                            {{ category.category_code }}
                        </span>
                        <h2 id="category-drawer-title" class="text-lg font-bold text-slate-900">
                            {{ category.category_name }}
                        </h2>
                    </div>
                    <button
                        ref="closeButtonRef"
                        type="button"
                        aria-label="Close drawer"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                        @click="emit('close')"
                    >
                        <X class="h-5 w-5" aria-hidden="true" />
                    </button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto p-6 text-sm">
                    <div class="flex items-center justify-between">
                        <CategoryStatusBadge :status="category.status" />
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 space-y-2.5">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <span class="text-xs font-semibold text-slate-500 uppercase">Default Item Type</span>
                                <p class="mt-0.5 text-slate-800">{{ category.default_item_type_label ?? '—' }}</p>
                            </div>
                            <div>
                                <span class="text-xs font-semibold text-slate-500 uppercase">Default Unit</span>
                                <p class="mt-0.5 text-slate-800">
                                    {{
                                        category.default_unit
                                            ? `${category.default_unit.unit_name} (${category.default_unit.unit_symbol})`
                                            : '—'
                                    }}
                                </p>
                            </div>
                            <div>
                                <span class="text-xs font-semibold text-slate-500 uppercase">Display Order</span>
                                <p class="mt-0.5 text-slate-800">{{ category.display_order }}</p>
                            </div>
                            <div>
                                <span class="text-xs font-semibold text-slate-500 uppercase">Linked Items</span>
                                <p class="mt-0.5 text-slate-800">{{ category.items_count }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Inventory Flags</h3>
                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div class="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50/70 px-3 py-2 text-slate-700">
                                <span>Track Inventory</span>
                                <strong :class="category.track_inventory ? 'text-emerald-700' : 'text-slate-600'">
                                    {{ category.track_inventory ? 'Yes' : 'No' }}
                                </strong>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50/70 px-3 py-2 text-slate-700">
                                <span>Batch Tracking</span>
                                <strong :class="category.allow_batch_tracking ? 'text-emerald-700' : 'text-slate-600'">
                                    {{ category.allow_batch_tracking ? 'Yes' : 'No' }}
                                </strong>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50/70 px-3 py-2 text-slate-700">
                                <span>Serial Tracking</span>
                                <strong :class="category.allow_serial_tracking ? 'text-emerald-700' : 'text-slate-600'">
                                    {{ category.allow_serial_tracking ? 'Yes' : 'No' }}
                                </strong>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50/70 px-3 py-2 text-slate-700">
                                <span>Allow Variants</span>
                                <strong :class="category.allow_variants ? 'text-emerald-700' : 'text-slate-600'">
                                    {{ category.allow_variants ? 'Yes' : 'No' }}
                                </strong>
                            </div>
                        </div>
                    </div>

                    <div v-if="category.description">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Description</h3>
                        <p class="mt-1 text-slate-700 whitespace-pre-line">{{ category.description }}</p>
                    </div>

                    <div v-if="category.remarks">
                        <h3 class="text-xs font-semibold text-slate-500 uppercase">Remarks</h3>
                        <p class="mt-1 text-slate-700 whitespace-pre-line">{{ category.remarks }}</p>
                    </div>

                    <div class="border-t border-slate-200 pt-4 text-xs text-slate-500 space-y-1">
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

                <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-6 py-3">
                    <Link
                        :href="routes.itemCategoryShow(category.id)"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700 hover:text-blue-700"
                    >
                        <ExternalLink class="h-3.5 w-3.5" aria-hidden="true" />
                        Open Full Page
                    </Link>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            @click="emit('close')"
                        >
                            Close
                        </button>
                        <button
                            v-if="category.can.update"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-blue-700 px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-blue-800"
                            @click="emit('edit', category)"
                        >
                            <Edit3 class="h-3.5 w-3.5" aria-hidden="true" />
                            Edit
                        </button>
                    </div>
                </div>
            </aside>
        </div>
    </Teleport>
</template>
