<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { ChevronDown, LogOut, User } from 'lucide-vue-next';
import { routes } from '@/lib/routes';

const page = usePage();
const user = computed(() => page.props.auth.user);

const isOpen = ref(false);
const containerRef = ref<HTMLElement | null>(null);
const logoutForm = useForm({});

const initials = computed(() => {
    const name = user.value?.name?.trim();
    if (!name) {
        return 'SC';
    }
    const parts = name.split(/\s+/);
    return parts
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
});

function toggleDropdown(): void {
    isOpen.value = !isOpen.value;
}

function closeDropdown(): void {
    isOpen.value = false;
}

function logout(): void {
    logoutForm.post(routes.logout);
}

function handleDocumentClick(event: MouseEvent): void {
    if (
        isOpen.value &&
        containerRef.value &&
        !containerRef.value.contains(event.target as Node)
    ) {
        closeDropdown();
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isOpen.value) {
        closeDropdown();
    }
}

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div ref="containerRef" class="relative">
        <button
            type="button"
            aria-label="User account menu"
            :aria-expanded="isOpen"
            aria-haspopup="true"
            class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-left transition-colors hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
            @click="toggleDropdown"
        >
            <span
                class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-blue-700 text-xs font-bold text-white"
                aria-hidden="true"
            >
                {{ initials }}
            </span>
            <span class="hidden md:flex md:flex-col md:min-w-0">
                <span class="max-w-[130px] truncate text-xs font-semibold text-slate-800 leading-tight">
                    {{ user?.name ?? 'Operator' }}
                </span>
                <span class="max-w-[130px] truncate text-[11px] text-slate-500 leading-tight">
                    {{ user?.role_label ?? 'User' }}
                </span>
            </span>
            <ChevronDown
                class="h-4 w-4 text-slate-400 transition-transform duration-150"
                :class="isOpen ? 'rotate-180' : ''"
                aria-hidden="true"
            />
        </button>

        <div
            v-if="isOpen"
            role="menu"
            aria-label="User account menu"
            class="absolute right-0 mt-2 w-64 origin-top-right rounded-xl border border-slate-200 bg-white shadow-lg z-40"
        >
            <div class="border-b border-slate-200 px-4 py-3">
                <div class="flex items-center gap-2.5">
                    <div
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-700"
                    >
                        <User class="h-[18px] w-[18px]" aria-hidden="true" />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-slate-900">
                            {{ user?.name ?? 'Operator' }}
                        </p>
                        <p class="truncate text-xs text-slate-500">
                            {{ user?.email ?? '' }}
                        </p>
                    </div>
                </div>
            </div>

            <div class="p-1.5">
                <button
                    type="button"
                    role="menuitem"
                    :disabled="logoutForm.processing"
                    class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium text-rose-700 transition-colors hover:bg-rose-50 disabled:opacity-60"
                    @click="logout"
                >
                    <LogOut class="h-[18px] w-[18px]" aria-hidden="true" />
                    <span>{{ logoutForm.processing ? 'Signing out...' : 'Sign Out' }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
