<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { api, query, can, date } from "../api";
import Icon from "../components/Icon.vue";
import { categoryIcon } from "../utils/categoryIcon";
import { openDraft } from "../stores/archiveDraft";
import State from "../components/State.vue";
import Pagination from "../components/Pagination.vue";
import Filters from "../components/Filters.vue";

const route = useRoute();
const router = useRouter();
const filters = ref({ ...route.query });
const data = ref(null);
const loading = ref(false);
const error = ref(null);
const expandedId = ref(null);
const compact = ref(false);
const categoryNames = ref({});
const categoryId = computed(() => Number(route.query.category_id));
const categoryView = computed(
    () => categoryId.value >= 1 && categoryId.value <= 6,
);
const categoryName = computed(() =>
    categoryView.value
        ? categoryNames.value[categoryId.value] ||
          data.value?.data?.[0]?.type?.category?.name ||
          "Kategori arsip"
        : "Semua arsip",
);
const categorySymbol = computed(() => categoryIcon(categoryName.value));
let requestId = 0;

async function load() {
    const id = ++requestId;
    filters.value = { ...route.query };
    expandedId.value = null;
    data.value = null;
    loading.value = true;
    error.value = null;
    try {
        const result = await api("/archives?" + query(route.query));
        if (id === requestId) data.value = result;
    } catch (e) {
        if (id === requestId) error.value = e;
    } finally {
        if (id === requestId) loading.value = false;
    }
}
function apply(nextFilters = filters.value) {
    const nextQuery = {
        ...Object.fromEntries(
            Object.entries(nextFilters).filter(
                ([, value]) => value !== "" && value != null,
            ),
        ),
        page: 1,
    };
    router.push({ path: "/arsip", query: nextQuery });
    if (query(nextQuery) === query(route.query)) load();
}
function page(n) {
    router.push({ path: "/arsip", query: { ...route.query, page: n } });
}
function sort() {
    filters.value.direction = filters.value.sort === "title" ? "asc" : "desc";
    apply();
}
function toggle(id) {
    expandedId.value = expandedId.value === id ? null : id;
}
function illuminate(event) {
    if (window.matchMedia?.("(prefers-reduced-motion: reduce)").matches) return;
    const row = event.currentTarget;
    const rect = row.getBoundingClientRect();
    row.style.setProperty("--pointer-x", `${event.clientX - rect.left}px`);
    row.style.setProperty("--pointer-y", `${event.clientY - rect.top}px`);
}
watch(() => route.query, load, { immediate: true });
onMounted(async () => {
    try {
        const lookups = await api("/lookups");
        categoryNames.value = Object.fromEntries(
            lookups.categories.map((category) => [category.id, category.name]),
        );
    } catch {
        // Hasil pencarian tetap dapat memberi nama klasifikasi saat lookup gagal.
    }
});
</script>

