import focusTrap from "./focusTrap";
import { pageTitle } from "./utils/pageTitle";
import { openDraft } from "./stores/archiveDraft";
import "@fontsource-variable/dm-sans/wght.css";
import { createApp } from "vue";
import { createRouter, createWebHistory } from "vue-router";
import App from "./App.vue";
import Login from "./pages/Login.vue";
import Dashboard from "./pages/Dashboard.vue";
import Archives from "./pages/Archives.vue";
import ArchiveCategory from "./pages/ArchiveCategory.vue";
import Backups from "./pages/Backups.vue";
import MenuManager from "./pages/MenuManager.vue";
import ArchiveForm from "./pages/ArchiveForm.vue";
import ArchiveDetail from "./pages/ArchiveDetail.vue";
import Management from "./pages/Management.vue";
import Audit from "./pages/Audit.vue";
import Profile from "./pages/Profile.vue";
import NotFound from "./pages/NotFound.vue";
import { session, initSession } from "./api";
import "../css/app.css";
import "../css/plus-theme.css";
import "../css/archive-theme.css";
import "../css/charts.css";
import "../css/interface-refinement.css";
import "../css/civic-dashboard.css";
import parallax from "./parallax";
const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: "/", redirect: "/dashboard" },
        { path: "/login", component: Login, meta: { title: "Masuk" } },
        {
            path: "/dashboard",
            component: Dashboard,
            meta: { title: "Dashboard Arsip" },
        },
        { path: "/arsip", component: Archives, meta: { title: "Semua arsip" } },
        // Tautan lama tetap hidup: buka daftar arsip lalu tampilkan kartu tambah arsip.
        {
            path: "/arsip/tambah",
            redirect: { path: "/arsip", query: { compose: "1" } },
        },
        {
            path: "/arsip/:id(\\d+)/edit",
            component: ArchiveForm,
            meta: { title: "Edit arsip", permission: "archive.edit" },
        },
        {
            path: "/arsip/klasifikasi/:id(\\d+)",
            component: ArchiveCategory,
            meta: { title: "Kategori arsip" },
        },
        {
            path: "/arsip/:id(\\d+)",
            component: ArchiveDetail,
            meta: { title: "Detail arsip" },
        },
        { path: "/manajemen/cadangan", component: Backups, meta: {title: "Cadangan Arsip", permission: "backup.manage"} },
        {
            path: "/manajemen/menu",
            component: MenuManager,
            meta: { title: "Menu aplikasi", permission: "menu.manage" },
        },
        {
            path: "/manajemen/metadata",
            redirect: "/manajemen/isian",
        },
        {
            path: "/manajemen/:section(pengguna|kategori|jenis|isian)",
            component: Management,
            meta: {
                title: (route) =>
                    ({
                        pengguna: "Pengguna",
                        kategori: "Kategori arsip",
                        jenis: "Jenis arsip",
                        isian: "Isian arsip",
                    })[route.params.section],
                permission: "archive_type.manage",
            },
        },
        {
            path: "/aktivitas",
            component: Audit,
            meta: { title: "Log aktivitas", permission: "audit.view" },
        },
        { path: "/profil", component: Profile, meta: { title: "Profil saya" } },
        {
            path: "/:pathMatch(.*)*",
            component: NotFound,
            meta: { title: "Halaman tidak ditemukan" },
        },
    ],
});
router.beforeEach(async (to) => {
    if (!session.ready) {
        try {
            await initSession();
        } catch {
            session.message =
                "Tidak dapat terhubung ke server. Silakan coba masuk kembali.";
        }
    }
    if (!session.user && to.path != "/login")
        return { path: "/login", query: { redirect: to.fullPath } };
    if (session.user && to.path === "/login") return "/dashboard";
    // Tautan langsung diproses setelah izin sesi dimuat, termasuk saat refresh.
    if (session.user && to.path === "/arsip" && to.query.compose === "1") {
        openDraft();
        const { compose, ...query } = to.query;
        return { path: to.path, query, replace: true };
    }
    document.title = (pageTitle(to) || "Arsip") + " · MUSTIRAPI";
});
window.addEventListener("session-expired", () => {
    if (router.currentRoute.value.path != "/login")
        router.push({
            path: "/login",
            query: { redirect: router.currentRoute.value.fullPath },
        });
});
createApp(App)
    .use(router)
    .directive("focus-trap", focusTrap)
    .directive("parallax", parallax)
    .mount("#app");
