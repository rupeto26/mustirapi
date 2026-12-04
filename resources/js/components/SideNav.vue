<script setup>
import { computed } from "vue";
import { useRoute } from "vue-router";
import Icon from "./Icon.vue";
import { FolderOpen } from "lucide-vue-next";
import { menu } from "../stores/menu";
import { categoryIcon } from "../utils/categoryIcon";
import { currentMenuLink } from "../utils/menuMatch";

// Sidebar dari menu dinamis: tautan utama di atas, setiap grup menjadi bagian
// berlabel (mis. Klasifikasi, Administrasi). Susunannya diatur di Menu aplikasi.
defineProps({ open: Boolean, compact: Boolean });
defineEmits(["close", "toggle"]);
const version = "1.0";
const route = useRoute();
const current = computed(() => currentMenuLink(menu.value, route));
const iconOf = (item) => (item.category ? categoryIcon(item.label) : item.icon);
</script>

<template>
    <div class="sidebar-heading"><RouterLink to="/dashboard" class="sidebar-brand" aria-label="MUSTIRAPI — Dashboard">
        <FolderOpen class="sidebar-logo" aria-hidden="true" />
        <div>
            <strong>MUSTI <b>RAPI</b></strong>
            <small>Mustikasari Tertib Rapi Arsip</small>
        </div>
    </RouterLink><button type="button" class="sidebar-toggle" :aria-label="compact ? 'Perluas sidebar' : 'Ringkas sidebar'" :aria-expanded="!compact" @click="$emit('toggle')"><Icon name="menu" :size="19" /></button></div>
    <button
        v-if="open"
        class="sidebar-close"
        aria-label="Tutup menu"
        @click="$emit('close')"
    >
        Tutup menu ×
    </button>
    <nav aria-label="Menu utama" class="nav-group">
        <template v-for="item in menu" :key="item.id">
            <RouterLink
                v-if="item.to"
                :to="item.to"
                class="nav-item"
                :class="{ selected: current?.id === item.id }"
                :aria-label="item.label"
                :title="compact ? item.label : item.description || undefined"
                :aria-current="current?.id === item.id ? 'page' : undefined"
                ><Icon :name="iconOf(item)" :size="17" /><span class="nav-text">{{ item.label }}</span></RouterLink
            >
            <a
                v-else-if="item.href"
                :href="item.href"
                target="_blank"
                rel="noopener noreferrer"
                class="nav-item"
                :aria-label="item.label"
                :title="compact ? item.label : item.description || undefined"
                ><Icon :name="item.icon" :size="17" /><span class="nav-text">{{ item.label }}</span><Icon name="external" :size="13" class="nav-external"
            /></a>
            <template v-else>
                <div class="nav-label">{{ item.label }}</div>
                <template v-for="child in item.children" :key="child.id">
                    <a
                        v-if="child.href"
                        :href="child.href"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="nav-item category-link"
                        :aria-label="child.label"
                        :title="compact ? child.label : child.description || undefined"
                        ><Icon :name="iconOf(child)" :size="15" /><span class="nav-text">{{ child.label }}</span><Icon name="external" :size="12" class="nav-external"
                    /></a>
                    <RouterLink
                        v-else
                        :to="child.to"
                        class="nav-item category-link"
                        :class="{ selected: current?.id === child.id }"
                        :aria-label="child.label"
                        :title="compact ? child.label : child.description || undefined"
                        :aria-current="
                            current?.id === child.id ? 'page' : undefined
                        "
                        ><Icon :name="iconOf(child)" :size="15" /><span class="nav-text">{{ child.label }}</span></RouterLink
                    >
                </template>
            </template>
        </template>
    </nav>
    <div class="sidebar-bottom">
        <p class="app-version">
            MUSTIRAPI <span>Versi {{ version }}</span>
        </p>
    </div>
</template>

<style scoped>
.nav-item :deep(svg) {
    flex-shrink: 0;
}
.nav-external {
    margin-left: auto;
    opacity: 0.6;
}
</style>
