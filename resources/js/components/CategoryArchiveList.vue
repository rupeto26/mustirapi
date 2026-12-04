<script setup>
import { ref, watch } from "vue";
import { api, query, date } from "../api";
import Icon from "./Icon.vue";
import State from "./State.vue";
import Pagination from "./Pagination.vue";

const props = defineProps({
    category: { type: Object, required: true },
    type: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    perPage: { type: Number, default: 15 },
});
const SORTS = {
    "": { sort: "created_at", direction: "desc" },
    title: { sort: "title", direction: "asc" },
    year: { sort: "year", direction: "desc" },
    document_date: { sort: "document_date", direction: "desc" },
};

const panel = ref(null),
    archives = ref([]),
    listLoading = ref(false),
    listError = ref(null),
    listPage = ref(null),
    page = ref(1),
    sortKey = ref("");
let requestId = 0;

const reduced = () =>
    typeof window !== "undefined" &&
    window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;

async function loadArchives() {
    const ticket = ++requestId;
    // Kategori terkunci: jangan minta datanya sama sekali.
    if (props.category.visible === false) {
        archives.value = [];
        listPage.value = null;
        listLoading.value = false;
        listError.value = null;

        return;
    }
    listLoading.value = true;
    listError.value = null;
    try {
        const d = await api(
            "/archives?" +
                query({
                    ...props.filters,
                    ...SORTS[sortKey.value],
                    category_id: props.category.id,
                    type_id: props.type.id,
                    per_page: props.perPage,
                    page: page.value,
                }),
        );
        if (ticket !== requestId) return;
        archives.value = d.data;
        listPage.value = d;
    } catch (e) {
        if (ticket !== requestId) return;
        listError.value = e;
    } finally {
        if (ticket === requestId) listLoading.value = false;
    }
}

function goToPage(n) {
    page.value = n;
    loadArchives();
    panel.value?.scrollIntoView({
        behavior: reduced() ? "instant" : "smooth",
        block: "start",
    });
}

function changeSort() {
    page.value = 1;
    loadArchives();
}

watch(
    () => [props.category.id, props.category.visible, props.type.id, props.filters],
    () => {
        page.value = 1;
        loadArchives();
    },
    { deep: true, immediate: true },
);

defineExpose({ focus: () => panel.value?.focus({ preventScroll: true }) });
</script>

<template>
    <section
        id="category-panel"
        ref="panel"
        tabindex="-1"
        class="category-panel"
        :aria-label="'Arsip jenis ' + type.name"
    >
        <header class="panel-head">
            <div>
                <h2>{{ type.name }}</h2>
                <small v-if="listPage" class="panel-count"
                    >{{ listPage.total.toLocaleString("id-ID") }} arsip</small
                >
            </div>
            <label v-if="category.visible !== false" class="panel-sort"
                ><span>Urutkan</span
                ><select v-model="sortKey" @change="changeSort">
                    <option value="">Terbaru</option>
                    <option value="title">Judul A–Z</option>
                    <option value="year">Tahun</option>
                    <option value="document_date">Tanggal dokumen</option>
                </select></label
            >
            <span v-else class="panel-locked"
                ><Icon name="lock" :size="14" />Akses terbatas</span
            >
        </header>
        <p v-if="category.visible === false" class="panel-note">
            Anda tidak memiliki akses ke kategori ini.
        </p>
        <div v-else-if="listLoading" class="panel-skeleton" role="status">
            <span v-for="n in 5" :key="n"></span>
            <span class="visually-hidden">Memuat arsip…</span>
        </div>
        <State
            v-else-if="listError || !archives.length"
            :error="listError"
            :empty="!archives.length"
            @retry="loadArchives()"
        />
        <template v-else>
            <ul class="panel-list">
                <li
                    v-for="(a, index) in archives"
                    :key="a.id"
                    :style="{
                        '--row-delay': `${Math.min(index, 6) * 35}ms`,
                    }"
                >
                    <RouterLink
                        :to="'/arsip/' + a.id"
                        v-parallax
                        :aria-label="'Buka ' + a.title"
                    >
                        <span class="row-icon"><Icon name="file" /></span>
                        <span class="row-text">
                            <strong>{{ a.title }}</strong>
                            <small
                                >{{ a.document_number || "Tanpa nomor" }} ·
                                {{ a.type?.name }}</small
                            >
                        </span>
                        <span class="row-meta">
                            <span>{{ a.uploader?.name }}</span>
                            <small>{{ date(a.created_at) }}</small>
                        </span>
                        <Icon name="right" :size="16" />
                    </RouterLink>
                </li>
            </ul>
            <Pagination
                v-if="listPage && listPage.last_page > 1"
                :data="listPage"
                @page="goToPage"
            />
        </template>
    </section>
