<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3";
defineProps<{
    plans: Record<
        string,
        { trees: number; people: number; storage_mb: number }
    >;
    price: number | null;
}>();
</script>
<template>
    <Head title="Family trees and legacy books" />
    <section class="intro">
        <div>
            <small>Your private family archive</small>
            <h1>Give every name a story.</h1>
            <p>
                Build your family tree, collect photographs and memories, then
                turn the stories you choose into a book.
            </p>
            <div class="actions">
                <Link href="/register" class="start">Start a family tree</Link
                ><a href="#plans">Compare plans ↓</a>
            </div>
        </div>
        <div class="sample">
            <small>Sample family tree</small>
            <div class="row"><b>Leela</b><b>Dev</b></div>
            <div class="branch"></div>
            <div class="row"><b>Mira</b><b>Arun</b></div>
            <div class="line"></div>
            <div class="row"><b>Riya</b></div>
        </div>
    </section>
    <h2 id="plans">Choose your plan</h2>
    <section class="plans">
        <div class="card" v-for="(p, k) in plans" :key="k">
            <small>{{ k }}</small>
            <h2>
                {{
                    k === "starter"
                        ? "Free"
                        : price
                          ? "INR " + (price / 100).toFixed(2) + " / 30 days"
                          : "By request"
                }}
            </h2>
            <div>
                {{ p.trees }} trees · {{ p.people.toLocaleString() }} people ·
                {{ p.storage_mb }} MiB of media
            </div>
            <Link v-if="k === 'starter'" href="/register"
                >Create account →</Link
            >
            <span v-else>{{
                price
                    ? "Test pricing only · Manual renewal"
                    : "Ask your administrator for the Family plan."
            }}</span>
        </div>
    </section>
</template>
<style scoped>
.intro {
    align-items: center;
    margin-bottom: 74px;
}
.actions,
.row {
    display: flex;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
}
.start {
    background: #225640;
    color: white;
    padding: 14px 20px;
    border-radius: 9px;
    text-decoration: none;
    font-weight: 600;
}
.sample {
    background: #1d4939;
    padding: 38px 12px 46px;
    text-align: center;
    border-radius: 48% 48% 20px 20px;
    box-shadow: 0 12px 30px #1432241a;
}
.sample small {
    display: block;
    color: #f1cf96;
    margin: 16px auto 26px;
    font-size: 10px;
}
.row {
    justify-content: center;
    position: relative;
    gap: 10%;
    flex-wrap: nowrap;
}
.row b {
    background: #fff9ed;
    font: 21px Georgia;
    padding: 15px 0;
    border-radius: 12px;
    width: 34%;
    z-index: 1;
}
.row:first-of-type:before {
    content: "";
    position: absolute;
    width: 45%;
    height: 1px;
    background: #f1cf96;
}
.branch,
.line {
    height: 34px;
    width: 1px;
    background: #f1cf96;
    margin: auto;
}
.branch {
    margin-bottom: 18px;
    position: relative;
    margin-top: -24px;
    height: 56px;
}
.branch:after {
    content: "";
    position: absolute;
    top: 100%;
    left: 50%;
    transform: translateX(-50%);
    width: clamp(115px, 13vw, 165px);
    height: 18px;
    border: 1px solid #f1cf96;
    border-bottom: 0;
    border-radius: 8px 8px 0 0;
}
.line {
    margin-left: 28%;
}
.row:last-child {
    justify-content: flex-start;
    padding-left: 11%;
}
.row:last-child b {
    width: 38%;
    background: #efd3a5;
}
.plans {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
}
@media (max-width: 740px) {
    .intro {
        gap: 36px;
    }
    .sample {
        max-width: 390px;
        width: 100%;
        margin: auto;
    }
    .plans {
        grid-template-columns: 1fr;
        gap: 0;
    }
}
</style>
