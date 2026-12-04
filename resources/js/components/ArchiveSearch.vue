<script setup>
import { nextTick, ref, watch } from "vue";
import { useRouter } from "vue-router";
import { api, date } from "../api";
import Icon from "./Icon.vue";

const router = useRouter();
const open = ref(false);
const term = ref("");
const busy = ref(false);
const messages = ref([]);
const input = ref(null);
const scroller = ref(null);
let requestId = 0;

async function show() {
    open.value = true;
    await nextTick();
    input.value?.focus();
}
async function scrollDown() {
    await nextTick();
    if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight;
}
async function search() {
    const q = term.value.trim();
    if (q.length < 2 || busy.value) return;
    const id = ++requestId;
    messages.value.push({ role: "query", text: q });
    term.value = "";
    busy.value = true;
    await scrollDown();
    try {
        const data = await api("/archives/search?" + new URLSearchParams({ q }));
        if (id === requestId)
            messages.value.push({ role: "answer", results: data.results });
    } catch (error) {
        if (id === requestId)
            messages.value.push({ role: "answer", error: error.message });
    } finally {
        if (id === requestId) {
            busy.value = false;
            await scrollDown();
        }
    }
}
function clear() {
    requestId++;
    busy.value = false;
    messages.value = [];
    input.value?.focus();
}
function close() {
    open.value = false;
}
function openArchive(id) {
    close();
    router.push(`/arsip/${id}`);
}
watch(open, (value) => {
    if (!value) {
        requestId++;
        busy.value = false;
    }
});
</script>

<template>
    <button v-if="!open" type="button" class="telusur-trigger" @click="show">
        <Icon name="search" :size="18" /> Temu Kembali Arsip
    </button>
    <section v-else class="telusur-panel" aria-label="Temu Kembali Arsip" @keydown.esc="close">
        <header class="telusur-header">
            <strong>Temu Kembali Arsip</strong>
            <button v-if="messages.length" type="button" aria-label="Bersihkan pencarian" @click="clear"><Icon name="trash" :size="17" /></button>
            <button type="button" aria-label="Tutup Temu Kembali Arsip" @click="close"><Icon name="close" :size="18" /></button>
        </header>
        <div ref="scroller" class="telusur-content" aria-live="polite">
            <p v-if="!messages.length" class="telusur-hint">Cari berdasarkan judul, nomor dokumen, atau kata kunci.</p>
            <template v-for="(message, index) in messages" :key="index">
                <p v-if="message.role === 'query'" class="telusur-query">{{ message.text }}</p>
                <div v-else class="telusur-answer">
                    <p v-if="message.error" role="alert">{{ message.error }}</p>
                    <p v-else-if="!message.results.length">Tidak ditemukan.</p>
                    <p v-else-if="message.results.length > 1">{{ message.results.length }} arsip ditemukan{{ message.results.length === 10 ? ' (10 terbaru ditampilkan)' : '' }}.</p>
                    <button v-for="archive in message.results" :key="archive.id" type="button" class="telusur-card" @click="openArchive(archive.id)">
                        <span class="telusur-card-top"><strong>{{ archive.title }}</strong><Icon name="right" :size="16" /></span>
                        <span class="telusur-number">{{ archive.document_number || 'Tanpa nomor dokumen' }}</span>
                        <span class="telusur-meta">{{ archive.category }} · {{ archive.type }} · {{ archive.year }}</span>
                        <span class="telusur-meta">{{ archive.unit || archive.uploader }}<template v-if="archive.document_date"> · {{ date(archive.document_date) }}</template></span>
                    </button>
                </div>
            </template>
            <p v-if="busy" class="telusur-loading" role="status">Mencari arsip…</p>
        </div>
        <form class="telusur-form" @submit.prevent="search">
            <input ref="input" v-model="term" type="search" maxlength="200" placeholder="Judul, nomor, unit, rincian arsip…" aria-label="Kata pencarian arsip" />
            <button type="submit" :disabled="busy || term.trim().length < 2" aria-label="Cari arsip"><Icon name="search" :size="18" /></button>
        </form>
    </section>
</template>

<style scoped>
.telusur-trigger,.telusur-panel{position:fixed;right:24px;bottom:24px;z-index:60;font:inherit}
.telusur-trigger{display:flex;align-items:center;gap:8px;border:0;border-radius:999px;padding:12px 18px;background:var(--archive-tone-2);color:white;box-shadow:0 14px 30px -14px color-mix(in srgb, var(--archive-tone-1) 80.0%, transparent);cursor:pointer;font-weight:650}
.telusur-trigger:hover{background:var(--archive-tone-4)}
.telusur-panel{display:flex;flex-direction:column;width:min(420px,calc(100vw - 24px));height:min(620px,calc(100dvh - 48px));overflow:hidden;border:1px solid var(--archive-tone-9);border-radius:16px;background:white;box-shadow:0 26px 60px -28px var(--archive-tone-1)}
.telusur-header{display:flex;align-items:center;gap:8px;padding:13px 14px;background:linear-gradient(120deg,var(--archive-tone-2),var(--archive-tone-3));color:white}
.telusur-header strong{flex:1;font-size:14px}
.telusur-header button{display:grid;place-items:center;width:32px;height:32px;border:0;border-radius:8px;background:#ffffff1c;color:white;cursor:pointer}
.telusur-header button:hover{background:#ffffff33}
.telusur-content{flex:1;overflow:auto;padding:14px;background:var(--archive-tone-10)}
.telusur-hint,.telusur-answer>p{margin:0 0 9px;color:var(--archive-tone-3);font-size:13px;line-height:1.6}
.telusur-query{max-width:82%;margin:0 0 10px auto;padding:8px 13px;border-radius:14px 14px 4px 14px;background:var(--archive-tone-4);color:white;font-size:13px;overflow-wrap:anywhere}
.telusur-answer{margin-bottom:14px}
.telusur-card{display:block;width:100%;margin-bottom:8px;padding:11px 12px;text-align:left;border:1px solid var(--archive-tone-9);border-radius:12px;background:white;cursor:pointer;color:var(--archive-tone-2)}
.telusur-card:hover,.telusur-card:focus-visible{border-color:var(--archive-tone-7);box-shadow:0 2px 10px color-mix(in srgb, var(--archive-tone-2) 11.0%, transparent)}
.telusur-card span{display:block;overflow-wrap:anywhere}
.telusur-card .telusur-card-top{display:flex;align-items:start;justify-content:space-between;gap:8px;font-size:13px}
.telusur-number,.telusur-meta{margin-top:5px;color:var(--archive-tone-3);font-size:12px;line-height:1.45}
.telusur-loading{margin:0;color:var(--archive-tone-3);font-size:13px}
.telusur-form{display:flex;gap:8px;padding:11px 12px;border-top:1px solid var(--archive-tone-9)}
.telusur-form input{flex:1;min-width:0;padding:9px 12px;border:1px solid var(--archive-tone-8);border-radius:10px;font:inherit;font-size:13px}
.telusur-form button{display:grid;place-items:center;width:40px;border:0;border-radius:10px;background:var(--archive-tone-4);color:white;cursor:pointer}
.telusur-form button:disabled{opacity:.5;cursor:default}
.telusur-panel :is(input,button):focus-visible,.telusur-trigger:focus-visible{outline:3px solid var(--archive-tone-8);outline-offset:2px}
@media(max-width:560px){.telusur-trigger,.telusur-panel{right:12px;bottom:12px}.telusur-panel{height:min(620px,calc(100dvh - 24px))}}
</style>