</template>

<style scoped>
.panel-locked {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 12px;
    color: var(--archive-tone-6);
}
.category-panel {
    border: 1px solid var(--border);
    border-radius: 8px;
    background: #fff;
    padding: 6px 0 4px;
    min-height: 132px;
}
.category-panel:focus-visible {
    outline: 3px solid #53a389;
    outline-offset: 3px;
}
.panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 18px;
    border-bottom: 1px solid var(--border);
}
.panel-head h2 {
    font-size: 15px;
}
.panel-head > div {
    display: grid;
    gap: 2px;
}
.panel-count {
    font-size: 11.5px;
    color: var(--archive-tone-6);
}
.panel-sort {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 12px;
    color: var(--archive-tone-3);
}
.panel-sort select {
    min-height: 44px;
    padding: 5px 10px;
    font-size: 12px;
}
.row-meta {
    display: grid;
    justify-items: end;
    flex-shrink: 0;
    font-size: 12px;
    color: var(--archive-tone-3);
}
.row-meta small {
    font-size: 11px;
    color: var(--archive-tone-6);
}
.category-panel :deep(.pagination) {
    padding: 14px 18px;
    border-top: 1px solid var(--archive-tone-9);
    background: linear-gradient(110deg, var(--archive-tone-10), var(--archive-tone-10));
}
@media (prefers-reduced-motion: no-preference) {
    .panel-list li {
        animation: panel-row-in 320ms cubic-bezier(0.16, 1, 0.3, 1) both;
        animation-delay: var(--row-delay, 0ms);
    }
}
@keyframes panel-row-in {
    from {
        opacity: 0;
        transform: translateY(6px);
    }
    to {
        opacity: 1;
        transform: none;
    }
}
@media (max-width: 640px) {
    .row-meta {
        display: none;
    }
}
.panel-list {
    list-style: none;
    margin: 0;
    padding: 0;
}
.panel-list a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 11px 18px;
    border-bottom: 1px solid var(--archive-tone-10);
    color: inherit;
    transition: background 160ms ease;
}
.panel-list li:last-child a {
    border-bottom: 0;
}
.panel-list a:hover {
    background: var(--archive-tone-10);
}
.row-icon {
    display: grid;
    place-items: center;
    width: 32px;
    height: 36px;
    border-radius: 6px;
    background: var(--archive-tone-10);
    color: var(--archive-tone-4);
    flex-shrink: 0;
    transform: translate(
        calc(var(--surface-x, 0px) * 0.6),
        calc(var(--surface-y, 0px) * 0.6)
    );
    transition: transform 200ms ease-out;
}
.row-text {
    display: grid;
    min-width: 0;
    flex: 1;
}
.row-text strong {
    font-size: 13px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.row-text small {
    font-size: 11px;
    color: var(--archive-tone-6);
}
.panel-list svg {
    color: var(--archive-tone-6);
    flex-shrink: 0;
}
.panel-note {
    padding: 18px;
    font-size: 12px;
    color: var(--archive-tone-6);
}
.link-button {
    color: var(--archive-tone-4);
    font-weight: 600;
    text-decoration: underline;
}
.panel-skeleton {
    display: grid;
    gap: 10px;
    padding: 16px 18px;
}
.panel-skeleton span {
    height: 34px;
    border-radius: 6px;
    background: linear-gradient(90deg, var(--archive-tone-10), var(--archive-tone-9), var(--archive-tone-10));
    background-size: 200% 100%;
    animation: panel-shimmer 1200ms linear infinite;
}
@keyframes panel-shimmer {
    to {
        background-position: -200% 0;
    }
}
@media (prefers-reduced-motion: reduce) {
    .row-icon {
        transform: none;
        transition: none;
    }
    .panel-skeleton span {
        animation: none;
    }
}
</style>
