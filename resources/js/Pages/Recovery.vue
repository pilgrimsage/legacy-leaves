<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
const props = defineProps<{
    mode: "verify" | "forgot" | "reset";
    email?: string;
    token?: string;
}>();
const form = useForm({
    email: props.email ?? "",
    password: "",
    password_confirmation: "",
    token: props.token ?? "",
});
const modes = {
    verify: [
        "Verify your email",
        "Open the link in your inbox to access your family archive.",
        "Resend verification email",
        "/verification-notification",
    ],
    forgot: [
        "Recover your account",
        "Enter the email address you used to sign up.",
        "Send reset link",
        "/forgot-password",
    ],
    reset: [
        "Choose a new password",
        "Use at least 12 characters.",
        "Update password",
        "/reset-password",
    ],
};
const [heading, description, button, url] = modes[props.mode];
</script>
<template>
    <Head :title="heading" />
    <form
        @submit.prevent="
            form.post(url, {
                onFinish: () => form.reset('password', 'password_confirmation'),
            })
        "
    >
        <h2>{{ heading }}</h2>
        <div>{{ description }}</div>
        <label v-if="mode !== 'verify'"
            >Email<input
                type="email"
                autocomplete="email"
                v-model="form.email"
                required
        /></label>
        <template v-if="mode === 'reset'">
            <label
                >New password<input
                    type="password"
                    autocomplete="new-password"
                    v-model="form.password"
                    required
                    minlength="12"
            /></label>
            <label
                >Confirm password<input
                    type="password"
                    autocomplete="new-password"
                    v-model="form.password_confirmation"
                    required
            /></label>
        </template>
        <div role="alert" v-for="error in form.errors">{{ error }}</div>
        <button :disabled="form.processing">{{ button }}</button>
        <Link v-if="mode !== 'verify'" href="/login">Back to sign in</Link>
    </form>
</template>
<style scoped>
form {
    max-width: 480px;
    margin: auto;
}
</style>
