import { nextTick, ref } from "vue";
import { suppressPageTransition } from "../utils/mechanicalMotion";

// Setiap tampilan di /arsip diperlakukan sebagai halaman tersendiri: daftar kartu,
// dan tabel per klasifikasi/hasil pencarian.
export function pageKeyFor(route) {
    if (route.path !== "/arsip") return route.path;
    const filtered = Object.keys(route.query).length > 0;

    return filtered
        ? `/arsip|tabel|${route.query.category_id || ""}`
        : "/arsip|kartu";
}

// Data kartu terakhir, agar halaman klasifikasi bisa langsung merender kartunya
// pada frame pertama (syarat View Transition untuk memindahkan kartu yang sama).
export const categoryCache = ref([]);
// Kartu yang harus menerima fokus saat kembali ke daftar klasifikasi.
export const returnFocusCategory = ref(null);

const reduced = () =>
    window.matchMedia?.("(prefers-reduced-motion: reduce)").matches;

async function waitFor(selector) {
    for (let i = 0; i < 30; i++) {
        await nextTick();
        if (document.querySelector(selector)) return;
        await new Promise((resolve) => requestAnimationFrame(resolve));
    }
}

/**
 * Pindah halaman sambil memindahkan kartu klasifikasi dengan View Transition.
 * Tanpa dukungan browser atau dengan reduced motion, navigasi berjalan biasa.
 */
export function navigateWithCard(router, to, categoryId) {
    if (!document.startViewTransition || reduced()) return router.push(to);
    suppressPageTransition(true);
    // Penanda di <html> selama kartu berpindah (berguna untuk gaya dan pengujian).
    document.documentElement.dataset.cardTransition = "running";
    const transition = document.startViewTransition(async () => {
        await router.push(to);
        await waitFor(`[data-category="${categoryId}"]`);
    });
    transition.finished.finally(() => {
        suppressPageTransition(false);
        delete document.documentElement.dataset.cardTransition;
    });

    return transition.updateCallbackDone;
}
