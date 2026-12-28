<script setup lang="ts">
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import SidebarMenuItem from '@/Components/SidebarMenuItem.vue';
import type { NavigationGroup } from '@/types/navigation';

interface Props {
    group: NavigationGroup;
    currentUrl: string;
    collapsed?: boolean;
    isFirst?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    collapsed: false,
    isFirst: false,
});

const page = usePage();
const permissions = computed(() => page.props.auth.user?.permissions ?? []);

const visibleItems = computed(() =>
    props.group.items.filter((item) => {
        if (item.requiredPermission && !permissions.value.includes(item.requiredPermission)) {
            return false;
        }
        if (item.implemented === 'group') {
            return item.children.some(
                (child) =>
                    !child.requiredPermission ||
                    permissions.value.includes(child.requiredPermission)
            );
        }

        return true;
    })
);
</script>

<template>
    <div v-if="visibleItems.length > 0" class="space-y-1">
        <div
            v-if="!collapsed"
            class="px-3 pb-1 pt-2 text-[11px] font-semibold tracking-wider text-slate-500 uppercase"
        >
            {{ group.label }}
        </div>
        <div
            v-else-if="!isFirst"
            class="mx-3 my-2 border-t border-slate-200"
            aria-hidden="true"
        />

        <div class="space-y-0.5">
            <SidebarMenuItem
                v-for="item in visibleItems"
                :key="item.id"
                :item="item"
                :current-url="currentUrl"
                :collapsed="collapsed"
            />
        </div>
    </div>
</template>