<template>
    <div class="page-actions">
        <RouterLink to="/arsip" class="btn"
            ><Icon name="folder" :size="16" />Semua kategori</RouterLink
        >
        <button
            v-if="can('archive.upload')"
            class="btn primary"
            @click="openDraft"
        >
            <Icon name="plus" />Tambah arsip
        </button>
    </div>

    <section
        class="panel archive-list archive-index"
        :class="[`archive-tone-${categoryId || 0}`, { 'is-compact': compact }]"
    >
        <div class="archive-index-hero">
            <div class="archive-index-emblem">
                <Icon :name="categorySymbol" :size="27" />
            </div>
            <div class="archive-index-heading">
                <h2>{{ categoryName }}</h2>
            </div>
            <div class="archive-index-total" aria-live="polite">
                <strong>{{
                    data?.total?.toLocaleString("id-ID") ?? "—"
                }}</strong>
                <span>arsip ditemukan</span>
            </div>
        </div>

        <div class="archive-index-controls">
            <Filters
                v-model="filters"
                variant="archive"
                :base-category="route.query.category_id"
                @apply="apply"
            />
            <div class="archive-index-toolbar">
                <div class="archive-index-tools">
                    <button
                        type="button"
                        class="archive-density"
                        :aria-pressed="compact"
                        @click="compact = !compact"
                    >
                        <Icon
                            :name="compact ? 'archive' : 'menu'"
                            :size="16"
                        />{{ compact ? "Nyaman" : "Padat" }}
                    </button>
                    <label class="sort-control"
                        >Urutkan
                        <select v-model="filters.sort" @change="sort">
                            <option value="">Terbaru</option>
                            <option value="created_at">Tanggal unggah</option>
                            <option value="title">Judul A–Z</option>
                            <option value="year">Tahun</option>
                            <option value="document_date">
                                Tanggal dokumen
                            </option>
                        </select>
                    </label>
                </div>
            </div>
        </div>

        <State
            :loading="loading"
            :error="error"
            :empty="data?.data.length === 0"
            @retry="load"
        />
        <template v-if="!loading && !error && data?.data.length">
            <div class="table-wrap archive-grid-wrap">
                <table class="archive-grid">
                    <thead>
                        <tr>
                            <th scope="col">Arsip / nomor dokumen</th>
                            <th scope="col">Jenis arsip</th>
                            <th scope="col">Tahun</th>
                            <th scope="col">Pengunggah</th>
                            <th scope="col">Diunggah</th>
                            <th scope="col">Ringkas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="(a, index) in data.data" :key="a.id">
                            <tr
                                class="archive-record"
                                :class="{ 'is-expanded': expandedId === a.id }"
                                :style="{
                                    '--row-delay': `${Math.min(index, 8) * 38}ms`,
                                }"
                                @pointermove="illuminate"
                            >
                                <td class="archive-record-name">
                                    <span class="archive-record-icon"
                                        ><Icon
                                            :name="
                                                categoryIcon(
                                                    a.type.category.name,
                                                )
                                            "
                                            :size="21"
                                    /></span>
                                    <span class="archive-record-copy">
                                        <RouterLink
                                            :to="'/arsip/' + a.id"
                                            class="archive-record-title"
                                            :aria-label="'Buka ' + a.title"
                                            >{{ a.title }}</RouterLink
                                        >
                                        <span class="archive-record-number">{{
                                            a.document_number ||
                                            "Tanpa nomor dokumen"
                                        }}</span>
                                    </span>
                                </td>
                                <td data-label="Jenis">
                                    <span class="archive-type">{{
                                        a.type.name
                                    }}</span
                                    ><small class="archive-category">{{
                                        a.type.category.name
                                    }}</small>
                                </td>
                                <td data-label="Tahun">
                                    <span class="archive-year">{{
                                        a.year
                                    }}</span>
                                </td>
                                <td data-label="Pengunggah">
                                    <span class="archive-uploader">{{
                                        a.uploader.name
                                    }}</span>
                                </td>
                                <td data-label="Diunggah">
                                    <time :datetime="a.created_at">{{
                                        date(a.created_at)
                                    }}</time>
                                </td>
                                <td class="archive-record-actions">
                                    <button
                                        type="button"
                                        class="archive-peek"
                                        :aria-label="`${expandedId === a.id ? 'Tutup' : 'Lihat'} ringkasan ${a.title}`"
                                        :aria-expanded="expandedId === a.id"
                                        @click="toggle(a.id)"
                                    >
                                        <Icon
                                            :name="
                                                expandedId === a.id
                                                    ? 'down'
                                                    : 'right'
                                            "
                                            :size="17"
                                        />
                                    </button>
                                </td>
                            </tr>
                            <tr
                                v-if="expandedId === a.id"
                                class="archive-expansion"
                            >
                                <td colspan="6">
                                    <div class="archive-expansion-inner">
                                        <div>
                                            <span
                                                class="archive-expansion-label"
                                                >Ringkasan arsip</span
                                            >
                                            <p>
                                                {{
                                                    a.description ||
                                                    "Belum ada deskripsi untuk arsip ini."
                                                }}
                                            </p>
                                        </div>
                                        <div class="archive-expansion-facts">
                                            <span
                                                ><Icon
                                                    name="calendar"
                                                    :size="15"
                                                />Tanggal dokumen:
                                                {{
                                                    date(a.document_date)
                                                }}</span
                                            ><span
                                                ><Icon
                                                    name="folder"
                                                    :size="15"
                                                />Unit:
                                                {{
                                                    a.unit ||
                                                    "Tidak dicantumkan"
                                                }}</span
                                            >
                                        </div>
                                        <RouterLink
                                            :to="'/arsip/' + a.id"
                                            class="archive-open"
                                            >Buka detail
                                            <Icon name="right" :size="16"
                                        /></RouterLink>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <Pagination :data="data" @page="page" />
        </template>
    </section>
