<script setup lang="ts">
import BrandEmblem from '@/Components/Auth/BrandEmblem.vue';
import FactoryIllustration from '@/Components/Auth/FactoryIllustration.vue';

interface Props {
    title: string;
    subtitle?: string;
}

defineProps<Props>();
</script>

<template>
    <div class="flex min-h-screen flex-col lg:flex-row bg-[#050811] text-slate-100">
        <!-- Desktop Left Branding Panel -->
        <aside
            class="hidden lg:flex lg:w-[46%] xl:w-[47%] relative flex-col justify-between overflow-hidden bg-[#080D24] px-10 py-10 xl:px-14 xl:py-12 border-r border-slate-800/60"
        >
            <div class="olympus-mosaic" aria-hidden="true" />

            <div class="relative z-10">
                <BrandEmblem />
            </div>

            <div class="relative z-10 my-auto flex items-center justify-center py-8">
                <FactoryIllustration />
            </div>

            <div class="relative z-10">
                <h2
                    class="text-2xl xl:text-[26px] font-bold tracking-tight text-white text-center"
                >
                    Unlock Manufacturing Excellence
                </h2>
                <p
                    class="mx-auto mt-3 max-w-md text-center text-sm leading-6 text-slate-300"
                >
                    Welcome to the future of production optimization. Our Production Management System empowers you to maximize efficiency, minimize downtime, and elevate your manufacturing processes to new heights.
                </p>
            </div>
        </aside>

        <!-- Mobile Header -->
        <header
            class="flex items-center justify-between border-b border-slate-800/80 bg-[#080D24] px-5 py-4 lg:hidden"
        >
            <BrandEmblem size="sm" />
        </header>

        <!-- Right Form Panel -->
        <main
            class="flex flex-1 flex-col items-center justify-center bg-[#050811] px-5 py-10 sm:px-8 lg:px-12"
        >
            <div class="w-full max-w-[400px]">
                <header class="mb-7">
                    <h1 class="text-2xl font-bold tracking-tight text-white">
                        {{ title }}
                    </h1>
                    <p
                        v-if="subtitle"
                        class="mt-2 text-sm leading-6 text-slate-400"
                    >
                        {{ subtitle }}
                    </p>
                </header>

                <slot />

                <footer class="mt-8 text-center text-xs text-slate-400">
                    Desqoo Olympus &bull; Authorized Personnel Only
                </footer>
            </div>
        </main>
    </div>
</template>
