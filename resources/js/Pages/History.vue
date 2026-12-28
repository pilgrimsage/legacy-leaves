<script setup lang="ts">
import { Head, Link, router, useForm } from "@inertiajs/vue3";
import { computed, ref, nextTick } from "vue";
type Attachment = { id: number; is_image: boolean };
type Entry = {
    id: number;
    kind: string;
    title: string;
    occurred: string | null;
    place: string | null;
    body: string | null;
    person_id: number | null;
    partner_id: number | null;
    in_book: boolean;
    files: Attachment[];
};
const props = defineProps<{
    tree: Family;
    personId: number | null;
    entries: Entry[];
}>();
const base = computed(() => "/trees/" + props.tree.id);
const history = computed(() => base.value + "/history");
const member = computed(() =>
    props.tree.people.find((p) => p.id === props.personId),
);
const relatives = computed(() =>
    props.tree.links
        .filter(
            (l) => l.source === props.personId || l.target === props.personId,
        )
        .map((l) => ({
            id: l.source === props.personId ? l.target : l.source,
            role:
                l.kind === "spouse"
                    ? "Spouse"
                    : l.source === props.personId
                      ? "Child"
                      : "Parent",
        })),
);
function name(id: number) {
    return props.tree.people.find((p) => p.id === id)?.name;
}
const kinds = ["birth", "marriage", "death", "history", "story"];
const tab = ref("Timeline");
const tabs = ["Timeline", "Stories", "Gallery", "Book"];
const active = ref<number | null>(null);
const showing = ref(false);
const emptyEntry = () => ({
    kind: "story",
    title: "",
    occurred: "",
    place: "",
    body: "",
    person_id: props.personId,
    partner_id: null as number | null,
    in_book: false,
    uploads: [] as File[],
});
const form = useForm(emptyEntry());
const items = computed(() =>
    props.entries.filter((e) =>
        tab.value === "Stories"
            ? e.kind === "story"
            : tab.value === "Book"
              ? e.in_book
              : tab.value === "Gallery"
                ? e.files.length
                : true,
    ),
);
const fileUrl = (e: Entry, f: Attachment) =>
    history.value + "/" + e.id + "/files/" + f.id;
