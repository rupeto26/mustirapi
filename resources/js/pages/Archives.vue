<script setup>
import { computed } from "vue";
import { useRoute } from "vue-router";
import ArchiveTable from "./ArchiveTable.vue";
import ArchiveCategories from "./ArchiveCategories.vue";

// /arsip tanpa filter menampilkan kartu klasifikasi; klasifikasi dari sidebar,
// pencarian, dan filter lain menampilkan tabel arsip.
const route = useRoute();
const filtered = computed(() => Object.keys(route.query).length > 0);
</script>
<template>
    <ArchiveTable v-if="filtered" />
    <ArchiveCategories v-else />
</template>
