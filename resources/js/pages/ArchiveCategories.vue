<script setup>
import { nextTick, onMounted, ref } from "vue";
import { useRouter } from "vue-router";
import { api } from "../api";
import State from "../components/State.vue";
import CategoryCard from "../components/CategoryCard.vue";
import {
    categoryCache,
    navigateWithCard,
    returnFocusCategory,
} from "../stores/navigation";

const router = useRouter();
const categories = ref(categoryCache.value);
const loading = ref(!categoryCache.value.length);
const error = ref(null);

async function load() {
    loading.value = !categories.value.length;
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
function open(category) {
    navigateWithCard(router, `/arsip/klasifikasi/${category.id}`, category.id);
}

onMounted(async () => {
    const pending = load();
    const target = returnFocusCategory.value;
    returnFocusCategory.value = null;
    if (target == null) return;
    if (!categories.value.length) await pending;
    await nextTick();
    document
        .querySelector(`.category-grid [data-category="${target}"]`)
        ?.focus({ preventScroll: true });
});
</script>

<template>
    <section class="archive-catalog" aria-labelledby="category-title">
        <h2 id="category-title" class="visually-hidden">Kategori arsip</h2>
        <State :loading="loading" :error="error" @retry="load" />
        <div v-if="!loading && !error" class="category-grid">
            <CategoryCard
                v-for="category in categories"
                :key="category.id"
                :category="category"
                @click="open(category)"
            />
        </div>
    </section>
</template>

<style scoped>
.archive-catalog {
    width: min(100%, 1280px);
    margin: 0 auto;
}
.category-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}
@media (max-width: 980px) {
    .category-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 640px) {
    .category-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
    }
}
</style>
