<script setup>
import { ref, computed, onMounted } from "vue";
import { useRouter } from "vue-router";
import { api, query, can, date } from "../api";
import { Activity, BarChart3, CalendarDays, ChartNoAxesCombined, Clock3, FolderPlus, LayoutDashboard, Search, UsersRound, Zap } from "lucide-vue-next";
import Icon from "../components/Icon.vue";
import { openDraft } from "../stores/archiveDraft";
import State from "../components/State.vue";
import Filters from "../components/Filters.vue";
import MechanicalTransition from "../components/MechanicalTransition.vue";
import StatTile from "../components/charts/StatTile.vue";
import ColumnChart from "../components/charts/ColumnChart.vue";
import BarList from "../components/charts/BarList.vue";
import StackBar from "../components/charts/StackBar.vue";
import Heatmap from "../components/charts/Heatmap.vue";
import { formatNumber } from "../components/charts/scale";

const router = useRouter(),
    data = ref(null),
    loading = ref(true),
    refreshing = ref(false),
    error = ref(null),
    filters = ref({}),
    appliedFilters = ref({});
const view = ref("ringkasan");
const TABS = [
    { id: "ringkasan", label: "Ringkasan", icon: LayoutDashboard },
    { id: "tren", label: "Tren arsip", icon: ChartNoAxesCombined },
    { id: "aktivitas", label: "Kontribusi & aktivitas", icon: UsersRound },
];
const filterOpen = ref(false);
const filterCount = computed(
    () =>
        Object.values(appliedFilters.value).filter(
            (value) => value !== "" && value != null,
        ).length,
);

const MONTHS = [
    "Jan",
    "Feb",
    "Mar",
    "Apr",
    "Mei",
    "Jun",
    "Jul",
    "Agu",
    "Sep",
    "Okt",
    "Nov",
    "Des",
];
const MONTHS_LONG = [
    "Januari",
    "Februari",
    "Maret",
    "April",
    "Mei",
    "Juni",
    "Juli",
    "Agustus",
    "September",
    "Oktober",
    "November",
    "Desember",
];
const ACTIONS = {
    "archive.view": "Dilihat",
    "archive.preview": "Pratinjau berkas",
    "archive.download": "Diunduh",
    "archive.upload": "Diunggah",
    "archive.edit": "Diubah",
    "archive.delete": "Dihapus",
};

const monthlyPoints = computed(() =>
    (data.value?.monthly || []).map((m) => ({
        key: m.month,
        label: MONTHS[m.month - 1],
        long: `${MONTHS_LONG[m.month - 1]} ${data.value.year}`,
        value: m.count,
    })),
);
const currentMonthIndex = computed(() =>
    data.value?.year === new Date().getFullYear() ? new Date().getMonth() : -1,
);
const yearPoints = computed(() =>
    (data.value?.years || []).map((y) => ({
        key: y.year,
        label: String(y.year),
        value: y.total,
    })),
);
const categoryItems = computed(() =>
    (data.value?.categories || []).map((c) => ({
        key: c.id,
        label: c.name,
        value: c.count,
        locked: c.visible === false,
    })),
);
const formatItems = computed(() =>
    (data.value?.formats || []).map((f) => ({
        key: f.extension,
        label: f.extension,
        value: f.total,
    })),
);
const contributorItems = computed(() =>
    (data.value?.contributors || []).map((u) => ({
        key: u.id,
        label: u.name,
        value: u.total,
    })),
);
const actionItems = computed(() =>
    (data.value?.actions || []).map((a) => ({
        key: a.action,
        label: ACTIONS[a.action] || a.action,
        value: a.total,
    })),
);

async function load() {
    // Muat pertama memakai layar muat; muat ulang mempertahankan grafik lama.
    if (data.value) refreshing.value = true;
    else loading.value = true;
    error.value = null;
    try {
        const requestedFilters = { ...filters.value };
        data.value = await api("/dashboard?" + query(requestedFilters));
        appliedFilters.value = requestedFilters;
    } catch (e) {
        error.value = e;
    } finally {
        loading.value = false;
        refreshing.value = false;
    }
}

