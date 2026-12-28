<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
import { watch } from "vue";
const props = defineProps<{ register: boolean }>();
const form = useForm({
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
});
watch(
    () => props.register,
    () => {
        form.reset();
        form.clearErrors();
    },
);
function submit() {
    form.post(props.register ? "/register" : "/login", {
        onFinish: () => form.reset("password", "password_confirmation"),
    });
}
</script>
<template>
    <Head :title="register ? 'Create account' : 'Sign in'" />
    <section class="auth">
        <div>
            <small>Family archives</small>
            <h1>Every family <br />has a story.</h1>
            <p>
                Start with a name. Build a private record of the people who came
                before you.
            </p>
        </div>
        <form @submit.prevent="submit">
            <h2>{{ register ? "Create your account" : "Welcome back" }}</h2>
            <label v-if="register"
                >Your name<input
                    v-model="form.name"
                    autocomplete="name"
                    required
                    maxlength="100"
            /></label>
            <label
                >Email<input
                    v-model="form.email"
                    type="email"
                    autocomplete="email"
                    required
            /></label>
            <label
                >Password<input
                    v-model="form.password"
                    type="password"
                    :autocomplete="
                        register ? 'new-password' : 'current-password'
                    "
                    :placeholder="register ? 'At least 12 characters' : ''"
                    required
            /></label>
            <label v-if="register"
                >Confirm password<input
                    v-model="form.password_confirmation"
                    type="password"
                    autocomplete="new-password"
                    required
            /></label>
            <div role="alert" v-for="error in form.errors">{{ error }}</div>
            <button :disabled="form.processing">
                {{ register ? "Create account" : "Sign in" }}
            </button>
            <Link :href="register ? '/login' : '/register'">{{
                register ? "Already registered? Sign in" : "Create an account"
            }}</Link>
            <Link v-if="!register" href="/forgot-password"
                >Forgot password?</Link
            >
        </form>
    </section>
</template>
