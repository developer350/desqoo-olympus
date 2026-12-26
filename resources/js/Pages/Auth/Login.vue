<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import Checkbox from '@/Components/Auth/Checkbox.vue';
import PasswordInput from '@/Components/Auth/PasswordInput.vue';
import PrimaryButton from '@/Components/Auth/PrimaryButton.vue';
import StatusBanner from '@/Components/Auth/StatusBanner.vue';
import TextInput from '@/Components/Auth/TextInput.vue';
import { routes } from '@/lib/routes';

interface Props {
    status?: string | null;
}

defineProps<Props>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit(): void {
    form.post(routes.loginStore, {
        onFinish: () => {
            form.reset('password');
        },
    });
}
</script>

<template>
    <Head title="Sign In" />

    <AuthLayout
        title="Let's Get Started!"
        subtitle="Please fill the below details to Sign In your account"
    >
        <StatusBanner
            v-if="status"
            variant="success"
            :message="status"
            class="mb-5"
        />

        <form class="space-y-4" novalidate @submit.prevent="submit">
            <TextInput
                id="email"
                v-model="form.email"
                label="Email Address"
                type="email"
                autocomplete="email"
                placeholder="operator@desqooolympus.local"
                required
                autofocus
                :error="form.errors.email"
                @update:model-value="form.clearErrors('email')"
            >
                <template #icon>
                    <svg
                        class="h-4 w-4"
                        viewBox="0 0 20 20"
                        fill="currentColor"
                        aria-hidden="true"
                    >
                        <path
                            d="M3 4a2 2 0 00-2 2v1.161l8.441 4.221a1.25 1.25 0 001.118 0L19 7.162V6a2 2 0 00-2-2H3z"
                        />
                        <path
                            d="M19 8.839l-7.77 3.885a2.75 2.75 0 01-2.46 0L1 8.839V14a2 2 0 002 2h14a2 2 0 002-2V8.839z"
                        />
                    </svg>
                </template>
            </TextInput>

            <PasswordInput
                id="password"
                v-model="form.password"
                label="Password"
                autocomplete="current-password"
                placeholder="Enter your password"
                required
                :error="form.errors.password"
                @update:model-value="form.clearErrors('password')"
            />

            <div class="flex flex-wrap items-center justify-between gap-3">
                <Checkbox
                    id="remember"
                    v-model="form.remember"
                    label="Remember me"
                />

                <Link
                    :href="routes.passwordRequest"
                    class="inline-flex min-h-[44px] items-center rounded px-1 text-sm font-medium text-sky-400 hover:text-sky-300 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400 focus-visible:ring-offset-2 focus-visible:ring-offset-[#050811]"
                >
                    Forgot Password?
                </Link>
            </div>

            <div class="pt-1">
                <PrimaryButton :loading="form.processing">
                    Sign In
                </PrimaryButton>
            </div>
        </form>
    </AuthLayout>
</template>