// Grafik sebagai navigasi: klik batang membuka tabel arsip yang sudah terfilter.
function drill(extra = {}) {
    router.push({
        path: "/arsip",
        query: { ...appliedFilters.value, ...extra },
    });
}
onMounted(load);
</script>
<template>
    <div class="dashboard-page">
        <header class="dashboard-hero">
            <h1>Dashboard Arsip</h1>
            <p>Sistem Pengelolaan Arsip Digital Kelurahan Mustikasari</p>
        </header>
        <!-- Satu bilah: tab tampilan di kiri, filter & tambah arsip di kanan. -->
        <div class="page-actions dashboard-toolbar">
            <nav class="dashboard-views" aria-label="Tampilan dashboard">
                <button
                    v-for="tab in TABS"
                    :key="tab.id"
                    :aria-pressed="view === tab.id"
                    @click="view = tab.id"
                >
                    <component :is="tab.icon" :size="17" aria-hidden="true" /> {{ tab.label }}
                </button>
            </nav>
            <span class="toolbar-spacer"></span>
            <button
                class="btn filter-trigger"
                :class="{ 'filter-trigger-active': filterOpen }"
                :aria-expanded="filterOpen"
                aria-controls="dashboard-filter"
                @click="filterOpen = !filterOpen"
            >
                <CalendarDays :size="17" aria-hidden="true" />{{ filterOpen ? "Tutup filter" : data?.year ? `Tahun: ${data.year}` : "Atur filter" }}
                <span v-if="filterCount" class="filter-counter">{{
                    filterCount
                }}</span>
                <Icon class="filter-chevron" name="down" :size="16" />
            </button>
            <button
                v-if="can('archive.upload')"
                class="btn primary"
                @click="openDraft"
            >
                <Icon name="plus" />Tambah arsip
            </button>
        </div>
        <div
            id="dashboard-filter"
            class="filter-reveal"
            :class="{ 'filter-reveal-open': filterOpen }"
            :inert="!filterOpen"
            :aria-hidden="!filterOpen"
        >
            <div class="filter-reveal-inner">
                <div class="panel dashboard-filter">
                    <Filters v-model="filters" :search="false" @apply="load" />
                </div>
            </div>
        </div>
        <State :loading="loading" :error="error" @retry="load" /><template
            v-if="data && !loading && !error"
        >
            <div
                class="dashboard-stage"
                :class="{ 'dashboard-refreshing': refreshing }"
                :aria-busy="refreshing"
            >
                <MechanicalTransition kind="panel" mode="out-in">
                    <div :key="view" v-parallax class="dashboard-panel">
                                                    <section v-if="view !== 'aktivitas'" class="panel viz-card dashboard-upload-chart">
                                <header>
                                    <h2><BarChart3 :size="23" aria-hidden="true" /> Tren Unggahan Arsip Tahun {{ data.year }}</h2>
                                </header>
                                <ColumnChart
                                    :title="`Unggahan per bulan ${data.year}`"
                                    :points="monthlyPoints"
                                    :emphasis="currentMonthIndex"
                                    clickable
                                    @select="
                                        (p) =>
                                            drill({
                                                upload_year: data.year,
                                                month: p.key,
                                            })
                                    "
                                />
                            </section>
