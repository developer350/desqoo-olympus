<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import type { BreadcrumbItem } from '@/types/navigation';

interface Props {
    items: BreadcrumbItem[];
}

defineProps<Props>();
</script>

<template>
    <nav v-if="items.length > 0" aria-label="Breadcrumb" class="hidden sm:flex items-center">
        <ol class="flex items-center gap-1.5 text-xs text-slate-500">
            <li
                v-for="(item, index) in items"
                :key="`${item.label}-${index}`"
                class="flex items-center gap-1.5"
            >
                <ChevronRight
                    v-if="index > 0"
                    class="h-3.5 w-3.5 text-slate-400 shrink-0"
                    aria-hidden="true"
                />

                <Link
                    v-if="item.href && index < items.length - 1"
                    :href="item.href"
                    class="font-medium text-slate-500 transition-colors hover:text-slate-800"
                >
                    {{ item.label }}
                </Link>
                <span
                    v-else
                    :aria-current="index === items.length - 1 ? 'page' : undefined"
                    :class="
                        index === items.length - 1
                            ? 'font-semibold text-slate-700'
                            : 'font-medium text-slate-500'
                    "
                >
                    {{ item.label }}
                </span>
            </li>
        </ol>
    </nav>
</template>
