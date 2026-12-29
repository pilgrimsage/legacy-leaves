<script setup lang="ts">
import { Head, Link, useForm, router, usePage } from "@inertiajs/vue3";
import { ref, defineAsyncComponent, computed } from "vue";
const FamilyMap = defineAsyncComponent(() => import("../FamilyMap.vue"));
const props = defineProps<{
    tree: Family;
    remote: boolean;
    proposal: Suggestion | null;
}>();
const base = "/trees/" + props.tree.id;
const mode = ref("Add person");
const person = ref<Member>();
const profile = useForm({
    name: "",
    birth_year: "" as number | string,
    bio: "",
    photo: null as File | null,
    remove: false,
});
const relation = useForm({ source: "", kind: "parent", target: "" });
const suggestion = useForm({ text: "" });
const preview = ref<Suggestion | null>(null);
const page = usePage();
const message = ref("");
const error = computed(() => Object.values(page.props.errors)[0]);
function open(tab: string, p?: Member) {
    mode.value = tab;
    message.value = "";
    person.value = p;
    preview.value = null;
    profile.reset();
    if (p)
        Object.assign(profile, {
            name: p.name,
            birth_year: p.birth_year ?? "",
            bio: p.bio ?? "",
        });
    router.replace({
        props: (current) => ({ ...current, errors: {} }),
        preserveState: true,
        preserveScroll: true,
    });
}
function edit(id: number) {
    open(
        "Profile",
        props.tree.people.find((p) => p.id === id),
    );
    document.getElementById("editor")?.scrollIntoView({ block: "nearest" });
}
function saved() {
    message.value = "Changes saved";
    preview.value = null;
    profile.reset();
    person.value = undefined;
    mode.value = "Add person";
    relation.reset();
    suggestion.reset();
}
const options = {
    preserveScroll: true,
    onSuccess: saved,
    onStart: () => {
        message.value = "";
    },
};
function save() {
    profile.post(
        base + "/people" + (person.value ? "/" + person.value.id : ""),
        options,
    );
}
function remove(id: number) {
    if (
        window.confirm(
            "Remove this relationship? Both profiles will stay in the tree.",
        )
    )
        router.delete(base + "/links/" + id, options);
}
function label(id: number) {
    const p = props.tree.people.find((p) => p.id === id);
    return p?.name + " · #" + id;
}
</script>
<template>
    <Head :title="tree.name" />
    <Link href="/trees">← My family trees</Link>
    <h1>{{ tree.name }}</h1>
    <div style="margin-bottom: 20px">
        <Link :href="base + '/tools'" style="margin-right: 20px"
            >Import &amp; share</Link
        >
        <Link :href="base + '/history'">Family history →</Link>
        <Link style="margin-left: 20px" :href="base + '/book'"
            >Book Studio</Link
        >
    </div>
    <p v-if="tree.description">{{ tree.description }}</p>
    <template v-if="tree.people.length">
        <FamilyMap :tree="tree" @edit="edit" />
        <div class="legend">
            ↓ Parent to child · <span>┄ Spouses</span> · Select a person to edit
        </div>
    </template>
    <section>
        <div>
            <small>Family members · {{ tree.people.length }}</small>
            <p v-if="!tree.people.length">
                Add yourself or a relative to begin.
            </p>
            <article v-for="p in tree.people" :key="p.id">
                <button class="plain" @click="edit(p.id)">
                    {{ label(p.id) }}</button><span v-if="p.birth_year"
                    >Born {{ p.birth_year }}</span
                >
                <Link :href="base + '/people/' + p.id">Profile</Link>
            </article>
            <div v-if="tree.links.length" class="links">
                <small>Relationships</small>
                <article v-for="l in tree.links" :key="l.id">
                    <span
                        >{{ label(l.source) }} is {{ l.kind }} of
                        {{ label(l.target) }}</span
                    ><button class="plain" @click="remove(l.id)">Remove</button>
                </article>
            </div>
        </div>
        <div id="editor">
            <nav>
                <button
                    v-for="tab in ['Add person', 'Connect', 'Assistant']"
                    :key="tab"
                    :class="{ plain: mode !== tab }"
                    @click="open(tab)"
                >
                    {{ tab }}
                </button>
            </nav>
            <div v-if="error" role="alert">{{ error }}</div>
            <div v-if="message" role="status">{{ message }}</div>
            <form
                v-if="mode === 'Add person' || mode === 'Profile'"
                :key="person?.id"
                @submit.prevent="save"
            >
                <h2>{{ person ? "Edit profile" : "Add a person" }}</h2>
                <label
                    >Full name<input
                        v-model="profile.name"
                        maxlength="150"
                        required
                /></label>
                <label
                    >Birth year (optional)<input
                        v-model="profile.birth_year"
                        type="number"
                        min="1"
                        :max="new Date().getFullYear()"
                /></label>
                <template v-if="person">
                    <label
                        >Biography<textarea
                            v-model="profile.bio"
                            maxlength="3000"
                            rows="4"
                        />
                    </label>
                    <label
                        >Portrait (up to 3 MB)<input
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            @change="
                                profile.photo =
                                    ($event.target as HTMLInputElement)
                                        .files?.[0] ?? null
                            "
                    /></label>
                    <label v-if="person.photo && !profile.photo"
                        ><input type="checkbox" v-model="profile.remove" />
                        Remove portrait</label
                    >
                </template>
                <button :disabled="profile.processing">
                    {{ person ? "Save profile" : "Add person" }}
                </button>
            </form>
            <form
                v-else-if="mode === 'Connect'"
                @submit.prevent="relation.post(base + '/links', options)"
            >
                <h2>Connect people</h2>
                <p v-if="tree.people.length < 2">Add two people first.</p>
                <template v-else>
                    <label
                        >First person<select v-model="relation.source" required>
                            <option value="">Choose a member</option>
                            <option v-for="p in tree.people" :value="p.id">
                                {{ label(p.id) }}
                            </option>
                        </select></label
                    >
                    <label
                        >Relationship<select v-model="relation.kind">
                            <option
                                v-for="k in ['parent', 'child', 'spouse']"
                                :value="k"
                            >
                                is {{ k }} of
                            </option>
                        </select></label
                    >
                    <label
                        >Second person<select
                            v-model="relation.target"
                            required
                        >
                            <option value="">Choose a member</option>
                            <option
                                v-for="p in tree.people"
                                :value="p.id"
                                :disabled="
                                    String(p.id) === String(relation.source)
                                "
                            >
                                {{ label(p.id) }}
                            </option>
                        </select></label
                    >
                    <button :disabled="relation.processing">
                        Save relationship
                    </button>
                </template>
            </form>
            <form
                v-else
                @submit.prevent="
                    suggestion.post(base + '/preview', {
                        preserveScroll: true,
                        onSuccess: () => {
                            preview = props.proposal;
                        },
                    })
                "
            >
                <h2>Family assistant</h2>
                <template v-if="!preview">
                    <div>
                        {{
                            remote
                                ? "Your sentence will be sent to the configured AI provider."
                                : "Local mode · Try “Mira is the mother of Arun” or “Arun is the husband of Leela”."
                        }}
                    </div>
                    <label
                        >Describe a relationship<textarea
                            required
                            v-model="suggestion.text"
                            placeholder="Mira is the mother of Arun"
                            maxlength="500"
                        />
                    </label>
                    <button :disabled="suggestion.processing">
                        Preview changes
                    </button></template
                >
                <template v-else>
                    <strong>Review before saving</strong>
                    <div>
                        {{ preview.source.name }} is {{ preview.kind }} of
                        {{ preview.target.name }}.
                    </div>
                    <div v-for="p in [preview.source, preview.target]">
                        {{ p.id ? "Use #" + p.id : "Create person" }} ·
                        {{ p.name }}
                    </div>
                    <button
                        type="button"
                        @click="
                            router.post(
                                base + '/confirm',
                                { token: preview.token },
                                {
                                    ...options,
                                    onError: () => {
                                        preview = null;
                                    },
                                },
                            )
                        "
                    >
                        Confirm changes
                    </button>
                    <button
                        type="button"
                        class="plain"
                        @click="
                            router.delete(base + '/preview', {
                                data: { token: preview.token },
                                preserveScroll: true,
                                onSuccess: () => {
                                    preview = null;
                                },
                            })
                        "
                    >
                        Cancel
                    </button>
                </template>
            </form>
        </div>
    </section>
</template>
<style scoped>
nav {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
    margin-bottom: 14px;
}
nav button {
    font-size: 14px;
}
select {
    display: block;
    width: 100%;
    border-radius: 8px;
    padding: 12px 6px;
    margin-top: 6px;
    background: white;
    color: inherit;
    border: 1px solid #bbc7be;
}
input[type="checkbox"] {
    display: inline;
    width: auto;
}
form > * {
    min-width: 0;
}
.links {
    margin-top: 30px;
}
.legend {
    font-size: 14px;
    margin-top: 12px;
}
.legend span {
    color: #9d5824;
}
[role] {
    padding: 12px;
}
@media (max-width: 740px) {
    #editor {
        grid-row: 1;
    }
}
</style>