<div v-if="view === 'ringkasan'" class="viz-layout">
                            <div class="dashboard-lower">
                                <section class="panel viz-card dashboard-recent">
                                    <header>
                                        <h2><Clock3 :size="22" aria-hidden="true" /> Aktivitas Terbaru</h2>
                                        <RouterLink v-if="can('audit.view')" to="/aktivitas">Lihat semua →</RouterLink>
                                    </header>
                                    <ul v-if="data.recent_activity?.length">
                                        <li v-for="entry in data.recent_activity" :key="entry.id">
                                            <Activity :size="18" aria-hidden="true" />
                                            <RouterLink :to="`/arsip/${entry.object_id}`">
                                                <strong>{{ entry.description }}</strong>
                                                <small>{{ date(entry.created_at) }}</small>
                                            </RouterLink>
                                        </li>
                                    </ul>
                                    <p v-else>Belum ada aktivitas arsip.</p>
                                </section>
                                <section class="panel viz-card">
                                    <header><h2><Zap :size="22" aria-hidden="true" /> Akses Cepat</h2></header>
                                    <div class="dashboard-shortcuts">
                                        <button v-if="can('archive.upload')" type="button" @click="openDraft"><FolderPlus />Unggah arsip</button>
                                        <RouterLink v-if="can('archive.search')" :to="{ path: '/arsip', query: { q: '' } }"><Search />Cari arsip</RouterLink>
                                        <button type="button" @click="view = 'tren'"><BarChart3 />Tren arsip</button>
                                    </div>
                                </section>
                            </div>
                            <div class="kpi-row">
                                <StatTile
                                    hero
                                    label="Total arsip"
                                    :value="data.total"
                                    :note="`${formatNumber(data.categories.length)} kategori`"
                                />
                                <StatTile
                                    label="Diunggah bulan ini"
                                    :value="data.this_month"
                                    :delta="data.this_month - data.last_month"
                                    delta-label="vs bulan lalu"
                                />
                                <StatTile
                                    :label="
                                        data.activity_scope === 'all'
                                            ? 'Akses arsip · 30 hari'
                                            : 'Akses Anda · 30 hari'
                                    "
                                    :value="data.access_30"
                                    :delta="
                                        data.access_30 - data.access_prev_30
                                    "
                                    delta-label="vs 30 hari sebelumnya"
                                />
                                <StatTile
                                    v-if="data.storage"
                                    label="Penyimpanan terpakai"
                                    format="bytes"
                                    :value="data.storage.used"
                                    :meter="{
                                        used: data.storage.used,
                                        total: data.storage.quota,
                                    }"
                                />
                                <StatTile
                                    v-else
                                    label="Arsip unggahan Anda"
                                    :value="data.mine"
                                />
                            </div>
                            <div class="chart-row">
                                <section class="panel viz-card">
                                    <header>
                                        <h2>Arsip per kategori</h2>
                                    </header>
                                    <BarList
                                        title="Arsip per kategori"
                                        :items="categoryItems"
                                        clickable
                                        @select="
                                            (c) => drill({ category_id: c.key })
                                        "
                                    />
                                </section>
                                <section class="panel viz-card">
                                    <header>
                                        <h2>Format berkas</h2>
                                    </header>
                                    <StackBar
                                        title="Format berkas"
                                        :items="formatItems"
                                        clickable
                                        @select="
                                            (f) =>
                                                drill({
                                                    format: f.key.toLowerCase(),
                                                })
                                        "
                                    />
                                </section>
                            </div>
                        </div>
                        <div v-else-if="view === 'tren'" class="chart-row">
                            <section class="panel viz-card">
                                <header>
                                    <h2>Arsip menurut tahun dokumen</h2>
                                    <span class="card-meta"
                                        >Cakupan digitalisasi</span
                                    >
                                </header>
                                <p
                                    v-if="yearPoints.length === 1"
                                    class="single-figure"
                                >
                                    <strong>{{
                                        formatNumber(yearPoints[0].value)
                                    }}</strong>
                                    arsip, semuanya bertahun dokumen
                                    {{ yearPoints[0].label }}.
                                </p>
                                <ColumnChart
                                    v-else
                                    title="Arsip menurut tahun dokumen"
                                    :points="yearPoints"
                                    clickable
                                    @select="(p) => drill({ year: p.key })"
                                />
                            </section>
                        </div>
                        <div v-else class="viz-layout">
                            <div class="chart-row">
                                <section class="panel viz-card">
                                    <header>
                                        <h2>Unggahan per pengguna</h2>
                                    </header>
                                    <BarList
                                        title="Unggahan per pengguna"
                                        :items="contributorItems"
                                        clickable
                                        @select="
                                            (u) => drill({ uploaded_by: u.key })
                                        "
                                    />
                                </section>
                                <section class="panel viz-card">
                                    <header>
                                        <h2>Aktivitas 30 hari terakhir</h2>
                                        <span class="card-meta">{{
                                            data.activity_scope === "all"
                                                ? "Semua pengguna"
                                                : "Aktivitas Anda"
                                        }}</span>
                                    </header>
                                    <BarList
                                        title="Aktivitas 30 hari terakhir"
                                        :items="actionItems"
                                        unit="aktivitas"
                                    />
                                </section>
                            </div>
                            <section class="panel viz-card">
                                <header>
                                    <h2>Waktu tersibuk</h2>
                                    <span class="card-meta"
                                        >90 hari terakhir · per 2 jam</span
                                    >
                                </header>
                                <Heatmap
                                    title="Aktivitas menurut hari dan jam, 90 hari terakhir"
                                    :matrix="data.heatmap"
                                />
                            </section>
                        </div>
                    </div>
                </MechanicalTransition>
            </div>
        </template>
    </div>
</template>

