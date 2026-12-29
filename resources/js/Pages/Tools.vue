<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from "@inertiajs/vue3";
import { ref, computed, watch } from "vue";
type Person = { id: number; name: string; birth_year: number | null };
type Batch = {
    token: string;
    operation: string;
    people: {
        key: string;
        name: string;
        birth_year: number | null;
        matches: number[];
        repeated: boolean;
        earlier: number[];
    }[];
    links: [string, string, string][];
};
const props = defineProps<{
    tree: { name: string; id: number };
    people: Person[];
    others: { name: string; id: number }[];
    preview: Batch | null;
    shares: {
        id: number;
        people: number[];
        email: string;
        accepted_at: string | null;
        expires_at: string;
        years: boolean;
    }[];
    changes: {
        id: number;
        time: string;
        operation: string;
        people: number;
        links: number;
        canUndo: boolean;
        undone: string | null;
    }[];
}>();
const base = "/trees/" + props.tree.id;
const url = base + "/tools";
const page = usePage();
const upload = useForm({ file: null as File | null });
const merge = useForm({ source: "" });
const apply = useForm({ choices: [] as string[], token: "" });
const invite = useForm({
    email: "",
    days: 30,
    people: [] as number[],
    years: false,
});
const query = ref("");
const visible = computed(() =>
    props.people.filter((p) =>
        p.name.toLowerCase().includes(query.value.toLowerCase()),
    ),
);
const tab = ref(props.preview ? "Review" : "Transfer");
const name = (id: number) => {
    const p = props.people.find((p) => p.id === id);
    return p?.name + " · #" + id + (p?.birth_year ? " · " + p.birth_year : "");
};
const sourceName = (key: string) =>
    props.preview?.people.find((p) => p.key === key)?.name;
