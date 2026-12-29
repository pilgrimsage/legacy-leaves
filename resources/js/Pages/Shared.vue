<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
import { defineAsyncComponent } from "vue";
const FamilyMap = defineAsyncComponent(() => import("../FamilyMap.vue"));
const props = defineProps<{ tree: Family; expires: string }>();
function name(id: number) {
    return props.tree.people.find((p) => p.id === id)?.name;
}
</script>
<template>
    <Head title="Shared tree" />
    <Link href="/trees">← My family trees</Link>
    <h1>{{ tree.name }}</h1>
    <p>Read only · Access ends {{ expires }} UTC</p>
    <FamilyMap :tree="tree" />
    <h2 style="margin-top: 24px">Shared members</h2>
    <article v-for="p in tree.people" :key="p.id">
        <strong>{{ p.name }}</strong
        ><span v-if="p.birth_year">Born {{ p.birth_year }}</span>
    </article>
    <article v-for="l in tree.links" :key="l.id">
        {{ name(l.source) }} is {{ l.kind }} of {{ name(l.target) }}
    </article>
</template>
