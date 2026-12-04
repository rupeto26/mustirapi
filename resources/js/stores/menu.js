import { ref } from "vue";
import { api, session } from "../api";

// Menu navigasi dari server, sudah disaring sesuai peran & izin pengguna.
export const menu = ref([]);
let lastUser = null;
let requestId = 0;

export async function loadMenu() {
    const currentRequest = ++requestId;
    const user = session.user;
    if (lastUser !== user) menu.value = [];
    lastUser = user;
    if (!user) {
        menu.value = [];
        return;
    }
    try {
        const result = await api("/menu");
        if (currentRequest === requestId && session.user === user) {
            menu.value = result.menu;
            if (result.permissions) session.permissions = result.permissions;
        }
    } catch {
        // Pertahankan menu terakhir bila jaringan terputus sesaat.
    }
}