<style scoped>
.filter-trigger {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    transition:
        background 180ms ease,
        border-color 180ms ease,
        box-shadow 180ms ease,
        transform 180ms ease;
}
.filter-trigger-active {
    background: var(--archive-tone-10);
    border-color: var(--archive-tone-8);
    color: var(--archive-tone-4);
}
.filter-chevron {
    transition: transform 320ms cubic-bezier(0.16, 1, 0.3, 1);
}
.filter-trigger-active .filter-chevron {
    transform: rotate(180deg);
}
.filter-counter {
    padding: 2px 7px;
    border-radius: 12px;
    background: var(--archive-tone-9);
    color: var(--archive-tone-4);
    font-size: 12px;
}
.filter-reveal {
    display: grid;
    grid-template-rows: 0fr;
    opacity: 0;
    visibility: hidden;
    transition:
        grid-template-rows 360ms cubic-bezier(0.16, 1, 0.3, 1),
        opacity 180ms ease,
        visibility 360ms;
}
.filter-reveal-open {
    grid-template-rows: 1fr;
    opacity: 1;
    visibility: visible;
}
.filter-reveal-inner {
    min-height: 0;
    overflow: hidden;
}
.filter-reveal .dashboard-filter {
    background: linear-gradient(120deg, var(--archive-tone-10), var(--archive-tone-10));
    box-shadow: inset 0 1px 0 rgb(255 255 255 / 80%);
    border-radius: 12px;
    border-color: var(--archive-tone-9);
    transform: translateY(-10px);
    transition: transform 360ms cubic-bezier(0.16, 1, 0.3, 1);
}
.filter-reveal-open .dashboard-filter {
    transform: translateY(0);
}
.dashboard-stage {
    perspective: 1400px;
    isolation: isolate;
    transition: opacity 200ms ease;
}
.dashboard-panel {
    position: relative;
    transform-origin: 50% 12%;
}
.dashboard-panel::before {
    content: "";
    position: absolute;
    inset: -12px;
    z-index: -1;
    pointer-events: none;
    border-radius: 24px;
    background: radial-gradient(
        ellipse at var(--surface-light-x, 50%) 25%,
        rgb(64 132 235 / 18%),
        transparent 62%
    );
    opacity: 0;
    transform: translate(var(--surface-x, 0px), var(--surface-y, 0px));
    transition:
        opacity 280ms ease,
        transform 160ms ease-out;
}
.dashboard-panel::after {
    content: "";
    position: absolute;
    inset: 0;
    pointer-events: none;
    border-radius: 12px;
    background: radial-gradient(
        500px circle at var(--surface-light-x, 50%) 25%,
        rgb(87 157 255 / 7%),
        transparent 70%
    );
    opacity: 0;
    transition: opacity 280ms ease;
}
.dashboard-views button {
    transition:
        background 180ms ease,
        color 180ms ease,
        border-color 180ms ease,
        transform 180ms ease;
}
.dashboard-views button:focus-visible,
.filter-trigger:focus-visible {
    outline: 3px solid var(--archive-tone-8);
    outline-offset: 3px;
}
/* Tata letak grafik: baris KPI, lalu kartu grafik. */
.viz-layout {
    display: grid;
    gap: 16px;
}
.dashboard-toolbar {
    justify-content: flex-start;
    flex-wrap: wrap;
}
.dashboard-toolbar .dashboard-views {
    margin: 0;
}
.toolbar-spacer {
    flex: 1;
}
.kpi-row {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}
.chart-row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    align-items: start;
}
.viz-card {
    padding: 18px 20px 20px;
    border-radius: 12px;
    animation: viz-card-in 560ms cubic-bezier(0.16, 1, 0.3, 1) backwards;
}
.chart-row > .viz-card:nth-child(2),
.viz-layout > .viz-card:nth-child(2) {
    animation-delay: 90ms;
}
.viz-card header {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 12px;
}
.single-figure {
    display: flex;
    align-items: baseline;
    gap: 10px;
    padding: 12px 0 4px;
    font-size: 13px;
    color: var(--archive-tone-3);
}
.single-figure strong {
    font-size: 28px;
    color: var(--archive-tone-2);
}
.viz-card h2 {
    font-size: 15px;
}
.card-meta {
    font-size: 12px;
    color: var(--archive-tone-3);
}
.dashboard-refreshing {
    opacity: 0.55;
}
@keyframes viz-card-in {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: none;
    }
}
@media (max-width: 1100px) {
    .kpi-row {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 860px) {
    .chart-row {
        grid-template-columns: minmax(0, 1fr);
    }
}
@media (max-width: 480px) {
    .kpi-row {
        grid-template-columns: minmax(0, 1fr);
    }
}
@media (hover: hover) and (pointer: fine) {
    .filter-trigger:hover {
        background: var(--archive-tone-10);
        border-color: var(--archive-tone-8);
        box-shadow: 0 4px 12px rgb(36 90 165 / 10%);
        transform: translateY(-1px);
    }
    .dashboard-panel:hover::before,
    .dashboard-panel:hover::after {
        opacity: 1;
    }
    .dashboard-views button:hover {
        transform: translateY(-2px);
    }
}
@media (prefers-reduced-motion: reduce) {
    .filter-trigger,
    .filter-chevron,
    .filter-reveal,
    .filter-reveal .dashboard-filter,
    .dashboard-views button {
        transition: none;
    }
    .viz-card {
        animation: none;
    }
    .dashboard-panel::before,
    .dashboard-panel::after {
        display: none;
    }
    .filter-trigger:hover,
    .filter-reveal .dashboard-filter,
    .dashboard-views button:hover {
        transform: none;
    }
}
</style>
