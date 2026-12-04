<script setup>
import { ref, onMounted, onUnmounted, computed } from "vue";
import { api } from "../api";
import Icon from "./Icon.vue";
import { todayJakarta } from "../utils/todayJakarta";
const props = defineProps({
    modelValue: Object,
    search: { default: true },
    variant: { default: "default" },
    baseCategory: { default: null },
});
const emit = defineEmits(["update:modelValue", "apply"]);
const lookups = ref({ categories: [], uploaders: [] });
const lookupError = ref("");
const advanced = ref(false);
const searchInput = ref(null);
const today = todayJakarta();
const years = Array.from(
    { length: 21 },
    (_, i) => new Date().getFullYear() + 1 - i,
);
onMounted(async () => {
    try {
        lookups.value = await api("/lookups");
    } catch (e) {
        lookupError.value = e.message;
    }
});
function shortcut(event) {
    if (
        props.variant !== "archive" ||
        event.key !== "/" ||
        event.altKey ||
        event.ctrlKey ||
        event.metaKey
    )
        return;
    const target = event.target;
    if (
        target instanceof HTMLElement &&
        target.closest("input, textarea, select, [contenteditable]")
    )
        return;
    event.preventDefault();
    searchInput.value?.focus();
}
onMounted(() => window.addEventListener("keydown", shortcut));
onUnmounted(() => window.removeEventListener("keydown", shortcut));
const types = computed(() =>
    lookups.value.categories
        .filter(
            (c) =>
                !props.modelValue.category_id ||
                c.id == props.modelValue.category_id,
        )
        .flatMap((c) => c.types),
);
function set(k, v) {
    emit("update:modelValue", {
        ...props.modelValue,
        [k]: v,
        ...(k === "category_id" ? { type_id: "" } : {}),
    });
}
const advancedCount = computed(
    () =>
        ["year", "type_id", "uploaded_by", "format", "from", "to"].filter(
            (key) => props.modelValue[key],
        ).length,
);
const activeFilters = computed(() => {
    const value = props.modelValue;
    return [
        value.q && { key: "q", label: `“${value.q}”` },
        value.type_id && {
            key: "type_id",
            label:
                types.value.find(
                    (type) => String(type.id) === String(value.type_id),
                )?.name || "Jenis",
        },
        value.year && { key: "year", label: String(value.year) },
        value.uploaded_by && {
            key: "uploaded_by",
            label:
                lookups.value.uploaders.find(
                    (user) => String(user.id) === String(value.uploaded_by),
                )?.name || "Pengunggah",
        },
        value.format && {
            key: "format",
            label: String(value.format).toUpperCase(),
        },
        value.from && { key: "from", label: `Dari ${value.from}` },
        value.to && { key: "to", label: `Sampai ${value.to}` },
    ].filter(Boolean);
});
function removeFilter(key) {
    const next = { ...props.modelValue };
    delete next[key];
    emit("update:modelValue", next);
    emit("apply", next);
}
function reset() {
    const next =
        props.variant === "archive" && props.baseCategory
            ? { category_id: props.baseCategory }
            : {};
    emit("update:modelValue", next);
    emit("apply", next);
}
</script>
<template>
    <form
        class="filters"
        :class="{ 'filters-archive': variant === 'archive' }"
        @submit.prevent="$emit('apply')"
    >
        <div class="filter-row">
            <div v-if="search" class="search-field">
                <Icon name="search" /><input
                    ref="searchInput"
                    aria-label="Cari arsip"
                    :placeholder="
                        variant === 'archive'
                            ? 'Cari arsip…'
                            : 'Cari judul, nomor dokumen, atau kata kunci…'
                    "
                    :value="modelValue.q"
                    @input="set('q', $event.target.value)"
                    @keydown.esc="searchInput?.blur()"
                />
                <kbd
                    v-if="variant === 'archive' && !modelValue.q"
                    aria-hidden="true"
                    >/</kbd
                >
                <button
                    v-if="variant === 'archive' && modelValue.q"
                    type="button"
                    class="search-clear"
                    aria-label="Hapus kata pencarian"
                    @click="removeFilter('q')"
                >
                    <Icon name="close" :size="14" />
                </button>
            </div>
            <select
                v-if="variant !== 'archive'"
                aria-label="Kategori"
                :value="modelValue.category_id || ''"
                @change="set('category_id', $event.target.value)"
            >
                <option value="">Semua kategori</option>
                <option v-for="c in lookups.categories" :value="c.id">
                    {{ c.name }}
                </option></select
            ><select
                v-if="variant !== 'archive'"
                aria-label="Tahun"
                :value="modelValue.year || ''"
                @change="set('year', $event.target.value)"
            >
                <option value="">Semua tahun</option>
                <option v-for="y in years" :value="y">{{ y }}</option></select
            ><button
                type="button"
                class="btn"
                :aria-label="variant === 'archive' ? 'Filter' : undefined"
                :aria-expanded="advanced"
                @click="advanced = !advanced"
            >
                <Icon name="settings" />{{
                    variant === "archive" ? "Filter" : "Filter lainnya"
                }}<span
                    v-if="variant === 'archive' && advancedCount"
                    class="filter-count"
                    aria-hidden="true"
                    >{{ advancedCount }}</span
                ></button
            ><button class="btn primary" type="submit">
                {{ variant === "archive" ? "Cari" : "Terapkan" }}
            </button>
        </div>
        <div
            class="filter-reveal"
            :class="{ 'filter-reveal-open': advanced }"
            :inert="!advanced"
            :aria-hidden="!advanced"
        >
            <div class="filter-reveal-inner">
                <div v-if="variant === 'archive'" class="filter-more archive-filter-deck">
                    <div class="filter-deck-line filter-deck-year">
                        <span class="filter-deck-label">Tahun</span>
                        <div class="year-rail" role="group" aria-label="Tahun arsip">
                            <button v-for="year in ['', ...years.slice(1, 4)]" :key="year || 'all'" type="button"
                                :class="{ selected: String(modelValue.year || '') === String(year) }"
                                :aria-pressed="String(modelValue.year || '') === String(year)"
                                @click="set('year', year)">{{ year || 'Semua' }}</button>
                        </div>
                        <select class="year-extra" aria-label="Pilih tahun lainnya" :value="years.slice(1, 4).some(year => String(year) === String(modelValue.year)) ? '' : (modelValue.year || '')"
                            @change="set('year', $event.target.value)">
                            <option value="">Tahun lain</option>
                            <option v-for="year in years" :key="year" :value="year">{{ year }}</option>
                        </select>
                    </div>
                    <div class="filter-deck-line filter-deck-facets">
                        <label><span class="filter-deck-label">Jenis arsip</span><select :value="modelValue.type_id || ''" @change="set('type_id', $event.target.value)">
                            <option value="">Semua jenis</option><option v-for="t in types" :key="t.id" :value="t.id">{{ t.name }}</option>
                        </select></label>
                        <label><span class="filter-deck-label">Pengunggah</span><select :value="modelValue.uploaded_by || ''" @change="set('uploaded_by', $event.target.value)">
                            <option value="">Semua pengunggah</option><option v-for="u in lookups.uploaders" :key="u.id" :value="u.id">{{ u.name }}</option>
                        </select></label>
                        <label><span class="filter-deck-label">Format</span><select :value="modelValue.format || ''" @change="set('format', $event.target.value)">
                            <option value="">Semua format</option><option v-for="f in ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'mp4', 'docx', 'xlsx', 'pptx']" :key="f" :value="f">{{ f.toUpperCase() }}</option>
                        </select></label>
                    </div>
                    <div class="filter-deck-line filter-deck-dates">
                        <span class="filter-deck-label">Tanggal dokumen</span>
                        <label><span class="sr-only">Dari tanggal dokumen</span><input type="date" aria-label="Dari tanggal dokumen" :max="today" :value="modelValue.from" @input="set('from', $event.target.value)" /></label>
                        <span class="date-join" aria-hidden="true">—</span>
                        <label><span class="sr-only">Sampai tanggal dokumen</span><input type="date" aria-label="Sampai tanggal dokumen" :max="today" :value="modelValue.to" @input="set('to', $event.target.value)" /></label>
                        <button type="button" class="filter-reset" @click="reset">Reset filter <Icon name="close" :size="13" /></button>
                    </div>
                </div>
                <div v-else class="filter-more">
                    <label
                        >Jenis arsip<select
                            :value="modelValue.type_id || ''"
                            @change="set('type_id', $event.target.value)"
                        >
                            <option value="">Semua jenis</option>
                            <option v-for="t in types" :value="t.id">
                                {{ t.name }}
                            </option>
                        </select></label
                    ><label
                        >Pengunggah<select
                            :value="modelValue.uploaded_by || ''"
                            @change="set('uploaded_by', $event.target.value)"
                        >
                            <option value="">Semua pengunggah</option>
                            <option
                                v-for="u in lookups.uploaders"
                                :value="u.id"
                            >
                                {{ u.name }}
                            </option>
                        </select></label
                    ><label
                        >Format<select
                            :value="modelValue.format || ''"
                            @change="set('format', $event.target.value)"
                        >
                            <option value="">Semua format</option>
                            <option
                                v-for="f in [
                                    'pdf',
                                    'jpg',
                                    'jpeg',
                                    'png',
                                    'webp',
                                    'mp4',
                                    'docx',
                                    'xlsx',
                                    'pptx',
                                ]"
                                :value="f"
                            >
                                {{ f.toUpperCase() }}
                            </option>
                        </select></label
                    ><label
                        >Dari tanggal dokumen<input
                            type="date"
                            :max="today"
                            :value="modelValue.from"
                            @input="set('from', $event.target.value)" /></label
                    ><label
                        >Sampai tanggal dokumen<input
                            type="date"
                            :max="today"
                            :value="modelValue.to"
                            @input="set('to', $event.target.value)" /></label
                    ><button type="button" class="btn" @click="reset">
                        Reset filter
                    </button>
                </div>
            </div>
        </div>
        <div
            v-if="variant === 'archive' && activeFilters.length"
            class="active-filters"
            aria-label="Filter terpilih"
        >
            <button
                v-for="filter in activeFilters"
                :key="filter.key"
                type="button"
                :aria-label="`Hapus filter ${filter.label}`"
                @click="removeFilter(filter.key)"
            >
                {{ filter.label }}<Icon name="close" :size="12" />
            </button>
            <button
                v-if="activeFilters.length > 1"
                type="button"
                class="clear-all"
                @click="reset"
            >
                Reset
            </button>
        </div>
        <p class="field-error" v-if="lookupError">{{ lookupError }}</p>
    </form>