async function start(e?: Entry) {
    showing.value = false;
    await nextTick();
    Object.assign(form, emptyEntry());
    form.clearErrors();
    active.value = e?.id ?? null;
    if (e)
        Object.assign(form, {
            kind: e.kind,
            title: e.title,
            occurred: e.occurred ?? "",
            place: e.place ?? "",
            body: e.body ?? "",
            person_id: e.person_id,
            partner_id: e.partner_id,
            in_book: e.in_book,
        });
    showing.value = true;
    await nextTick();
    document.querySelector("#entry")?.scrollIntoView({ block: "start" });
}
function save() {
    if (form.kind !== "marriage") form.partner_id = null;
    form.post(history.value + (active.value ? "/" + active.value : ""), {
        preserveScroll: true,
        onSuccess: () => {
            showing.value = false;
            tab.value = "Timeline";
        },
    });
}
function remove(e: Entry, f?: Attachment) {
    if (
        window.confirm(
            f
                ? "Delete this attachment?"
                : "Delete this entry and its attachments?",
        )
    )
        router.delete(history.value + "/" + e.id + (f ? "/" + f.id : ""), {
            preserveScroll: true,
            onSuccess: () => {
                showing.value = false;
            },
        });
}
function printBook() {
    window.print();
}
</script>
<template>
    <Head :title="member?.name ?? 'Family history'" />
    <nav class="crumb">
        <Link :href="base">← Family tree</Link
        ><Link v-if="member" :href="history">All family history</Link>
    </nav>
    <div class="heading">
        <img
            v-if="member?.photo"
            :src="base + '/people/' + member.id + '/photo'"
            alt=""
        />
        <div>
            <small>{{
                tab === "Book"
                    ? "Legacy book"
                    : member
                      ? "Life story"
                      : "Family history"
            }}</small>
            <h1>{{ member?.name ?? tree.name }}</h1>
            <div v-if="tab !== 'Book'">
                <div v-if="member?.birth_year">
                    Born {{ member.birth_year }}
                </div>
                <p>{{ member ? member.bio : tree.description }}</p>
                <nav v-if="member">
                    <Link
                        v-for="r in relatives"
                        :key="r.id"
                        :href="base + '/people/' + r.id"
                        >{{ r.role }} · {{ name(r.id) }}</Link
                    >
                </nav>
            </div>
        </div>
    </div>
    <nav class="toolbar">
        <Link v-if="!member" :href="base + '/book'">Book Studio</Link>
        <button
            v-for="t in tabs"
            :key="t"
            :class="{ plain: tab !== t }"
            @click="
                tab = t;
                showing = false;
            "
        >
            {{ t }}
        </button>
        <button
            v-if="tab === 'Book'"
            :disabled="!items.length"
            @click="printBook"
        >
            Print or save PDF
        </button>
        <button v-else class="add" @click="start()">+ Add entry</button>
    </nav>
    <form v-if="showing" id="entry" @submit.prevent="save">
        <h2>{{ active ? "Edit entry" : "New entry" }}</h2>
        <div class="fields">
            <label
                >Record type<select v-model="form.kind">
                    <option v-for="k in kinds" :value="k">
                        {{
                            k === "history"
                                ? "Historical event"
                                : k[0].toUpperCase() + k.slice(1)
                        }}
                    </option>
                </select></label
            >
            <label
                >Person<select
                    v-model="form.person_id"
                    :required="!['history', 'story'].includes(form.kind)"
                >
                    <option :value="null">
                        {{
                            ["story", "history"].includes(form.kind)
                                ? "Whole family"
                                : "Choose a person"
                        }}
                    </option>
                    <option v-for="p in tree.people" :value="p.id">
                        {{ p.name }} · #{{ p.id }}
                    </option>
                </select></label
            >
            <label v-if="form.kind === 'marriage'"
                >Spouse<select required v-model="form.partner_id">
                    <option :value="null">Choose spouse</option>
                    <option
                        v-for="p in tree.people"
                        :value="p.id"
                        :disabled="p.id === form.person_id"
                    >
                        {{ p.name }} · #{{ p.id }}
                    </option>
                </select></label
            >
            <label
                >Year or date<input
                    v-model="form.occurred"
                    placeholder="1965 or 1965-10-14"
                    maxlength="10"
                    :required="form.kind !== 'story'"
            /></label>
            <label>Place<input v-model="form.place" maxlength="220" /></label>
        </div>
        <label
            >Title<input required v-model="form.title" maxlength="160"
        /></label>
        <label
            >Details<textarea
                rows="5"
                v-model="form.body"
                :required="form.kind === 'story'"
                maxlength="12000"
            />
        </label>
        <label
            >Photos or PDF files · up to 5 per save, 5 MB each<input
                type="file"
                multiple
                accept="image/jpeg,image/png,image/webp,application/pdf"
                @change="
                    form.uploads = Array.from(
                        ($event.target as HTMLInputElement).files ?? [],
                    )
                "
        /></label>
        <label
            ><input type="checkbox" v-model="form.in_book" /> Include this entry
            and its photos in the legacy book</label
        >
        <div v-for="error in form.errors" role="alert">{{ error }}</div>
        <nav>
            <button :disabled="form.processing">Save entry</button
            ><button type="button" class="plain" @click="showing = false">
                Cancel
            </button>
        </nav>
    </form>
    <p v-if="!items.length">
        {{
            tab === "Book"
                ? "Edit a timeline entry and select Include in the legacy book to add it here."
                : tab === "Gallery"
                  ? "Attach photos or PDFs to an entry to see them here."
                  : "No entries yet. Add a family memory or a life event."
        }}
    </p>
    <div v-for="e in items" :key="e.id" class="record">
        <small
            >{{ e.occurred || "Undated" }} ·
            {{ e.kind === "history" ? "Historical event" : e.kind }}</small
        >
        <h2>{{ e.title }}</h2>
        <div class="who">
            <Link v-if="e.person_id" :href="base + '/people/' + e.person_id">{{
                name(e.person_id)
            }}</Link>
            <Link
                v-if="e.partner_id"
                :href="base + '/people/' + e.partner_id"
                >{{ name(e.partner_id) }}</Link
            >
            <span>{{ e.place }}</span>
        </div>
        <div class="prose" v-if="tab !== 'Gallery'">{{ e.body }}</div>
        <div v-if="e.files.length" class="photos">
            <div
                v-for="f in e.files.filter((f) => f.is_image || tab !== 'Book')"
                :key="f.id"
            >
                <a :href="fileUrl(e, f)" target="_blank" rel="noopener"
                    ><img
                        v-if="f.is_image"
                        :src="fileUrl(e, f)"
                        :alt="e.title"
                    /><span v-else>Download PDF #{{ f.id }}</span></a
                >
                <button
                    v-if="tab !== 'Book'"
                    class="plain"
                    @click="remove(e, f)"
                >
                    Remove file
                </button>
            </div>
        </div>
        <nav v-if="tab !== 'Book'">
            <button class="plain" @click="start(e)">Edit</button
            ><button class="plain" @click="remove(e)">Delete</button
            ><small v-if="e.in_book">In book</small>
        </nav>
    </div>
</template>
<style scoped>
nav,
.who,
.heading {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    align-items: center;
}
.heading {
    margin: 36px 0;
}
.heading img {
    width: 110px;
    height: 110px;
    object-fit: cover;
    border-radius: 50%;
}
.heading h1 {
    margin: 8px 0;
}
.toolbar {
    margin-bottom: 30px;
}
.add {
    margin-left: auto;
}
.fields,
.photos {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(205px, 100%), 1fr));
    gap: 16px;
}
select {
    display: block;
    width: 100%;
    padding: 12px;
    border: 1px solid #bbc7be;
    border-radius: 8px;
    background: white;
    margin-top: 5px;
    font-size: 16px;
    color: inherit;
}
input[type="checkbox"] {
    display: inline;
    width: auto;
}
form > * {
    min-width: 0;
}
.record {
    border-left: 2px solid #bbcab8;
    padding: 0 0 36px 28px;
    position: relative;
}
.record:before {
    content: "";
    position: absolute;
    top: 5px;
    left: -7px;
    background: #bd763e;
    width: 12px;
    height: 12px;
    border-radius: 50%;
}
.record h2 {
    margin: 8px 0;
}
.prose,
.heading p {
    white-space: pre-wrap;
}
.prose {
    margin: 16px 0;
    max-width: 68ch;
    line-height: 1.8;
}
.photos img {
    width: 100%;
    height: 220px;
    object-fit: contain;
    border-radius: 12px;
    background: #ecebdd;
}
.photos button {
    display: block;
}
.record nav {
    margin-top: 16px;
}
form {
    margin-bottom: 32px;
}
@media print {
    :global(header),
    nav,
    form,
    button {
        display: none !important;
    }
    :global(main) {
        margin: 0;
        padding: 0;
    }
    :global(body) {
        min-height: 0;
        margin: 0;
        display: flow-root;
        background: white;
    }
    .record {
        border: 0;
        padding-left: 0;
    }
    .record:before {
        display: none;
    }
    a {
        text-decoration: none;
    }
    h2,
    .who,
    small {
        break-after: avoid;
    }
    .photos img {
        break-inside: avoid;
    }
}
</style>
