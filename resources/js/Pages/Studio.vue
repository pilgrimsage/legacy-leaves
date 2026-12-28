<script setup lang="ts">
import { Head, Link, useForm, router } from "@inertiajs/vue3";
import { computed, ref } from "vue";
type Block = {
    type: "chapter" | "entry" | "bio" | "diagram";
    id?: number | null;
    text?: string | null;
};
type Book = {
    title: string;
    subtitle: string | null;
    theme: string;
    cover: number | null;
    blocks: Block[];
};
type Suggestion = { id: number; text: string };
const props = defineProps<{
    tree: { id: number; name: string };
    people: { id: number; name: string }[];
    entries: {
        id: number;
        title: string;
        occurred: string | null;
        files: { id: number; is_image: boolean }[];
    }[];
    draft: Book;
    remote: boolean;
    suggestion: Suggestion | null;
}>();
const base = "/trees/" + props.tree.id;
const url = base + "/book";
const book = useForm<Book>(props.draft);
const person = ref(props.people[0]?.id);
const entry = ref<number | null>(null);
const review = ref<Suggestion | null>(null);
const busy = ref(false),
    saved = ref(false);
const warning = ref("");
const drag = ref<number | null>(null);
const covers = computed(() =>
    props.entries.flatMap((e) =>
        e.files
            .filter((f) => f.is_image)
            .map((f) => ({
                id: f.id,
                label: e.title + " · #" + f.id,
                url: base + "/history/" + e.id + "/files/" + f.id,
            })),
    ),
);
const has = (type: string, id?: number) =>
    book.blocks.some((b) => b.type === type && b.id === id);
const available = computed(() =>
    props.entries.filter((e) => !has("entry", e.id)),
);
const personName = (id?: number | null) =>
    props.people.find((p) => p.id === id)?.name;
function move(from: number, to: number) {
    if (from === to || to < 0 || to >= book.blocks.length) return;
    const item = book.blocks.splice(from, 1)[0];
    book.blocks.splice(to, 0, item);
}
function add(block: Block) {
    book.blocks.push(block);
    entry.value = null;
}
function suggest() {
    busy.value = true;
    warning.value = "";
    review.value = null;
    router.post(
        url + "/biography/" + person.value,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                review.value = props.suggestion
                    ? { ...props.suggestion }
                    : null;
            },
            onError: (errors) => {
                warning.value = Object.values(errors)[0];
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}
function save() {
    saved.value = false;
    book.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            saved.value = true;
        },
    });
}
</script>
<template>
    <Head title="Book Studio" />
    <Link :href="base + '/history'">← Family history</Link>
    <h1>Book Studio</h1>
    <div class="actions">
        <button @click="save" :disabled="book.processing || busy || !!review">
            Save book
        </button>
        <span v-if="book.isDirty">Save to update your PDF</span>
        <template v-else>
            <span v-if="saved" role="status">Saved</span>
            <a :href="url + '/pdf?preview=1'" target="_blank" rel="noopener"
                >Preview PDF ↗</a
            >
            <a :href="url + '/pdf'" download>Download PDF</a>
        </template>
    </div>
    <div v-for="error in book.errors" role="alert">{{ error }}</div>
    <div class="studio">
        <aside>
            <div class="cover" :class="book.theme">
                <small>Legacy Leaves</small>
                <h2>{{ book.title }}</h2>
                <div>{{ book.subtitle }}</div>
                <img
                    v-if="book.cover"
                    :src="covers.find((c) => c.id === book.cover)?.url"
                    alt="Cover photograph"
                />
            </div>
            <label
                >Book title<input v-model="book.title" maxlength="120"
            /></label>
            <label
                >Subtitle<input v-model="book.subtitle" maxlength="240"
            /></label>
            <label
                >Template<select v-model="book.theme">
                    <option value="woodland">Woodland</option>
                    <option value="heritage">Heritage</option>
                    <option value="midnight">Midnight</option>
                </select></label
            >
            <label
                >Cover photo<select v-model="book.cover">
                    <option :value="null">Text only</option>
                    <option v-for="c in covers" :value="c.id">
                        {{ c.label }}
                    </option>
                </select></label
            >
            <div>Cover photos come from entries marked for the book.</div>
        </aside>
        <div>
            <h2>Contents</h2>
            <p>
                Drag items or use the arrows to reorder them. Removing an item
                here keeps the original in your archive.
            </p>
            <div
                v-for="(b, i) in book.blocks"
                :key="i"
                class="block"
                @dragover.prevent
                @drop.prevent="drag !== null && move(drag, i)"
            >
                <div class="actions">
                    <span
                        draggable="true"
                        class="handle"
                        @dragstart="drag = i"
                        @dragend="drag = null"
                        >⠿ {{ i + 1 }}</span
                    >
                    <strong>{{
                        b.type === "entry"
                            ? entries.find((e) => e.id === b.id)?.title
                            : b.type === "chapter"
                              ? "Chapter"
                              : (b.type === "bio"
                                    ? "Biography · "
                                    : "Family diagram · ") + personName(b.id)
                    }}</strong>
                    <button
                        class="plain"
                        aria-label="Move up"
                        :disabled="i === 0"
                        @click="move(i, i - 1)"
                    >
                        ↑
                    </button>
                    <button
                        class="plain"
                        aria-label="Move down"
                        :disabled="i === book.blocks.length - 1"
                        @click="move(i, i + 1)"
                    >
                        ↓
                    </button>
                    <button class="plain" @click="book.blocks.splice(i, 1)">
                        Remove
                    </button>
                </div>
                <input
                    v-if="b.type === 'chapter'"
                    v-model="b.text"
                    aria-label="Chapter title"
                    maxlength="120"
                />
                <textarea
                    rows="5"
                    v-if="b.type === 'bio'"
                    v-model="b.text"
                    aria-label="Biography"
                    maxlength="5000"
                />
            </div>
            <div class="panel">
                <button @click="add({ type: 'chapter', text: 'New chapter' })">
                    Add chapter
                </button>
                <template v-if="available.length">
                    <label
                        >Available entries<select v-model="entry">
                            <option :value="null">Select an entry</option>
                            <option v-for="e in available" :value="e.id">
                                {{ e.title }} · {{ e.occurred || "Undated" }}
                            </option>
                        </select></label
                    >
                    <button
                        :disabled="!entry"
                        @click="add({ type: 'entry', id: entry })"
                    >
                        Add entry
                    </button>
                </template>
                <div v-else>
                    {{
                        entries.length
                            ? "All eligible entries are included."
                            : "Mark entries for the book in Family history."
                    }}
                </div>
            </div>
            <div v-if="people.length" class="panel">
                <h2>Family portraits</h2>
                <label
                    >Member<select
                        v-model="person"
                        :disabled="busy || !!review"
                    >
                        <option v-for="p in people" :value="p.id">
                            {{ p.name }} · #{{ p.id }}
                        </option>
                    </select></label
                >
                <div>
                    A diagram includes the names of this member’s parents,
                    spouses and children, even if they have no book entries.
                </div>
                <button
                    :disabled="has('diagram', person)"
                    @click="add({ type: 'diagram', id: person })"
                >
                    Add family diagram
                </button>
                <template v-if="!has('bio', person)">
                    <div>
                        {{
                            remote
                                ? "Drafting sends this member’s name, birth year and profile biography to the configured AI provider."
                                : "Local draft uses the name, birth year and profile biography. No external service is enabled."
                        }}
                    </div>
                    <div v-if="warning" role="alert">{{ warning }}</div>
                    <div class="actions" v-if="!review">
                        <button @click="suggest" :disabled="busy">
                            {{ busy ? "Drafting…" : "Draft biography" }}
                        </button>
                        <button
                            class="plain"
                            :disabled="busy"
                            @click="add({ type: 'bio', id: person, text: '' })"
                        >
                            Write manually
                        </button>
                    </div>
                    <template v-else>
                        <label
                            >Review draft for {{ personName(review.id)
                            }}<textarea
                                rows="6"
                                maxlength="5000"
                                v-model="review.text"
                            />
                        </label>
                        <div class="actions">
                            <button
                                :disabled="!review.text.trim()"
                                @click="
                                    add({
                                        type: 'bio',
                                        id: review.id,
                                        text: review.text,
                                    });
                                    review = null;
                                "
                            >
                                Confirm biography
                            </button>
                            <button class="plain" @click="review = null">
                                Discard
                            </button>
                        </div>
                    </template>
                </template>
            </div>
            <button
                @click="save"
                :disabled="busy || book.processing || !!review"
            >
                Save changes
            </button>
            <span v-if="saved && !book.isDirty"> Saved</span>
            <div v-for="error in book.errors" role="alert">{{ error }}</div>
        </div>
    </div>
