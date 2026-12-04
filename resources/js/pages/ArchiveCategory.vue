<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { api } from "../api";
import State from "../components/State.vue";
import CategoryCard from "../components/CategoryCard.vue";
import CategoryArchiveList from "../components/CategoryArchiveList.vue";
import Icon from "../components/Icon.vue";
import {
    categoryCache,
    navigateWithCard,
    returnFocusCategory,
} from "../stores/navigation";

const route = useRoute(),
    router = useRouter(),
    list = ref(null),
    categories = ref(categoryCache.value),
    types = ref([]),
    typesLoading = ref(true),
    typesError = ref(null),
    loading = ref(!categoryCache.value.length),
    error = ref(null);

const category = computed(
    () =>
        categories.value.find(
            (c) => String(c.id) === String(route.params.id),
        ) || null,
);
const selectedType = computed(() =>
    types.value.find((type) => String(type.id) === String(route.query.type_id)),
);

async function load() {
    error.value = null;
    try {
        categories.value = (await api("/archives/categories")).categories;
        categoryCache.value = categories.value;
    } catch (e) {
        error.value = e;
    } finally {
        loading.value = false;
    }
}

async function loadTypes() {
    typesLoading.value = true;
    typesError.value = null;
    try {
        types.value = (await api(`/archives/categories/${route.params.id}/types`)).types;
    } catch (e) {
        typesError.value = e;
    } finally {
        typesLoading.value = false;
    }
}

function closeType() {
    router.push({ path: route.path });
}

// Kembali ke daftar kartu: kartu ini meluncur kembali ke posisinya di grid.
function back() {
    returnFocusCategory.value = category.value?.id ?? null;
    navigateWithCard(router, "/arsip", category.value?.id);
}

function onKeydown(event) {
    if (event.key === "Escape" && !event.defaultPrevented)
        selectedType.value ? closeType() : back();
}

onMounted(() => {
    load();
    loadTypes();
    window.addEventListener("keydown", onKeydown);
});
onBeforeUnmount(() => window.removeEventListener("keydown", onKeydown));
watch(category, (value) => value && list.value?.focus());
watch(() => route.params.id, loadTypes);
</script>
<template>
    <State :loading="loading" :error="error" @retry="load" />
    <State
        v-if="!loading && !error && !category"
        :error="{ status: 404, message: 'Kategori tidak ditemukan.' }"
        @retry="back"
    />
    <div v-else-if="category" class="category-detail">
        <div class="category-rail">
            <CategoryCard :category="category" selected @click="back" />
        </div>
        <section v-if="category.visible === false" class="type-panel">
            <p>Anda tidak memiliki akses ke kategori ini.</p>
        </section>
        <section v-else class="type-panel" :aria-label="selectedType ? 'Arsip ' + selectedType.name : 'Jenis arsip ' + category.name">
            <div v-if="!selectedType" class="type-heading">
                <div>
                    <h2>Jenis arsip {{ category.name }}</h2>
                    <small v-if="!typesLoading">{{ types.length }} folder</small>
                </div>
            </div>
            <button v-else type="button" class="type-back" @click="closeType"><Icon name="back" :size="15" /> Semua jenis {{ category.name }}</button>
            <State :loading="typesLoading" :error="typesError" @retry="loadTypes" />
            <template v-if="!typesLoading && !typesError">
                <CategoryArchiveList v-if="selectedType" ref="list" :category="category" :type="selectedType" />
                <p v-else-if="route.query.type_id" class="type-empty">Jenis arsip tidak ditemukan. <button type="button" @click="closeType">Lihat semua jenis</button></p>
                <p v-else-if="!types.length" class="type-empty">Belum ada jenis arsip dalam kategori ini.</p>
                <ul v-else class="type-list">
                    <li v-for="type in types" :key="type.id">
                        <RouterLink :to="{ path: route.path, query: { type_id: type.id } }" :aria-label="`Buka folder ${type.name}, ${type.count} arsip`">
                            <span class="type-icon"><Icon name="folder" :size="20" /></span>
                            <strong>{{ type.name }}</strong>
                            <span class="type-count">{{ type.count.toLocaleString('id-ID') }} arsip</span>
                            <Icon name="right" :size="16" />
                        </RouterLink>
                    </li>
                </ul>
            </template>
        </section>
    </div>
