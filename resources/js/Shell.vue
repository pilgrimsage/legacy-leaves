<script setup lang="ts">
import { Link, usePage } from "@inertiajs/vue3";
const page = usePage<{
    account: { name: string; is_admin: boolean } | null;
    notice?: string;
}>();
</script>
<template>
    <header>
        <Link href="/" class="brand"
            ><svg viewBox="0 0 40 40" width="38" aria-hidden="true">
                <path
                    fill="#225640"
                    d="M19 39V25Q0 26 1 7Q19 8 19 23Q17 3 38 1Q40 19 22 21V39Z"
                />
                <path fill="#bd763e" d="M24 34Q24 22 38 22Q37 34 24 34" /></svg
            >Legacy Leaves</Link
        >
        <Link v-if="page.props.account" href="/account">Account</Link>
        <Link v-else-if="page.url === '/'" href="/login">Sign in</Link>
        <Link v-if="page.props.account?.is_admin" href="/admin">Admin</Link>
        <Link
            v-if="page.props.account"
            as="button"
            method="post"
            href="/logout"
            class="plain"
            >Sign out</Link
        >
    </header>
    <main>
        <p role="status" v-if="page.props.notice">{{ page.props.notice }}</p>
        <slot />
    </main>
</template>

<style scoped>
header {
    flex-wrap: wrap;
}
.brand {
    margin-right: auto;
}
</style>