</template>

<style scoped>
.archive-index {
    --archive-accent: var(--archive-tone-5);
    --archive-accent-soft: var(--archive-tone-10);
    --archive-ink: var(--archive-tone-2);
    padding: 0;
    overflow: visible;
    border: 1px solid var(--archive-tone-9);
    background: #fff;
    box-shadow: 0 18px 55px -42px color-mix(in srgb, var(--archive-tone-2) 54.1%, transparent);
}
.archive-tone-1 {
    --archive-accent: var(--archive-tone-4);
    --archive-accent-soft: var(--archive-tone-9);
}
.archive-tone-2 {
    --archive-accent: var(--archive-tone-5);
    --archive-accent-soft: var(--archive-tone-9);
}
.archive-tone-3 {
    --archive-accent: var(--archive-tone-4);
    --archive-accent-soft: #e6f2ff;
}
.archive-tone-4 {
    --archive-accent: #24598c;
    --archive-accent-soft: #edf5fe;
}
.archive-tone-5 {
    --archive-accent: var(--archive-tone-3);
    --archive-accent-soft: var(--archive-tone-9);
}
.archive-tone-6 {
    --archive-accent: #30577e;
    --archive-accent-soft: #eaf2fc;
}
.archive-index-hero {
    position: relative;
    display: flex;
    align-items: center;
    gap: 17px;
    min-height: 122px;
    padding: 24px 30px;
    overflow: hidden;
    isolation: isolate;
    color: white;
    background: linear-gradient(112deg, var(--archive-tone-2) 0%, var(--archive-tone-3) 65%, var(--archive-tone-3) 100%);
}
.archive-index-hero::before {
    content: "";
    position: absolute;
    inset: -100px -40px auto auto;
    width: 300px;
    height: 300px;
    border: 1px solid #ffffff25;
    border-radius: 50%;
    box-shadow:
        0 0 0 34px #ffffff0a,
        0 0 0 70px #ffffff08;
    pointer-events: none;
    z-index: -1;
}
.archive-index-hero::after {
    content: "";
    position: absolute;
    inset: auto 0 0;
    height: 2px;
    background: linear-gradient(
        90deg,
        var(--archive-accent),
        #ffffffa8,
        transparent
    );
}
.archive-index-emblem {
    display: grid;
    place-items: center;
    flex: none;
    width: 59px;
    height: 59px;
    border: 1px solid #ffffff3a;
    border-radius: 18px;
    background: #ffffff1d;
    box-shadow: inset 0 1px #ffffff3b;
}
.archive-index-heading {
    min-width: 0;
    flex: 1;
}
.archive-index-kicker {
    margin: 0 0 4px;
    color: var(--archive-tone-8);
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 0.17em;
    text-transform: uppercase;
}
.archive-index-heading h2 {
    margin: 0;
    color: white;
    font-size: clamp(19px, 2vw, 27px);
    letter-spacing: -0.035em;
    line-height: 1.2;
}
.archive-index-total {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    flex: none;
    min-width: 120px;
    padding-left: 20px;
    border-left: 1px solid #ffffff35;
}
.archive-index-total strong {
    font-size: 29px;
    line-height: 1;
    font-variant-numeric: tabular-nums;
}
.archive-index-total span {
    margin-top: 6px;
    color: var(--archive-tone-9);
    font-size: 11px;
}
.archive-index-controls {
    padding: 0 26px;
}
.archive-index :deep(.filters) {
    padding: 17px 0 13px;
}
.archive-index-toolbar {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 12px;
    min-height: 55px;
    border-top: 1px solid var(--archive-tone-9);
}
.archive-index-tools {
    display: flex;
    align-items: center;
    gap: 16px;
}
.archive-density {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 10px;
    border: 1px solid transparent;
    border-radius: 8px;
    background: transparent;
    color: var(--archive-tone-4);
    font: inherit;
    font-size: 12px;
    cursor: pointer;
}
.archive-density:hover,
.archive-density[aria-pressed="true"] {
    border-color: var(--archive-tone-9);
    background: var(--archive-tone-10);
    color: var(--archive-tone-3);
}
.archive-index :deep(.sort-control) {
    color: var(--archive-tone-3);
    font-size: 12px;
}
.archive-index :deep(.sort-control select) {
    min-height: 36px;
    border-color: var(--archive-tone-9);
    border-radius: 8px;
    color: var(--archive-tone-2);
}
.archive-grid-wrap {
    margin: 0 26px;
    overflow: visible;
    border: 1px solid var(--archive-tone-9);
    border-radius: 14px;
    background: #fff;
}
.plus-shell .archive-index .archive-grid-wrap {
    overflow: visible;
}
.archive-index .archive-grid {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    table-layout: fixed;
    min-width: 830px;
}
.archive-index .archive-grid th {
    position: sticky;
    top: 70px;
    z-index: 10;
    padding: 12px 15px;
    border: 0;
    background: var(--archive-tone-10);
    color: var(--archive-tone-3);
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 0.09em;
    text-align: center;
    text-transform: uppercase;
    box-shadow: 0 1px 0 var(--archive-tone-9);
}
.archive-index .archive-grid th:not(:last-child) {
    border-right: 1px solid var(--archive-tone-9);
}
.archive-index .archive-grid th:first-child {
    width: 36%;
    padding-left: 20px;
}
.archive-index .archive-grid th:nth-child(2) {
    width: 19%;
}
.archive-index .archive-grid th:nth-child(3) {
    width: 8%;
}
.archive-index .archive-grid th:nth-child(4) {
    width: 16%;
}
.archive-index .archive-grid th:nth-child(5) {
    width: 15%;
}
.archive-index .archive-grid th:last-child {
    width: 6%;
}
.plus-shell .archive-index .archive-grid thead th:last-child {
    position: sticky;
    top: 70px;
    right: auto;
    z-index: 10;
    background: var(--archive-tone-10);
    color: var(--archive-tone-3);
    text-align: center;
}
@media (min-width: 761px) and (max-width: 1279px) {
    .plus-shell .archive-index .archive-grid-wrap {
        max-height: calc(100dvh - 150px);
        overflow: auto;
    }
    .archive-index .archive-grid th,
    .plus-shell .archive-index .archive-grid thead th:last-child {
        top: 0;
    }
}
.archive-index .archive-grid tbody td {
    position: static;
    padding: 17px 15px;
    border: 0;
    border-bottom: 1px solid var(--archive-tone-9);
    background: #fff;
    color: var(--archive-tone-4);
    font-size: 12px;
    vertical-align: middle;
    box-shadow: none;
    transition:
        background-color 210ms ease,
        color 210ms ease;
}
.archive-index .archive-grid tbody tr.archive-record td:not(:last-child) {
    border-right: 1px solid var(--archive-tone-9);
}
.archive-index .archive-grid tbody td:first-child {
    padding-left: 20px;
    box-shadow: none;
}
.archive-index .archive-grid tbody td:last-child {
    border-left: 0;
}
.archive-index .archive-grid tbody tr.archive-record {
    position: relative;
    isolation: isolate;
}
.archive-index .archive-grid tbody tr.archive-record td {
    background-image: radial-gradient(
        300px circle at var(--pointer-x, -500px) var(--pointer-y, -500px),
        color-mix(in srgb, var(--archive-accent) 11%, white),
        transparent 90%
    );
}
.archive-index .archive-grid tbody tr.archive-record:hover td,
.archive-index .archive-grid tbody tr.archive-record:focus-within td,
.archive-index .archive-grid tbody tr.archive-record.is-expanded td {
    background-color: var(--archive-tone-10);
}
.archive-record-name {
    min-width: 0;
}
.archive-record-icon {
    display: inline-grid;
    place-items: center;
    vertical-align: middle;
    width: 42px;
    height: 42px;
    margin-right: 12px;
    border: 1px solid color-mix(in srgb, var(--archive-accent) 23%, white);
    border-radius: 12px;
    color: var(--archive-accent);
    background: var(--archive-accent-soft);
}
.archive-record-copy {
    display: inline-flex;
    flex-direction: column;
    vertical-align: middle;
    width: calc(100% - 60px);
    min-width: 0;
    gap: 4px;
}
.archive-record-title {
    color: var(--archive-tone-3);
    font-size: 13px;
    font-weight: 750;
    line-height: 1.45;
    text-decoration: none;
}
.archive-record-title:hover {
    color: var(--archive-tone-4);
    text-decoration: underline;
    text-underline-offset: 3px;
}
.archive-record-number {
    overflow: hidden;
    color: var(--archive-tone-3);
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.archive-type {
    display: inline-block;
    max-width: 100%;
    padding: 4px 9px;
    border-radius: 999px;
    background: var(--archive-accent-soft);
    color: var(--archive-accent);
    font-size: 11px;
    font-weight: 700;
    line-height: 1.25;
    overflow-wrap: anywhere;
}
.archive-category {
    display: block;
    margin-top: 5px;
    color: var(--archive-tone-3);
    font-size: 10px;
    line-height: 1.35;
}
.archive-year {
    color: var(--archive-tone-3);
    font-weight: 750;
    font-variant-numeric: tabular-nums;
}
.archive-uploader {
    color: var(--archive-tone-3);
    font-weight: 600;
}
.archive-record time {
    white-space: nowrap;
    color: var(--archive-tone-3);
    font-variant-numeric: tabular-nums;
}
.archive-record-actions {
    text-align: center;
}
.archive-peek {
    display: inline-grid;
    place-items: center;
    width: 32px;
    height: 32px;
    border: 1px solid var(--archive-tone-9);
    border-radius: 9px;
    background: white;
    color: var(--archive-tone-4);
    cursor: pointer;
    transition:
        background-color 180ms ease,
        transform 180ms ease,
        color 180ms ease;
}
.archive-peek:hover,
.archive-peek[aria-expanded="true"] {
    background: var(--archive-tone-3);
    color: #fff;
    transform: translateY(-2px);
}
.archive-expansion td {
    padding: 0 20px 20px !important;
    background: var(--archive-tone-10) !important;
}
.archive-expansion-inner {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(180px, 0.55fr) auto;
    align-items: center;
    gap: 20px;
    padding: 18px 20px;
    border: 1px solid var(--archive-tone-9);
    border-radius: 12px;
    background: white;
    box-shadow: 0 8px 24px -21px var(--archive-tone-2);
}
.archive-expansion-label {
    color: var(--archive-accent);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.12em;
    text-transform: uppercase;
}
.archive-expansion p {
    max-width: 65ch;
    margin: 5px 0 0;
    color: var(--archive-tone-4);
    font-size: 12px;
    line-height: 1.55;
}
.archive-expansion-facts {
    display: grid;
    gap: 7px;
    color: var(--archive-tone-3);
    font-size: 11px;
}
.archive-expansion-facts span {
    display: flex;
    align-items: center;
    gap: 6px;
}
.archive-open {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 10px 12px;
    border-radius: 8px;
    background: var(--archive-tone-3);
    color: white;
    font-size: 11px;
    font-weight: 750;
    text-decoration: none;
    white-space: nowrap;
}
.archive-open:hover {
    background: var(--archive-tone-4);
}
.archive-index :deep(.pagination) {
    margin: 0 26px;
    border-top: 0;
    padding: 16px 0 18px;
    color: var(--archive-tone-3);
    font-size: 11px;
}
.archive-index :deep(.pagination .icon-btn) {
    width: 33px;
    height: 33px;
    border-radius: 8px;
}
.archive-index :is(a, button, select):focus-visible {
    outline: 3px solid var(--archive-tone-7);
    outline-offset: 2px;
}
.is-compact .archive-grid tbody td {
    padding-top: 9px !important;
    padding-bottom: 9px !important;
}
.is-compact .archive-record-icon {
    width: 34px;
    height: 34px;
    border-radius: 9px;
}
.is-compact .archive-record-copy {
    width: calc(100% - 53px);
}
@media (max-width: 1100px) {
    .archive-expansion-inner {
        grid-template-columns: 1fr auto;
    }
    .archive-expansion-facts {
        grid-column: 1;
    }
    .archive-open {
        grid-column: 2;
        grid-row: 1 / 3;
    }
}
@media (max-width: 760px) {
    .archive-index-hero {
        flex-wrap: wrap;
        gap: 12px;
        padding: 20px;
    }
    .archive-index-emblem {
        width: 48px;
        height: 48px;
        border-radius: 14px;
    }
    .archive-index-heading {
        flex-basis: calc(100% - 65px);
    }
    .archive-index-heading > p:last-child {
        display: none;
    }
    .archive-index-total {
        flex-direction: row;
        align-items: baseline;
        gap: 6px;
        width: 100%;
        padding: 8px 0 0;
        border-left: 0;
        border-top: 1px solid #ffffff2d;
    }
    .archive-index-total strong {
        font-size: 22px;
    }
    .archive-index-controls {
        padding: 0 16px;
    }
    .archive-index-toolbar {
        padding: 8px 0;
    }
    .archive-index-tools {
        justify-content: space-between;
        width: 100%;
    }
    .archive-grid-wrap {
        margin: 0 12px;
        overflow: visible;
        border: 0;
        background: transparent;
    }
    .archive-index .archive-grid {
        display: block;
        min-width: 0;
    }
    .archive-index .archive-grid thead {
        display: none;
    }
    .archive-index .archive-grid tbody {
        display: grid;
        gap: 10px;
    }
    .archive-index .archive-grid tr.archive-record {
        display: grid;
        grid-template-columns: 1fr 1fr auto;
        gap: 10px 8px;
        padding: 15px;
        border: 1px solid var(--archive-tone-9);
        border-radius: 13px;
        background: white;
        box-shadow: 0 8px 21px -19px var(--archive-tone-2);
    }
    .archive-index .archive-grid tr.archive-record td {
        display: block;
        min-width: 0;
        padding: 0 !important;
        border: 0;
        background: transparent !important;
    }
    .archive-index .archive-grid tbody tr.archive-record td:not(:last-child) {
        border-right: 0;
    }
    .archive-index .archive-grid tr.archive-record td.archive-record-name {
        grid-column: 1 / -1;
        display: flex;
        align-items: center;
        padding-bottom: 12px !important;
        border-bottom: 1px solid var(--archive-tone-9);
    }
    .archive-record-icon {
        flex: none;
        margin-right: 10px;
    }
    .archive-record-copy {
        width: auto;
        flex: 1;
    }
    .archive-index .archive-grid tr.archive-record td:nth-child(2) {
        grid-column: 1 / -1;
    }
    .archive-category {
        display: none;
    }
    .archive-index .archive-grid tr.archive-record td:nth-child(3),
    .archive-index .archive-grid tr.archive-record td:nth-child(4),
    .archive-index .archive-grid tr.archive-record td:nth-child(5) {
        font-size: 11px;
    }
    .archive-index .archive-grid tr.archive-record td[data-label]::before {
        content: attr(data-label);
        display: block;
        margin-bottom: 2px;
        color: var(--archive-tone-6);
        font-size: 9px;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
    }
    .archive-index .archive-grid tr.archive-record td:nth-child(3) {
        grid-column: 1;
    }
    .archive-index .archive-grid tr.archive-record td:nth-child(4) {
        grid-column: 2;
    }
    .archive-index .archive-grid tr.archive-record td:nth-child(5) {
        grid-column: 1 / 3;
    }
    .archive-index .archive-grid tr.archive-record td.archive-record-actions {
        grid-column: 3;
        grid-row: 3 / 5;
        align-self: end;
    }
    .archive-index .archive-grid tr.archive-expansion {
        display: block;
        margin-top: -10px;
    }
    .archive-index .archive-grid tr.archive-expansion td {
        display: block;
        padding: 0 7px 10px !important;
        border: 0;
    }
    .archive-expansion-inner {
        display: block;
        padding: 14px;
    }
    .archive-expansion-facts {
        margin-top: 12px;
    }
    .archive-open {
        margin-top: 14px;
    }
    .archive-index :deep(.pagination) {
        margin: 0 16px;
    }
}
@media (prefers-reduced-motion: no-preference) {
    .archive-index .archive-grid tr.archive-record {
        animation: archive-arrive 410ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
        animation-delay: var(--row-delay);
    }
    .archive-expansion-inner {
        animation: archive-reveal 250ms cubic-bezier(0.2, 0.8, 0.2, 1) both;
    }
    @keyframes archive-arrive {
        from {
            opacity: 0;
            transform: translateY(9px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    @keyframes archive-reveal {
        from {
            opacity: 0;
            transform: translateY(-6px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
}
@media (prefers-reduced-motion: reduce) {
    .archive-index *,
    .archive-index *::before,
    .archive-index *::after {
        animation: none !important;
        transition: none !important;
    }
    .archive-peek:hover {
        transform: none;
    }
}
</style>