</template>
<style scoped>
.category-detail {
    display: grid;
    gap: 16px;
    width: min(100%, 1120px);
    margin: 0 auto;
}
.category-rail {
    min-width: 0;
}
.category-rail :deep(.category-card.card-selected) {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    min-height: 84px;
    padding: 16px 20px;
}
.category-rail :deep(.card-art) { flex: none; }
.category-rail :deep(.card-name) { flex: 1; min-width: 0; }
.category-rail :deep(.card-count) { flex: none; }
.category-rail :deep(.card-unit) { flex: none; margin: 0; padding: 0; }
.category-rail :deep(.card-back) { position: static; flex: none; margin-left: 20px; }
.type-panel { min-width: 0; border: 1px solid var(--border); border-radius: 8px; background: #fff; overflow: hidden; }
.type-panel > p { padding: 18px; color: var(--archive-tone-6); }
.type-heading { padding: 18px 20px; border-bottom: 1px solid var(--border); }
.type-heading h2 { font-size: 16px; line-height: 1.4; }
.type-heading small { color: var(--archive-tone-6); font-size: 12px; }
.type-back { display: inline-flex; align-items: center; gap: 5px; min-height: 44px; margin: 0 10px; padding: 0 8px; border: 0; background: none; color: var(--archive-tone-4); font-size: 12px; cursor: pointer; }
.type-back:hover, .type-empty button:hover { text-decoration: underline; }
.type-back:focus-visible, .type-empty button:focus-visible, .type-list a:focus-visible { outline: 2px solid var(--archive-focus); outline-offset: -3px; }
.type-list { margin: 0; padding: 0; list-style: none; }
.type-list li + li { border-top: 1px solid var(--archive-tone-10); }
.type-list a { display: flex; align-items: center; gap: 14px; min-height: 66px; padding: 12px 20px; color: var(--archive-ink); transition: background 160ms ease; }
.type-list a:hover { background: var(--archive-tone-10); }
.type-icon { display: grid; place-items: center; width: 38px; height: 38px; flex: none; border-radius: 9px; background: var(--archive-tone-10); color: var(--archive-tone-4); }
.type-list strong { min-width: 0; flex: 1; font-size: 13px; }
.type-count { white-space: nowrap; color: var(--archive-tone-6); font-size: 12px; }
.type-list a > svg { flex: none; color: var(--archive-tone-6); }
.type-empty { padding: 20px; font-size: 13px; }
.type-empty button { border: 0; padding: 0; background: none; color: var(--archive-tone-4); cursor: pointer; }
.type-panel :deep(.category-panel) { border: 0; border-radius: 0; }
@media (max-width: 860px) {
    .category-detail { gap: 14px; }
}
@media (max-width: 520px) {
    .category-rail :deep(.category-card.card-selected) { gap: 8px; padding: 14px; }
    .category-rail :deep(.card-back) { margin-left: 4px; }
    .type-list a { gap: 10px; padding: 12px 14px; }
    .type-count { font-size: 11px; }
}
@media (max-width: 360px) {
    .category-rail :deep(.category-card.card-selected) {
        display: grid;
        grid-template-columns: 26px minmax(0, 1fr) auto auto;
        grid-template-rows: auto auto;
        column-gap: 8px;
        row-gap: 2px;
    }
    .category-rail :deep(.card-art) { grid-column: 1; grid-row: 1 / 3; }
    .category-rail :deep(.card-name) { grid-column: 2 / 4; grid-row: 1; }
    .category-rail :deep(.card-count) { grid-column: 2; grid-row: 2; }
    .category-rail :deep(.card-unit) { grid-column: 3; grid-row: 2; }
    .category-rail :deep(.card-back) { grid-column: 4; grid-row: 1 / 3; margin: 0; }
}
</style>