watch(
    () => props.preview?.token,
    () => {
        if (props.preview) {
            tab.value = "Review";
            apply.token = props.preview.token;
            apply.choices = props.preview.people.map((p) =>
                p.matches.length || p.repeated ? "" : "new",
            );
        } else if (tab.value === "Review") tab.value = "History";
    },
    { immediate: true },
);
function revoke(id: number) {
    if (confirm("End access to this tree?"))
        router.delete(base + "/invite/" + id);
}
function undo(id: number) {
    if (confirm("Remove only the people and links added in this transfer?"))
        router.post(url + "/undo/" + id);
}
</script>
<template>
    <Head title="Import and share" />
    <Link :href="base">← {{ tree.name }}</Link>
    <h1>Import &amp; share</h1>
    <nav>
        <button
            v-for="t in [preview ? 'Review' : 'Transfer', 'Sharing', 'History']"
            :class="{ plain: t !== tab }"
            @click="tab = t"
        >
            {{ t }}
        </button>
    </nav>
    <div v-for="error in page.props.errors" role="alert">{{ error }}</div>
    <template v-if="tab === 'Transfer'">
        <p>
            Transfer names, birth years and relationships. Personal stories,
            media and books stay in their original tree.
        </p>
        <div class="grid">
            <form @submit.prevent="upload.post(url + '/preview')">
                <h2>Import a file</h2>
                <label
                    >GEDCOM, CSV or Excel (.xlsx)<input
                        type="file"
                        required
                        accept=".ged,.gedcom,.xlsx,.csv"
                        @change="
                            upload.file =
                                ($event.target as HTMLInputElement)
                                    .files?.[0] ?? null
                        "
                /></label>
                <div>
                    Up to 2 MB, 300 people and 900 links. Use semicolons between
                    multiple IDs.
                </div>
                <a href="/family-template.csv" download
                    >Download CSV template</a
                >
                <button :disabled="upload.processing || !upload.file">
                    Preview import
                </button>
            </form>
            <form @submit.prevent="merge.post(url + '/preview')">
                <h2>Merge trees</h2>
                <template v-if="others.length">
                    <label
                        >Copy from<select v-model="merge.source" required>
                            <option value="">Choose another tree</option>
                            <option v-for="t in others" :value="t.id">
                                {{ t.name }} · #{{ t.id }}
                            </option>
                        </select></label
                    >
                    <div>
                        Review possible matches before adding people to
                        {{ tree.name }}. The original tree stays intact.
                    </div>
                    <button :disabled="merge.processing">Preview merge</button>
                </template>
                <div v-else>Create another tree to merge members here.</div>
            </form>
        </div>
        <div class="card">
            <h2>Export GEDCOM</h2>
            <div>
                Includes all members, birth years and family links. Store this
                file privately.
            </div>
            <a :href="url + '/export'" download>Download .ged file</a>
        </div>
    </template>
    <form
        v-if="tab === 'Review' && preview"
        @submit.prevent="apply.post(url + '/apply')"
    >
        <h2>{{ preview.operation }} · Review</h2>
        <div>
            {{ preview.people.length }} people ·
            {{ preview.links.length }} proposed links. Review within 15 minutes.
            Existing profiles keep their details. Matching is based on names.
        </div>
        <article v-for="(p, i) in preview.people" :key="p.key">
            <div>
                <strong>{{ p.name }}</strong> ·
                {{ p.birth_year || "Unknown year" }} · {{ p.key }}
                <div v-if="p.repeated || p.matches.length">
                    <small>Possible duplicate</small>
                    {{ p.repeated ? "Repeated name in source" : "" }}
                </div>
            </div>
            <select
                required
                :aria-label="'Action for ' + p.key"
                v-model="apply.choices[i]"
            >
                <option disabled value="">Choose action</option>
                <option value="new">Create new person</option>
                <option v-for="row in p.earlier" :value="'row:' + row">
                    Use earlier ID {{ preview.people[row].key }} ·
                    {{ preview.people[row].birth_year || "No year" }}
                </option>
                <option v-for="id in p.matches" :value="String(id)">
                    Use {{ name(id) }}
                </option>
            </select>
        </article>
        <details v-if="preview.links.length">
            <summary>Review relationships</summary>
            <div v-for="[kind, a, b] in preview.links">
                {{ sourceName(a) }} ({{ a }}) is {{ kind }} of
                {{ sourceName(b) }} ({{ b }})
            </div>
        </details>
        <nav>
            <button :disabled="apply.processing">Confirm transfer</button
            ><button
                type="button"
                class="plain"
                @click="router.delete(url + '/preview')"
            >
                Discard preview
            </button>
        </nav>
    </form>
    <template v-if="tab === 'Sharing'">
        <form
            v-if="people.length"
            @submit.prevent="
                invite.post(base + '/invite', {
                    onSuccess: () => {
                        invite.reset();
                        query = '';
                    },
                })
            "
        >
            <h2>Invite a reader</h2>
            <div>
                The invitation appears in the verified account matching this
                email. No email is sent. Readers see the tree name, selected
                names and links between them. They cannot change the tree.
            </div>
            <div class="grid">
                <label
                    >Recipient email<input
                        v-model="invite.email"
                        type="email"
                        required /></label
                ><label
                    >Access in days<input
                        type="number"
                        min="1"
                        max="90"
                        required
                        v-model="invite.days"
                /></label>
            </div>
            <label>Find people<input v-model="query" type="search" /></label>
            <div class="members">
                <label v-for="p in visible" :key="p.id"
                    ><input
                        type="checkbox"
                        v-model="invite.people"
                        :value="p.id"
                    />
                    {{ name(p.id) }}</label
                >
            </div>
            <label
                ><input type="checkbox" v-model="invite.years" /> Also share
                birth years</label
            >
            <button :disabled="!invite.people.length || invite.processing">
                Invite reader · {{ invite.people.length }} selected
            </button>
        </form>
        <p v-else>Add members to your tree to share it.</p>
        <h2>Invitations</h2>
        <article v-for="s in shares" :key="s.id">
            <div>
                <strong>{{ s.email }}</strong>
                <div>
                    {{
                        Date.parse(s.expires_at.replace(" ", "T") + "Z") <=
                        Date.now()
                            ? "Expired"
                            : s.accepted_at
                              ? "Accepted"
                              : "Pending"
                    }}
                    · {{ s.expires_at }} UTC
                </div>
                <details>
                    <summary>
                        {{ s.people.length }} people ·
                        {{
                            s.years
                                ? "Birth years visible"
                                : "Birth years hidden"
                        }}
                    </summary>
                    <div v-for="id in s.people">{{ name(id) }}</div>
                </details>
            </div>
            <button @click="revoke(s.id)">Revoke</button>
        </article>
    </template>
    <template v-if="tab === 'History'">
        <h2>Transfer history</h2>
        <p>
            Undo the latest transfer while the tree is unchanged. Later edits
            can prevent recovery.
        </p>
        <p v-if="!changes.length">No transfers yet.</p>
        <article v-for="c in changes" :key="c.id">
            <div>
                <strong>{{ c.operation }}</strong> · {{ c.time }} UTC
                <div>
                    {{ c.people }} people and {{ c.links }} relationships added
                </div>
            </div>
            <button v-if="c.canUndo" @click="undo(c.id)">Undo transfer</button
            ><span v-if="c.undone">Undone</span>
        </article>
    </template>
</template>
<style scoped>
nav,
article {
    display: flex;
    gap: 16px;
    align-items: center;
    flex-wrap: wrap;
}
nav,
form,
.grid {
    margin-bottom: 22px;
}
.grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}
.grid form {
    margin: 0;
    align-content: start;
}
form > *,
.grid > * {
    min-width: 0;
}
select {
    padding: 12px;
    border-radius: 9px;
    max-width: 100%;
    color: inherit;
    background: white;
    border: 1px solid #b9c8bc;
    font-size: 16px;
}
label select {
    width: 100%;
    margin-top: 6px;
}
article select {
    width: min(100%, 340px);
}
input[type="checkbox"] {
    display: inline;
    width: auto;
}
.members {
    display: grid;
    gap: 8px;
    max-height: 260px;
    overflow: auto;
}
summary {
    cursor: pointer;
}
[role="alert"] {
    padding: 12px 0;
}
@media (max-width: 740px) {
    .grid {
        grid-template-columns: 100%;
    }
}
</style>
