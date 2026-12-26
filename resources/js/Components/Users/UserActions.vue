<script setup lang="ts">
import { KeyRound, Pencil, Power, Trash2 } from 'lucide-vue-next';
import type { UserRecord } from '@/types/users';

interface Props {
    user: UserRecord;
    disabled?: boolean;
}

withDefaults(defineProps<Props>(), {
    disabled: false,
});

const emit = defineEmits<{
    (e: 'edit', user: UserRecord): void;
    (e: 'toggle-status', user: UserRecord): void;
    (e: 'send-reset-link', user: UserRecord): void;
    (e: 'delete', user: UserRecord): void;
}>();
</script>

<template>
    <div v-if="user.is_self" class="flex items-center justify-end">
        <span
            class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-xs font-medium text-blue-700"
        >
            Current Account
        </span>
    </div>

    <div v-else class="flex items-center justify-end gap-1">
        <button
            v-if="user.can.update"
            type="button"
            :disabled="disabled"
            title="Edit user"
            :aria-label="`Edit ${user.name}`"
            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 disabled:opacity-50"
            @click="emit('edit', user)"
        >
            <Pencil class="h-4 w-4" aria-hidden="true" />
        </button>

        <button
            v-if="user.can.toggle_status"
            type="button"
            :disabled="disabled"
            :title="user.is_active ? 'Deactivate user' : 'Activate user'"
            :aria-label="
                user.is_active
                    ? `Deactivate ${user.name}`
                    : `Activate ${user.name}`
            "
            class="inline-flex h-8 w-8 items-center justify-center rounded-lg transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 disabled:opacity-50"
            :class="
                user.is_active
                    ? 'text-amber-600 hover:bg-amber-50 hover:text-amber-700'
                    : 'text-emerald-600 hover:bg-emerald-50 hover:text-emerald-700'
            "
            @click="emit('toggle-status', user)"
        >
            <Power class="h-4 w-4" aria-hidden="true" />
        </button>

        <button
            v-if="user.can.send_reset_link && user.is_active"
            type="button"
            :disabled="disabled"
            title="Send password reset link"
            :aria-label="`Send password reset link to ${user.name}`"
            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-blue-600 transition-colors hover:bg-blue-50 hover:text-blue-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 disabled:opacity-50"
            @click="emit('send-reset-link', user)"
        >
            <KeyRound class="h-4 w-4" aria-hidden="true" />
        </button>

        <button
            v-if="user.can.delete"
            type="button"
            :disabled="disabled"
            title="Delete user"
            :aria-label="`Delete ${user.name}`"
            class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-rose-600 transition-colors hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-600 disabled:opacity-50"
            @click="emit('delete', user)"
        >
            <Trash2 class="h-4 w-4" aria-hidden="true" />
        </button>
    </div>
</template>