</template>
<style scoped>
.studio {
    display: grid;
    grid-template-columns: minmax(0, 34%) minmax(0, 1fr);
    gap: 6%;
    margin-top: 32px;
}
aside,
.panel {
    display: grid;
    align-content: start;
    gap: 14px;
}
aside > *,
.panel > * {
    min-width: 0;
}
.cover {
    background: #fffdf6;
    color: #215641;
    padding: 30px 15px;
    text-align: center;
    min-height: 310px;
    box-shadow: 0 10px 26px #223b2618;
    border-top: 7px solid currentColor;
}
.cover small,
.cover h2 {
    color: inherit;
}
.cover h2 {
    margin: 25px 0 12px;
}
.cover img {
    max-width: 100%;
    max-height: 190px;
    margin-top: 20px;
}
.heritage {
    background: #fff9ef;
    border: 4px double #8b4627;
    color: #8b4627;
}
.cover.midnight {
    background: #273856;
    color: white;
    text-align: left;
    padding: 24px;
}
.cover.midnight h2 {
    color: white;
}
.midnight,
.midnight h2 {
    color: #273856;
    font-family: system-ui;
}
select {
    display: block;
    width: 100%;
    padding: 12px;
    border-radius: 8px;
    background: white;
    border: 1px solid #bbc7be;
    font-size: 16px;
    margin-top: 6px;
}
.actions {
    display: flex;
    gap: 14px;
    align-items: center;
    flex-wrap: wrap;
}
.actions strong {
    flex: 1;
    min-width: 100px;
}
.handle {
    cursor: grab;
    padding: 6px;
}
.panel,
.block {
    border: 1px solid #d7dece;
    border-radius: 14px;
    background: #fffdf8;
    padding: 16px;
    margin-bottom: 12px;
}
.panel {
    margin: 20px 0;
    font-size: 14px;
}
@media (max-width: 740px) {
    .studio {
        grid-template-columns: 100%;
        gap: 30px;
    }
    .cover {
        min-height: 180px;
    }
}
</style>
