<script setup lang="ts">
import { computed } from 'vue';
import {
    ChevronDown,
    ChevronRight,
    Edit3,
    Eye,
    FolderPlus,
    Power,
    Trash2,
} from 'lucide-vue-next';
import CategoryStatusBadge from '@/Components/ItemCategories/CategoryStatusBadge.vue';
import type { ItemCategoryRecord } from '@/types/item-categories';

interface Props {
    node: ItemCategoryRecord;
    depth?: number;
    expandedIds: Set<number>;
    canCreate?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    depth: 0,
    canCreate: false,
});

const emit = defineEmits<{
    toggleExpand: [id: number];
    view: [category: ItemCategoryRecord];
    edit: [category: ItemCategoryRecord];
    addChild: [category: ItemCategoryRecord];
    toggleStatus: [category: ItemCategoryRecord];
    delete: [category: ItemCategoryRecord];
}>();

const hasChildren = computed(() => (props.node.children?.length ?? 0) > 0);
const isExpanded = computed(() => props.expandedIds.has(props.node.id));
const mobileIndent = computed(() => `${Math.min(props.depth, 3) * 16 + 12}px`);
const desktopIndent = computed(() => `${Math.min(props.depth, 8) * 24 + 12}px`);
</script>

<template>
    <div>
        <div
            class="flex flex-col gap-2 rounded-lg border border-transparent py-2.5 pr-3 transition-colors hover:border-slate-200 hover:bg-slate-50/80 sm:flex-row sm:items-center sm:justify-between [padding-left:var(--indent-mobile)] sm:[padding-left:var(--indent-desktop)]"
            :style="{ '--indent-mobile': mobileIndent, '--indent-desktop': desktopIndent }"
        >
            <div class="flex min-w-0 items-center gap-2.5">
                <button
                    v-if="hasChildren"
                    type="button"
                    :aria-expanded="isExpanded"
                    aria-label="Toggle children"
                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-slate-500 hover:bg-slate-200/70 hover:text-slate-800"
                    @click="emit('toggleExpand', node.id)"
                >
                    <component
                        :is="isExpanded ? ChevronDown : ChevronRight"
                        class="h-4 w-4"
                        aria-hidden="true"
                    />
                </button>
                <span v-else class="h-6 w-6 shrink-0" aria-hidden="true" />

                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-xs font-semibold text-blue-700">
                            {{ node.category_code }}
                        </span>
                        <button
                            type="button"
                            class="truncate text-sm font-semibold text-slate-900 hover:text-blue-700"
                            @click="emit('view', node)"
                        >
                            {{ node.category_name }}
                        </button>
                        <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">
                            L{{ node.category_level }}
                        </span>
                        <CategoryStatusBadge :status="node.status" />
                    </div>
                    <p class="mt-0.5 truncate text-xs text-slate-500">
                        {{ node.full_path }}
                        <span v-if="node.default_item_type_label">
                            &middot; {{ node.default_item_type_label }}
                        </span>
                    </p>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-1 pl-8 sm:pl-0">
                <button
                    v-if="node.can.view"
                    type="button"
                    title="View details"
                    :aria-label="`View ${node.category_name}`"
                    class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-200/60 hover:text-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                    @click="emit('view', node)"
                >
                    <Eye class="h-4 w-4" aria-hidden="true" />
                </button>
                <button
                    v-if="canCreate && node.status === 'active'"
                    type="button"
                    title="Add subcategory"
                    :aria-label="`Add subcategory under ${node.category_name}`"
                    class="rounded-lg p-1.5 text-blue-600 hover:bg-blue-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                    @click="emit('addChild', node)"
                >
                    <FolderPlus class="h-4 w-4" aria-hidden="true" />
                </button>
                <button
                    v-if="node.can.update"
                    type="button"
                    title="Edit category"
                    :aria-label="`Edit ${node.category_name}`"
                    class="rounded-lg p-1.5 text-slate-500 hover:bg-blue-50 hover:text-blue-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                    @click="emit('edit', node)"
                >
                    <Edit3 class="h-4 w-4" aria-hidden="true" />
                </button>
                <button
                    v-if="node.can.toggle_status"
                    type="button"
                    :title="node.status === 'active' ? 'Deactivate' : 'Activate'"
                    :aria-label="`${node.status === 'active' ? 'Deactivate' : 'Activate'} ${node.category_name}`"
                    class="rounded-lg p-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                    :class="
                        node.status === 'active'
                            ? 'text-amber-600 hover:bg-amber-50'
                            : 'text-emerald-600 hover:bg-emerald-50'
                    "
                    @click="emit('toggleStatus', node)"
                >
                    <Power class="h-4 w-4" aria-hidden="true" />
                </button>
                <button
                    v-if="node.can.delete"
                    type="button"
                    :disabled="node.has_dependencies"
                    :title="
                        node.has_dependencies
                            ? 'Cannot delete: has subcategories or linked items'
                            : 'Delete category'
                    "
                    :aria-label="`Delete ${node.category_name}`"
                    class="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                    @click="emit('delete', node)"
                >
                    <Trash2 class="h-4 w-4" aria-hidden="true" />
                </button>
            </div>
        </div>

        <div v-if="hasChildren && isExpanded" class="space-y-0.5">
            <CategoryTreeNode
                v-for="child in node.children"
                :key="child.id"
                :node="child"
                :depth="depth + 1"
                :expanded-ids="expandedIds"
                :can-create="canCreate"
                @toggle-expand="emit('toggleExpand', $event)"
                @view="emit('view', $event)"
                @edit="emit('edit', $event)"
                @add-child="emit('addChild', $event)"
                @toggle-status="emit('toggleStatus', $event)"
                @delete="emit('delete', $event)"
            />
        </div>
    </div>
</template>
