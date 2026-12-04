import { reactive } from "vue";
import { notify } from "./stores/notice.js";
export const session = reactive({
    user: null,
    permissions: [],
    ready: false,
    message: "",
});
let csrf = typeof document === 'undefined' ? undefined : document.querySelector('meta[name="csrf-token"]')?.content;
export const can = (p) => session.permissions.includes(p);
export function query(params = {}) {
    const p = new URLSearchParams();
    Object.entries(params).forEach(([k, v]) => {
        if (v !== "" && v != null) p.set(k, v);
    });
    return p.toString();
}
export async function api(path, options = {}) {
    const mutation = options.method && options.method.toUpperCase() !== "GET";
    let response;
    try {
        response = await fetch("/api" + path, {
            credentials: "same-origin",
            ...options,
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest",
                "X-CSRF-TOKEN": csrf,
                ...(!(options.body instanceof FormData)
                    ? { "Content-Type": "application/json" }
                    : {}),
                ...options.headers,
            },
        });
    } catch {
        if (mutation) notify("error", "Koneksi terputus. Periksa jaringan dan coba lagi.");
        throw Object.assign(
            new Error("Koneksi terputus. Periksa jaringan dan coba lagi."),
            { status: 0 },
        );
    }
    const data = await response.json().catch(() => ({
        message: "Respons server tidak valid. Silakan coba lagi.",
    }));
    if (data.csrf_token) csrf = data.csrf_token;
    if (!response.ok) {
        if (
            !options.silentAuth &&
            (response.status === 401 || response.status === 419)
        ) {
            session.user = null;
            session.permissions = [];
            session.message = "Sesi berakhir. Silakan masuk kembali.";
            window.dispatchEvent(new Event("session-expired"));
        }
        if (mutation) notify("error", Object.values(data.errors || {}).flat()[0] || data.message || "Permintaan gagal.");
        throw Object.assign(new Error(data.message || "Permintaan gagal."), {
            status: response.status,
            errors: data.errors || {},
        });
    }
    if (mutation && path !== "/backup-destination/connect") {
        const message = data.message || (path === "/login" ? "Berhasil masuk." : path === "/profile" ? "Profil berhasil diperbarui." : path.startsWith("/backups") ? "Perintah cadangan berhasil diterima." : "Perubahan berhasil disimpan.");
        notify("success", message);
    }
    return data;
}
export async function initSession() {
    try {
        const d = await api("/me", { silentAuth: true });
        session.user = d.user;
        session.permissions = d.permissions;
    } catch (e) {
        if (e.status !== 401) throw e;
    } finally {
        session.ready = true;
    }
}
export function upload(path, form, progress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open("POST", "/api" + path);
        xhr.setRequestHeader("Accept", "application/json");
        xhr.setRequestHeader("X-CSRF-TOKEN", csrf);
        xhr.timeout = 120000;
        xhr.upload.onprogress = (e) => {
            if (e.lengthComputable)
                progress(Math.round((e.loaded / e.total) * 100));
        };
        xhr.onerror = () => {
            notify("error", "Koneksi terputus. Periksa jaringan dan coba lagi.");
            reject(
                new Error(
                    "Koneksi terputus. Unggahan belum dikonfirmasi; periksa daftar sebelum mencoba lagi.",
                ),
            );
        };
        xhr.ontimeout = () => {
            notify("error", "Waktu unggah habis. Periksa daftar arsip sebelum mencoba lagi.");
            reject(
                new Error(
                    "Waktu unggah habis. Periksa daftar arsip sebelum mencoba lagi.",
                ),
            );
        };
        xhr.onload = () => {
            let d;
            try {
                d = JSON.parse(xhr.responseText);
            } catch {
                d = { message: "Respons server tidak valid." };
            }
            if (xhr.status >= 200 && xhr.status < 300) {
                notify("success", d.message || "Unggahan berhasil disimpan.");
                resolve(d);
            }
            else {
                notify("error", Object.values(d.errors || {}).flat()[0] || d.message || "Unggah gagal.");
                if ([401, 419].includes(xhr.status)) {
                    session.user = null;
                    session.permissions = [];
                    session.message = "Sesi berakhir. Silakan masuk kembali.";
                    window.dispatchEvent(new Event("session-expired"));
                }
                reject(
                    Object.assign(new Error(d.message || "Unggah gagal."), {
                        errors: d.errors || {},
                        status: xhr.status,
                    }),
                );
            }
        };
        xhr.send(form);
    });
}
export const date = (value) =>
    value
        ? new Date(value).toLocaleDateString("id-ID", {
              day: "numeric",
              month: "short",
              year: "numeric",
          })
        : "—";
export const bytes = (n) =>
    n >= 1048576
        ? (n / 1048576).toFixed(1) + " MB"
        : Math.ceil(n / 1024) + " KB";
