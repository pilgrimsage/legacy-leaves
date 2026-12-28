<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3";
import { ref } from "vue";
type Page<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};
type Account = {
    id: number;
    name: string;
    email: string;
    is_admin: boolean;
    suspended: boolean;
    plan: string;
    email_verified_at: string | null;
    bytes: number;
    trees: number;
    people: number;
};
type Event = {
    id: number;
    actor: number | null;
    action: string;
    subject: number | null;
    created_at: string;
};
const props = defineProps<{
    billing: {
        family: number;
        expiring: number;
        transactions: number;
        volume: number;
    };
    totals: {
        accounts: number;
        suspended: number;
        trees: number;
        bytes: number;
    };
    users: Page<Account>;
    events: Page<Event>;
    plans: Record<
        string,
        { trees: number; people: number; storage_mb: number }
    >;
    search: string;
}>();
const search = ref(props.search);
const busy = ref(false);
function update(user: Account, plan: string, suspended: boolean) {
    if (
        !confirm(
            "Update " +
                user.email +
                " to " +
                plan +
                " · " +
                (suspended ? "suspended" : "active") +
                "?",
        )
    )
        return;
    busy.value = true;
    router.post(
        "/admin/users/" + user.id,
        { plan, suspended },
        {
            preserveScroll: true,
            onFinish: () => {
                busy.value = false;
            },
        },
    );
}
function planChange(user: Account, e: EventTarget | null) {
    const select = e as HTMLSelectElement;
    const plan = select.value;
    select.value = user.plan;
    update(user, plan, user.suspended);
}
const size = (bytes: number) => (bytes / 1048576).toFixed(2) + " MB";
</script>
<template>
    <Head title="Administration" />
    <Link href="/trees">← My trees</Link>
    <h1>Administration</h1>
    <div class="stats">
        <div v-for="(value, key) in totals">
            <small>{{ key === "bytes" ? "Media" : key }}</small>
            <h2>{{ key === "bytes" ? size(value) : value }}</h2>
        </div>
    </div>
    <h2>Memberships</h2>
    <p>
        {{ billing.family }} Family accounts · {{ billing.expiring }} expiring
        within seven days
    </p>
    <div style="margin-bottom: 32px">
        Sandbox · {{ billing.transactions }} test payments · INR
        {{ (billing.volume / 100).toFixed(2) }} simulated
    </div>
    <h2>Accounts</h2>
    <form @submit.prevent="router.get('/admin', { search })">
        <input
            v-model="search"
            placeholder="Search names or emails"
            aria-label="Search accounts"
            maxlength="120"
        /><button>Search</button>
    </form>
    <div v-for="(plan, key) in plans" class="limits">
        <b>{{ key }}</b> · {{ plan.trees }} trees · {{ plan.people }} people ·
        {{ plan.storage_mb }} MB
    </div>
    <article v-for="user in users.data" :key="user.id">
        <div>
            <strong>#{{ user.id }} · {{ user.name }}</strong
            ><br />{{ user.email }} ·
            {{ user.email_verified_at ? "Verified" : "Unverified" }}<br />{{
                user.trees
            }}
            trees · {{ user.people }} people · {{ size(user.bytes) }}
        </div>
        <span v-if="user.is_admin">Administrator · {{ user.plan }}</span>
        <div class="buttons" v-else>
            <select
                :value="user.plan"
                :disabled="busy"
                :aria-label="'Plan for ' + user.email"
                @change="planChange(user, $event.target)"
            >
                <option v-for="(_, key) in plans" :value="key">
                    {{ key }}
                </option>
            </select>
            <button
                :disabled="busy"
                @click="update(user, user.plan, !user.suspended)"
            >
                {{ user.suspended ? "Reactivate" : "Suspend" }}
            </button>
        </div>
    </article>
    <p v-if="!users.data.length">No matching accounts.</p>
    <nav>
        <Link v-if="users.prev_page_url" :href="users.prev_page_url"
            >Previous accounts</Link
        ><Link v-if="users.next_page_url" :href="users.next_page_url"
            >Next accounts</Link
        >
    </nav>
    <h2>Audit log</h2>
    <article v-for="e in events.data" :key="e.id">
        <div>
            {{ e.created_at }} · {{ e.actor ? "User #" + e.actor : "System" }}
        </div>
        <strong>{{ e.action }} · #{{ e.subject }}</strong>
    </article>
    <nav>
        <Link v-if="events.prev_page_url" :href="events.prev_page_url"
            >Newer events</Link
        ><Link v-if="events.next_page_url" :href="events.next_page_url"
            >Older events</Link
        >
    </nav>
</template>
<style scoped>
.stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
    gap: 12px;
    margin-bottom: 36px;
}
.stats > div {
    padding: 18px;
    border: 1px solid #ced9cc;
    border-radius: 14px;
    background: #fffefa;
}
article,
nav,
.buttons,
form {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}
nav {
    margin: 22px 0;
}
form {
    padding: 12px;
    margin: 16px 0;
}
input {
    flex: 1;
    min-width: 140px;
    margin: 0;
}
select {
    padding: 12px;
    border-radius: 8px;
    background: white;
    color: inherit;
    font-size: 16px;
}
.limits {
    font-size: 14px;
    margin: 6px 0;
}
</style>