</template>

<style scoped>
.filters-archive {
    margin: 0;
}
.filters-archive .filter-row {
    display: grid;
    grid-template-columns: minmax(220px, 1fr) auto auto;
    gap: 8px;
    padding: 7px;
    border: 1px solid var(--archive-tone-9);
    border-radius: 15px;
    background: var(--archive-tone-10);
    box-shadow: 0 8px 28px -24px var(--archive-tone-2);
    transition:
        border-color 220ms ease,
        box-shadow 220ms ease;
}
.filters-archive .filter-row:focus-within {
    border-color: var(--archive-tone-7);
    box-shadow:
        0 0 0 4px color-mix(in srgb, var(--archive-tone-7) 13.3%, transparent),
        0 10px 30px -22px var(--archive-tone-2);
}
.filters-archive .search-field {
    min-width: 0;
}
.filters-archive .search-field > svg {
    left: 15px;
    color: var(--archive-tone-4);
}
.filters-archive .search-field input {
    width: 100%;
    min-height: 42px;
    padding: 10px 45px 10px 43px;
    border: 0;
    border-radius: 10px;
    background: white;
    color: var(--archive-tone-2);
    font-size: 13px;
    box-shadow: 0 1px 5px color-mix(in srgb, var(--archive-tone-2) 7.1%, transparent);
}
.filters-archive .search-field input::placeholder {
    color: var(--archive-tone-6);
}
.filters-archive .search-field input:focus {
    outline: 2px solid var(--archive-tone-7);
    outline-offset: -2px;
}
.filters-archive .search-field kbd {
    position: absolute;
    top: 50%;
    right: 12px;
    transform: translateY(-50%);
    display: grid;
    place-items: center;
    width: 22px;
    height: 22px;
    border: 1px solid var(--archive-tone-9);
    border-radius: 6px;
    color: var(--archive-tone-6);
    background: var(--archive-tone-10);
    font-size: 11px;
}
.filters-archive .search-clear {
    position: absolute;
    top: 50%;
    right: 8px;
    transform: translateY(-50%);
    display: grid;
    place-items: center;
    width: 27px;
    height: 27px;
    padding: 0;
    border: 0;
    border-radius: 7px;
    color: var(--archive-tone-3);
    background: var(--archive-tone-10);
    cursor: pointer;
}
.filters-archive .filter-row > select {
    min-width: 0;
    width: 100%;
    max-width: none;
    min-height: 42px;
    margin: 0;
    padding: 9px 31px 9px 12px;
    border: 1px solid transparent;
    border-radius: 10px;
    background-color: white;
    color: var(--archive-tone-3);
    font-size: 12px;
    box-shadow: 0 1px 5px color-mix(in srgb, var(--archive-tone-2) 7.1%, transparent);
}
.filters-archive .filter-row > select:focus {
    outline: 2px solid var(--archive-tone-7);
    outline-offset: -2px;
}
.filters-archive .filter-row > .btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 42px;
    margin: 0;
    padding: 9px 14px;
    border-radius: 10px;
    font-size: 12px;
    white-space: nowrap;
}
.filters-archive .filter-row > .btn[type="button"] {
    border: 1px solid transparent;
    background: var(--archive-tone-9);
    color: var(--archive-tone-3);
}
.filters-archive .filter-row > .btn[type="button"]:hover {
    background: var(--archive-tone-9);
}
.filters-archive .filter-row > .btn[type="submit"] {
    padding-inline: 18px;
    background: var(--archive-tone-4);
    box-shadow: 0 5px 13px color-mix(in srgb, var(--archive-tone-4) 20.8%, transparent);
}
.filters-archive .filter-row > .btn[type="submit"]:hover {
    background: var(--archive-tone-3);
}
.filter-count {
    display: grid;
    place-items: center;
    min-width: 18px;
    height: 18px;
    padding-inline: 4px;
    border-radius: 999px;
    background: var(--archive-tone-4);
    color: white;
    font-size: 10px;
}
.filters-archive .archive-filter-deck {
    display: block;
    margin: 11px 1px 0;
    padding: 4px 17px 3px;
    border: 0;
    border-left: 3px solid var(--archive-tone-6);
    border-radius: 0 12px 12px 0;
    background: linear-gradient(105deg, var(--archive-tone-10) 0%, #fff 52%, var(--archive-tone-10) 100%);
    box-shadow: inset 0 1px var(--archive-tone-9), inset 0 -1px var(--archive-tone-9);
}
.filter-deck-line {
    display: flex;
    align-items: center;
    gap: 17px;
    min-width: 0;
    padding: 13px 0;
}
.filter-deck-line + .filter-deck-line { border-top: 1px solid var(--archive-tone-9); }
.filter-deck-label {
    flex: 0 0 105px;
    color: var(--archive-tone-4);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .04em;
}
.year-rail { display: flex; flex-wrap: wrap; align-items: center; gap: 3px; }
.year-rail button {
    padding: 7px 12px;
    border: 0;
    border-radius: 7px;
    background: transparent;
    color: var(--archive-tone-3);
    font: inherit;
    font-size: 12px;
    cursor: pointer;
    transition: background 180ms ease, color 180ms ease, transform 180ms ease;
}
.year-rail button:hover { background: var(--archive-tone-9); transform: translateY(-1px); }
.year-rail button.selected { background: var(--archive-tone-4); color: #fff; box-shadow: 0 3px 9px color-mix(in srgb, var(--archive-tone-3) 18.8%, transparent); }
.filters-archive .archive-filter-deck select,
.filters-archive .archive-filter-deck input {
    width: 100%;
    min-width: 0;
    margin: 0;
    padding: 7px 21px 7px 1px;
    border: 0;
    border-bottom: 1px solid var(--archive-tone-8);
    border-radius: 0;
    background-color: transparent;
    color: var(--archive-tone-3);
    font-size: 12px;
    font-weight: 600;
    transition: border-color 180ms ease, background-color 180ms ease;
}
.filters-archive .archive-filter-deck :is(select, input):focus-visible,
.year-rail button:focus-visible,
.filter-reset:focus-visible { outline: 2px solid var(--archive-tone-6); outline-offset: 2px; }
.filters-archive .archive-filter-deck select:hover,
.filters-archive .archive-filter-deck input:hover { border-bottom-color: var(--archive-tone-5); }
.filters-archive .archive-filter-deck .year-extra { width: 125px; margin-left: auto; }
.filter-deck-facets { gap: 22px; }
.filter-deck-facets label { flex: 1 1 0; min-width: 0; display: grid; gap: 3px; }
.filter-deck-facets .filter-deck-label { flex: initial; }
.filter-deck-dates label { min-width: 0; flex: 0 1 185px; }
.date-join { color: var(--archive-tone-6); }
.filter-reset {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-left: auto;
    padding: 7px 0;
    border: 0;
    background: transparent;
    color: var(--archive-tone-4);
    font: inherit;
    font-size: 11px;
    cursor: pointer;
}
.filter-reset:hover { color: var(--archive-tone-3); text-decoration: underline; }
.active-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding: 10px 0 0;
}
.active-filters button {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    max-width: 230px;
    padding: 5px 8px;
    overflow: hidden;
    border: 1px solid var(--archive-tone-9);
    border-radius: 999px;
    background: var(--archive-tone-10);
    color: var(--archive-tone-4);
    font: inherit;
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
    cursor: pointer;
}
.active-filters button:hover {
    border-color: var(--archive-tone-7);
    background: var(--archive-tone-9);
}
.active-filters button.clear-all {
    border-color: transparent;
    background: transparent;
    color: var(--archive-tone-3);
}
@media (max-width: 640px) {
    .filters-archive .filter-row {
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    }
    .filters-archive .search-field {
        grid-column: 1 / -1;
    }
    .filters-archive .filter-row > .btn {
        min-width: 0;
    }
    .filters-archive .archive-filter-deck { padding-inline: 12px; }
    .filter-deck-line { flex-wrap: wrap; gap: 10px; }
    .filter-deck-year > .filter-deck-label,
    .filter-deck-dates > .filter-deck-label { flex-basis: 100%; }
    .filter-deck-facets { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .filter-deck-facets label:first-child { grid-column: 1 / -1; }
    .filter-deck-dates label { flex: 1 1 120px; }
    .filter-reset { flex-basis: 100%; justify-content: flex-end; }
}
@media (prefers-reduced-motion: reduce) {
    .filters-archive .filter-row {
        transition: none;
    }
    .year-rail button { transition: none; }
    .year-rail button:hover { transform: none; }
}
</style>
