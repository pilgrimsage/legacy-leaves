<script setup lang="ts">
import { Head, Link, useForm } from "@inertiajs/vue3";
const props = defineProps<{
    profile: { email: string; name: string; reminders: boolean };
    usage: {
        plan: string;
        trees: number;
        people: number;
        bytes: number;
        limits: { trees: number; people: number; storage_mb: number };
    };
    until: string | null;
    price: number | null;
    alerts: {
        id: number;
        message: string;
        read_at: string | null;
        created_at: string;
    }[];
    invoices: {
        data: {
            id: number;
            amount: number;
            paid_at: string;
            valid_until: string;
        }[];
        next_page_url: string | null;
        prev_page_url: string | null;
    };
}>();
const settings = useForm({
    name: props.profile.name,
    reminders: props.profile.reminders,
});
const payment = useForm({});
const money = (v: number) => "INR " + (v / 100).toFixed(2);
</script>
<template>
    <Head title="Account" />
    <Link href="/trees">← My family trees</Link>
    <h1>My account</h1>
    <section>
        <div>
            <small>Membership</small>
            <h2>{{ usage.plan === "family" ? "Family" : "Starter" }}</h2>
            <p v-if="until">Test access until {{ until }} UTC</p>
            <p v-else-if="usage.plan === 'family'">
                Managed by your administrator
            </p>
            <div
                class="meter"
                v-for="row in [
                    {
                        label: 'Trees',
                        used: usage.trees,
                        max: usage.limits.trees,
                    },
                    {
                        label: 'People',
                        used: usage.people,
                        max: usage.limits.people,
                    },
                    {
                        label: 'Storage (MiB)',
                        used: usage.bytes / 1048576,
                        max: usage.limits.storage_mb,
                    },
                ]"
            >
                <div>
                    {{ row.label }} · {{ Number(row.used.toFixed(2)) }} /
                    {{ row.max }}
                </div>
                <progress
                    :aria-label="row.label"
                    :max="row.max"
                    :value="row.used"
                />
            </div>
            <template v-if="price && (until || usage.plan === 'starter')">
                <p>
                    Razorpay test mode · {{ money(price) }} for 30 days. Renew
                    manually. No money will be collected.
                </p>
                <button
                    :disabled="payment.processing"
                    @click="payment.post('/account/checkout')"
                >
                    {{ until ? "Renew" : "Try" }} Family in test mode
                </button>
                <div role="alert" v-for="e in payment.errors">{{ e }}</div>
            </template>
            <p v-else-if="!price">Online payments are disabled.</p>
        </div>
        <form
            @submit.prevent="
                settings.post('/account', { preserveScroll: true })
            "
        >
            <h2>Profile</h2>
            <div>{{ profile.email }}</div>
            <label
                >Display name<input
                    v-model="settings.name"
                    required
                    maxlength="100"
            /></label>
            <label
                ><input type="checkbox" v-model="settings.reminders" /> Show
                renewal reminders in my account</label
            >
            <div role="alert" v-for="e in settings.errors">{{ e }}</div>
            <button :disabled="settings.processing">Save settings</button>
        </form>
    </section>
    <h2>Notifications</h2>
    <Link
        v-if="alerts.some((a) => !a.read_at)"
        href="/account/read"
        method="post"
        as="button"
        class="plain"
        preserve-scroll
        >Mark all as read</Link
    >
    <p v-if="!alerts.length">No notifications yet.</p>
    <article v-for="a in alerts" :key="a.id">
        <div><small v-if="!a.read_at">New · </small>{{ a.message }}</div>
        <time>{{ a.created_at }} UTC</time>
    </article>
    <h2>Test invoices</h2>
    <p v-if="!invoices.data.length">
        Completed test payments will appear here.
    </p>
    <article v-for="i in invoices.data" :key="i.id">
        <div>{{ i.paid_at }} UTC · {{ money(i.amount) }}</div>
        <a :href="'/account/invoices/' + i.id">Download LL-{{ i.id }} PDF</a>
    </article>
    <Link v-if="invoices.prev_page_url" :href="invoices.prev_page_url"
        >Newer invoices</Link
    >
    <Link v-if="invoices.next_page_url" :href="invoices.next_page_url"
        >Older invoices</Link
    >
</template>
<style scoped>
h2 {
    margin: 12px 0;
}
main > h2 {
    margin-top: 42px;
}
progress {
    width: 100%;
    accent-color: #225640;
    height: 12px;
}
.meter {
    margin: 14px 0;
}
input[type="checkbox"] {
    display: inline;
    width: auto;
}
article {
    flex-wrap: wrap;
}
time {
    font-size: 14px;
}
</style>
