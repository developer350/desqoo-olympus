<script setup lang="ts">
import { ref, watch } from 'vue';
import { ChevronsDownUp, ChevronsUpDown, FolderTree } from 'lucide-vue-next';
import CategoryTreeNode from '@/Components/ItemCategories/CategoryTreeNode.vue';
import type { ItemCategoryRecord } from '@/types/item-categories';

interface Props {
    nodes: ItemCategoryRecord[];
    canCreate?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    canCreate: false,
});

const emit = defineEmits<{
    view: [category: ItemCategoryRecord];
    edit: [category: ItemCategoryRecord];
    addChild: [category: ItemCategoryRecord];
    toggleStatus: [category: ItemCategoryRecord];
    delete: [category: ItemCategoryRecord];
}>();

const expandedIds = ref<Set<number>>(new Set());

function collectAllIds(list: ItemCategoryRecord[], acc: number[] = []): number[] {
    for (const item of list) {
        if (item.children && item.children.length > 0) {
            acc.push(item.id);
            collectAllIds(item.children, acc);
        }
    }

    return acc;
}

watch(
    () => props.nodes,
    (newNodes) => {
        expandedIds.value = new Set(collectAllIds(newNodes));
    },
    { immediate: true }
);

function toggleExpand(id: number): void {
    const next = new Set(expandedIds.value);
    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }
    expandedIds.value = next;
}

function expandAll(): void {
    expandedIds.value = new Set(collectAllIds(props.nodes));
}

function collapseAll(): void {
    expandedIds.value = new Set();
}
</script>

<template>
    <div class="rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-800">
                Category Hierarchy Tree
            </h2>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    @click="expandAll"
                >
                    <ChevronsUpDown class="h-3.5 w-3.5" aria-hidden="true" />
                    Expand All
                </button>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                    @click="collapseAll"
                >
                    <ChevronsDownUp class="h-3.5 w-3.5" aria-hidden="true" />
                    Collapse All
                </button>
            </div>
        </div>

        <div
            v-if="nodes.length === 0"
            class="flex flex-col items-center justify-center px-6 py-14 text-center"
        >
            <div class="flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                <FolderTree class="h-6 w-6" aria-hidden="true" />
            </div>
            <h3 class="mt-3 text-sm font-semibold text-slate-900">
                No matching categories in tree
            </h3>
            <p class="mt-1 text-xs text-slate-500">
                Adjust filters or add a new root category.
            </p>
        </div>

        <div v-else class="space-y-0.5 p-2">
            <CategoryTreeNode
                v-for="node in nodes"
                :key="node.id"
                :node="node"
                :depth="0"
                :expanded-ids="expandedIds"
                :can-create="canCreate"
                @toggle-expand="toggleExpand"
                @view="emit('view', $event)"
                @edit="emit('edit', $event)"
                @add-child="emit('addChild', $event)"
                @toggle-status="emit('toggleStatus', $event)"
                @delete="emit('delete', $event)"
            />
        </div>
    </div>
</template>
