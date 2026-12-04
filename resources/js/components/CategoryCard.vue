<script setup>
import Icon from "./Icon.vue";
import { categoryIcon } from "../utils/categoryIcon";

// Kartu klasifikasi. `view-transition-name` yang sama dipakai di halaman daftar
// kartu dan halaman klasifikasi, sehingga browser dapat memindahkan kartu yang
// sama lintas halaman (menyusut dan bergeser ke kiri).
defineProps({
    category: { type: Object, required: true },
    selected: Boolean,
});
</script>

<template>
    <button
        type="button"
        v-parallax
        :data-category="category.id"
        class="category-card"
        :class="{
            'card-selected': selected,
            'card-locked': category.visible === false,
        }"
        :style="{ viewTransitionName: 'category-card-' + category.id }"
        :aria-label="
            (selected ? 'Kembali ke semua kategori dari ' : 'Lihat arsip ') +
            category.name +
            (category.visible === false ? ' (akses terbatas)' : '')
        "
    >
        <span class="card-art" aria-hidden="true"><span class="card-icon"><Icon :name="categoryIcon(category.name)" :size="32" /></span></span>
        <span class="card-name"
            ><Icon
                v-if="category.visible === false"
                name="lock"
                :size="13"
                class="card-lock"
            />{{ category.name }}</span
        >
        <strong class="card-count">{{
            category.count.toLocaleString("id-ID")
        }}</strong>
        <span class="card-unit">arsip</span>
        <span class="card-action" aria-hidden="true"
            ><Icon name="right" :size="16"
        /></span>
        <span v-if="selected" class="card-back" aria-hidden="true">
            <Icon name="back" :size="14" />Kembali
        </span>
    </button>
</template>

<style scoped>
.category-card {
    position: relative;
    display: grid;
    grid-template-columns: 36px minmax(0, 1fr);
    grid-template-rows: auto auto;
    column-gap: 14px;
    row-gap: 12px;
    align-content: center;
    min-height: 124px;
    padding: 20px;
    text-align: left;
    border: 1px solid var(--archive-border);
    border-radius: 12px;
    background: var(--archive-surface);
    color: var(--archive-ink);
    cursor: pointer;
    transition: border-color 180ms ease, background-color 180ms ease;
}
.category-card:hover { border-color: var(--archive-focus); }
.category-card:focus-visible { outline: 2px solid var(--archive-focus); outline-offset: 3px; }
.card-art { grid-column: 1; grid-row: 1; display: grid; place-items: start; }
.card-icon { color: var(--archive-link); }
.card-icon svg { width: 26px; height: 26px; }
.card-name { grid-column: 2; grid-row: 1; align-self: center; font-size: 14px; font-weight: 600; line-height: 1.5; }
.card-count { grid-column: 2; grid-row: 2; font-size: 20px; font-weight: 600; font-variant-numeric: tabular-nums; }
.card-unit { grid-column: 2; grid-row: 2; align-self: center; padding-left: 0; margin-top: 28px; font-size: 12px; color: var(--archive-muted); }
.card-action { position: absolute; right: 20px; bottom: 22px; color: var(--archive-muted); }
.card-action > span { display: none; }
.card-back { position: absolute; right: 16px; bottom: 20px; font-size: 12px; display: inline-flex; align-items: center; gap: 6px; color: var(--archive-link); }
.card-lock { vertical-align: -2px; margin-right: 5px; }
.category-card.card-selected { background: var(--archive-tone-10); border-color: var(--archive-focus); }
.card-selected .card-action { display: none; }
.card-locked { background: var(--archive-paper); }
@media (max-width: 760px) { .category-card { padding: 16px; min-height: 120px; column-gap: 10px; } }
</style>
