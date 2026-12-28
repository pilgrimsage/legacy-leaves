<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
const props = defineProps<{
    tree: {
        id: number;
        name: string;
        description: string | null;
        people: { id: number; name: string; birth_year: number | null }[];
    };
}>();
const form = useForm({ name: "", birth_year: "" });
function add() {
    form.post("/trees/" + props.tree.id + "/people", {
        onSuccess: () => {
            form.reset();
        },
    });
}
</script>
<template>
    <Head :title="tree.name" />
    <Link href="/trees">← My family trees</Link>
    <h1>{{ tree.name }}</h1>
    <p>{{ tree.description }}</p>
    <section>
        <div>
            <small>Family members · {{ tree.people.length }}</small>
            <p v-if="!tree.people.length">
                Add yourself or a relative to begin.
            </p>
            <article v-for="person in tree.people" :key="person.id">
                <strong>{{ person.name }}</strong
                ><span v-if="person.birth_year"
                    >Born {{ person.birth_year }}</span
                >
            </article>
        </div>
        <form @submit.prevent="add">
            <h2>Add a person</h2>
            <label
                >Full name<input v-model="form.name" maxlength="150" required
            /></label>
            <label
                >Birth year (optional)<input
                    v-model="form.birth_year"
                    type="number"
                    min="1"
                    :max="new Date().getFullYear()"
            /></label>
            <div role="alert" v-for="error in form.errors">{{ error }}</div>
            <button :disabled="form.processing">Add person</button>
        </form>
    </section>
</template>
