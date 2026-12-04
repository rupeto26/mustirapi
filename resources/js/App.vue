<script setup>
import cityLogo from "../images/logo-pemkot-bekasi.png";
import districtLogo from "../images/logo-kelurahan-mustikasari.svg";
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from "vue";
import { useRoute, useRouter } from "vue-router";
import { session, can, api } from "./api";
import SideNav from "./components/SideNav.vue";
import { loadMenu } from "./stores/menu";
import Icon from "./components/Icon.vue";
import { pageTitle } from "./utils/pageTitle";
import AccountMenu from "./components/AccountMenu.vue";
import MechanicalTransition from "./components/MechanicalTransition.vue";
import ArchiveForm from "./pages/ArchiveForm.vue";
import ArchiveSearch from "./components/ArchiveSearch.vue";
import NoticePopup from "./components/NoticePopup.vue";
import { draftOpen, editArchiveId, closeArchiveEdit } from "./stores/archiveDraft";
const compactNav = ref(false);
const smallScreen = ref(window.matchMedia('(max-width: 760px)').matches);
const navMedia = window.matchMedia('(max-width: 760px)');
function syncNavSize(event) { smallScreen.value = event.matches; open.value = false; }
function trapMenu(event) {
    if (!open.value || !smallScreen.value || event.key !== 'Tab') return;
    const links = sidebar.value?.querySelectorAll('a[href], button:not([disabled])');
    if (!links?.length) return;
    const first = links[0], last = links[links.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
}
onMounted(() => navMedia.addEventListener('change', syncNavSize));
onUnmounted(() => navMedia.removeEventListener('change', syncNavSize));
const archiveForm = ref(null);
const archiveModalOpen = computed(() => draftOpen.value || editArchiveId.value !== null);
function archiveSaved() {
    closeArchiveEdit();
    window.dispatchEvent(new Event("archive-updated"));
}
import { pageKeyFor } from "./stores/navigation";
const route = useRoute(),
    router = useRouter(),
    open = ref(false),
    busy = ref(false);
const pageKey = ref(pageKeyFor(route));
watch(
    () => route.fullPath,
    () => {
        pageKey.value = pageKeyFor(route);
    },
);
// Menu disusun server per pengguna; dimuat ulang saat login dan pindah halaman
// (mis. setelah admin mengubah menu atau klasifikasi).
watch(() => session.user, loadMenu, { immediate: true });
watch(() => route.path, loadMenu);
watch(
    () => route.fullPath,
    () => {
        open.value = false;
    },
);
async function logout() {
    busy.value = true;
    try {
        await api("/logout", { method: "POST" });
        session.user = null;
        session.permissions = [];
        router.push("/login");
    } catch {
        // The shared API popup reports the failure.
    } finally {
        busy.value = false;
    }
}
const menuButton = ref(null);
const sidebar = ref(null);
async function closeMenu() {
    open.value = false;
    await nextTick();
    menuButton.value?.focus();
}
function escapeMenu(event) {
    if (event.key === "Escape" && open.value) closeMenu();
}
watch(open, async (value) => {
    if (value) {
        await nextTick();
        sidebar.value?.querySelector("a")?.focus();
    }
});
onMounted(() => document.addEventListener("keydown", escapeMenu));
onUnmounted(() => document.removeEventListener("keydown", escapeMenu));
</script>
<template>
    <RouterView
        v-if="route.path === '/login'"
        v-slot="{ Component, route: page }"
    >
        <MechanicalTransition kind="page" mode="out-in">
            <div :key="page.path" class="route-page">
                <component :is="Component" />
            </div>
        </MechanicalTransition>
    </RouterView>
    <div v-else class="app-shell plus-shell civic-shell" :class="{ 'nav-compact': compactNav, 'dashboard-shell': route.path === '/dashboard' }">
        <div v-if="open" class="sidebar-backdrop" @click="closeMenu"></div>
        <aside
            id="main-navigation"
            ref="sidebar"
            class="sidebar"
            :class="{ open }"
            :inert="archiveModalOpen || (smallScreen && !open)"
            @keydown="trapMenu"
            aria-label="Navigasi aplikasi"
        >
            <SideNav :open="open" :compact="compactNav" @toggle="compactNav = !compactNav" @close="closeMenu" />
        </aside>
        <div class="main-shell" :inert="archiveModalOpen || (smallScreen && open)">
            <header class="topbar">
                <button
                    ref="menuButton"
                    class="icon-btn mobile-menu"
                    @click="open = !open"
                    aria-label="Buka menu"
                    :aria-expanded="open"
                    aria-controls="main-navigation"
                >
                    <Icon name="menu" />
                </button>
                <div v-if="route.path === '/dashboard'" class="dashboard-agency"><img :src="cityLogo" alt="" /><span>Pemerintah Kota Bekasi</span><span class="dashboard-district"><img :src="districtLogo" alt="" /><span>Kelurahan Mustikasari</span></span></div>
                <h1 v-else class="topbar-title">{{ pageTitle(route) }}</h1>
                <AccountMenu :busy="busy" @logout="logout" />
            </header>
            <main>
                <div
                    v-if="route.meta.permission && !can(route.meta.permission)"
                    class="panel state"
                >
                    <Icon name="lock" :size="32" />
                    <h2>Akses tidak diizinkan</h2>
                    <p>
                        Halaman ini hanya tersedia untuk pengguna yang
                        berwenang.
                    </p>
                    <RouterLink to="/dashboard" class="btn"
                        >Kembali ke dashboard</RouterLink
                    >
                </div>
                <RouterView v-else v-slot="{ Component }">
                    <MechanicalTransition kind="page" mode="out-in">
                        <div :key="pageKey" class="route-page">
                            <component :is="Component" />
                        </div>
                    </MechanicalTransition>
                </RouterView>
            </main>
            <footer class="application-footer">
                MUSTIKASARI TERTIB RAPI ARSIP
            </footer>
        </div>
        <MechanicalTransition kind="popup">
            <div v-if="archiveModalOpen" class="modal-backdrop archive-modal-backdrop" @keydown.esc.stop.prevent="archiveForm?.requestClose()">
                <section
                    v-parallax
                    class="modal archive-modal"
                    role="dialog"
                    v-focus-trap
                    aria-modal="true"
                    aria-labelledby="archive-modal-title"
                >
                    <div class="panel-heading archive-modal-heading">
                        <h2 id="archive-modal-title">{{ editArchiveId !== null ? "Edit arsip" : "Tambah arsip" }}</h2>
                        <button v-if="editArchiveId !== null" class="icon-btn" aria-label="Tutup edit arsip" @click="archiveForm?.requestClose()"><Icon name="close" /></button>
                    </div>
                    <div class="archive-modal-body">
                        <ArchiveForm ref="archiveForm" :key="editArchiveId || 'new'" modal :archive-id="editArchiveId" @close="closeArchiveEdit" @saved="archiveSaved" />
                    </div>
                </section>
            </div>
        </MechanicalTransition>
        <ArchiveSearch v-if="session.user && !archiveModalOpen && can('archive.view') && can('archive.search')" />
    </div>
    <NoticePopup />
</template>
