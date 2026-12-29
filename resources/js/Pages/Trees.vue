<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
defineProps<{
    invitations: {
        id: number;
        accepted_at: string | null;
        expires_at: string;
        name: string;
        sender: string;
    }[];
    usage: {
        plan: string;
        trees: number;
        people: number;
        bytes: number;
        limits: { trees: number; people: number; storage_mb: number };
    };
    trees: {
        id: number;
        name: string;
        description: string | null;
        people_count: number;
    }[];
}>();
const form = useForm({ name: "", description: "" });
</script>
<template>
    <Head title="My family trees" />
    <small>Private collection</small>
    <h1>My family trees</h1>
    <div>
        {{ usage.plan.toUpperCase() }} · {{ usage.trees }} /
        {{ usage.limits.trees }} trees · {{ usage.people }} /
        {{ usage.limits.people }} people ·
        {{ (usage.bytes / 1048576).toFixed(2) }} /
        {{ usage.limits.storage_mb }} MB
    </div>
    <div v-if="invitations.length" class="card">
        <h2>Shared with me</h2>
        <article v-for="i in invitations" :key="i.id" style="flex-wrap: wrap">
            <div>
                {{ i.name }} · {{ i.sender }}<br />Read only until
                {{ i.expires_at }} UTC
            </div>
            <Link v-if="i.accepted_at" :href="'/shared/' + i.id">View tree</Link
            ><Link v-else as="button" method="post" :href="'/shared/' + i.id"
                >Accept invitation</Link
            >
        </article>
    </div>
    <section>
        <div>
            <p v-if="!trees.length">
                Create your first tree to start adding family members. Only you
                can view it.
            </p>
            <Link
                class="card"
                v-for="tree in trees"
                :key="tree.id"
                :href="'/trees/' + tree.id"
            >
                <small
                    >{{ tree.people_count }}
                    {{ tree.people_count === 1 ? "person" : "people" }} ·
                    Private</small
                >
                <h2>{{ tree.name }} →</h2>
                <p v-if="tree.description">{{ tree.description }}</p>
            </Link>
        </div>
        <form @submit.prevent="form.post('/trees')">
            <h2>New family tree</h2>
            <label
                >Tree name<input
                    required
                    maxlength="120"
                    v-model="form.name"
                    placeholder="The Rao family"
            /></label>
            <label
                >Description (optional)<textarea
                    maxlength="600"
                    v-model="form.description"
                />
            </label>
            <div role="alert" v-for="error in form.errors">{{ error }}</div>
            <button :disabled="form.processing">Create tree</button>
        </form>
    </section>
</template>
