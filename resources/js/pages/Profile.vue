<script setup>
import { ref, onBeforeUnmount, watch } from "vue";
import { api, session, upload } from "../api";
import { notify } from "../stores/notice";
import Icon from "../components/Icon.vue";
import Avatar from "../components/Avatar.vue";
import MechanicalTransition from "../components/MechanicalTransition.vue";
const AVATAR_MAX_KB = 2048,
    AVATAR_BOX = 512;
const emptyPassword = () => ({
    current_password: "",
    password: "",
    password_confirmation: "",
});
const form = ref({
        name: session.user?.name || "",
        unit: session.user?.unit || "",
    }),
    passwordForm = ref(emptyPassword()),
    passwordModal = ref(false),
    passwordError = ref(""),
    passwordErrors = ref({}),
    passwordBusy = ref(false),
    error = ref(""),
    errors = ref({}),
    success = ref(""),
    busy = ref(false),
    fileInput = ref(null),
    avatarBusy = ref(false),
    avatarError = ref(""),
    avatarProgress = ref(0),
    preview = ref("");
watch(success, message => { if (message) notify("success", message); });
function clearPreview() {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = "";
}
onBeforeUnmount(clearPreview);
// Perkecil dan potong tengah di sisi klien agar unggahan ringan dan selalu persegi.
function squareJpeg(file) {
    return new Promise((resolve) => {
        const url = URL.createObjectURL(file),
            image = new Image();
        image.onload = () => {
            URL.revokeObjectURL(url);
            try {
                const side = Math.min(image.width, image.height),
                    box = Math.min(side, AVATAR_BOX),
                    canvas = document.createElement("canvas");
                canvas.width = canvas.height = box;
                canvas
                    .getContext("2d")
                    .drawImage(
                        image,
                        (image.width - side) / 2,
                        (image.height - side) / 2,
                        side,
                        side,
                        0,
                        0,
                        box,
                        box,
                    );
                canvas.toBlob(
                    (blob) =>
                        resolve(
                            blob
                                ? new File([blob], "avatar.jpg", {
                                      type: "image/jpeg",
                                  })
                                : null,
                        ),
                    "image/jpeg",
                    0.85,
                );
            } catch {
                resolve(null);
            }
        };
        image.onerror = () => {
            URL.revokeObjectURL(url);
            resolve(null);
        };
        image.src = url;
    });
}
async function pickAvatar(event) {
    const file = event.target.files?.[0];
    event.target.value = "";
    if (!file) return;
    avatarError.value = "";
    success.value = "";
    if (!["image/jpeg", "image/png", "image/webp"].includes(file.type)) {
        avatarError.value = "Gunakan berkas gambar JPG, PNG, atau WEBP.";
        notify("error", avatarError.value);
        return;
    }
    avatarBusy.value = true;
    avatarProgress.value = 0;
    try {
        const prepared = (await squareJpeg(file)) || file;
        if (prepared.size > AVATAR_MAX_KB * 1024) {
            avatarError.value = `Ukuran foto maksimal ${AVATAR_MAX_KB / 1024} MB.`;
            notify("error", avatarError.value);
            return;
        }
        clearPreview();
        preview.value = URL.createObjectURL(prepared);
        const body = new FormData();
        body.append("avatar", prepared);
        const d = await upload(
            "/profile/avatar",
            body,
            (p) => (avatarProgress.value = p),
        );
        session.user = d.user;
        session.permissions = d.permissions;
        clearPreview();
        success.value = "Foto profil berhasil diperbarui.";
    } catch (e) {
        clearPreview();
        avatarError.value = e.errors?.avatar?.[0] || e.message;
    } finally {
        avatarBusy.value = false;
    }
}
async function removeAvatar() {
    if (!confirm("Hapus foto profil?")) return;
    avatarBusy.value = true;
    avatarError.value = "";
    success.value = "";
    try {
        const d = await api("/profile/avatar", { method: "DELETE" });
        session.user = d.user;
        session.permissions = d.permissions;
        success.value = "Foto profil dihapus.";
    } catch (e) {
        avatarError.value = e.message;
    } finally {
        avatarBusy.value = false;
    }
}
async function save() {
    busy.value = true;
    error.value = "";
    success.value = "";
    errors.value = {};
    try {
        const d = await api("/profile", {
            method: "PUT",
            body: JSON.stringify(form.value),
        });
        session.user = d.user;
        session.permissions = d.permissions;
        success.value = "Profil berhasil diperbarui.";
    } catch (e) {
        error.value = e.message;
        errors.value = e.errors || {};
    } finally {
        busy.value = false;
    }
}
function openPassword() {
    passwordForm.value = emptyPassword();
    passwordError.value = "";
    passwordErrors.value = {};
    success.value = "";
    passwordModal.value = true;
}
function closePassword() {
    if (passwordBusy.value) return;
    passwordModal.value = false;
    passwordForm.value = emptyPassword();
}
async function savePassword() {
    passwordBusy.value = true;
    passwordError.value = "";
    passwordErrors.value = {};
    try {
        const d = await api("/profile", {
            method: "PUT",
            body: JSON.stringify(passwordForm.value),
        });
        session.user = d.user;
        session.permissions = d.permissions;
        passwordModal.value = false;
        passwordForm.value = emptyPassword();
        success.value = "Kata sandi berhasil diperbarui.";
    } catch (e) {
        passwordError.value = e.message;
        passwordErrors.value = e.errors || {};
    } finally {
        passwordBusy.value = false;
    }
}
</script>
<template>
    <div class="profile-grid">
        <aside class="panel profile-card">
            <div class="avatar-uploader">
                <Avatar :user="session.user" :src="preview" size="large" />
                <div
                    v-if="avatarBusy"
                    class="avatar-progress"
                    role="status"
                    aria-live="polite"
                >
                    {{ avatarProgress || 0 }}%
                </div>
            </div>
            <input
                ref="fileInput"
                type="file"
                class="visually-hidden"
                accept="image/jpeg,image/png,image/webp"
                @change="pickAvatar"
            />
            <div class="avatar-actions">
                <button
                    type="button"
                    class="btn compact"
                    :disabled="avatarBusy"
                    @click="fileInput.click()"
                >
                    <Icon name="upload" :size="15" />{{
                        session.user?.avatar_url ? "Ganti foto" : "Unggah foto"
                    }}
                </button>
                <button
                    v-if="session.user?.avatar_url"
                    type="button"
                    class="btn compact danger-light"
                    :disabled="avatarBusy"
                    @click="removeAvatar"
                >
                    <Icon name="trash" :size="15" />Hapus
                </button>
            </div>
            <p class="muted avatar-hint">JPG, PNG, atau WEBP. Maksimal 2 MB.</p>
            <h2>{{ session.user?.name }}</h2>
            <p>{{ session.user?.username }}</p>
            <span class="role-badge">{{ session.user?.role }}</span>
        </aside>
        <form @submit.prevent="save" class="panel form-panel">
            <h2>Informasi pribadi</h2>
            <div class="form-grid">
                <label
                    >Nama lengkap <b>*</b
                    ><input
                        v-model="form.name"
                        required
                        maxlength="255"
                        autocomplete="name" /><small v-if="errors.name" class="field-error">{{ errors.name[0] }}</small></label
                ><label
                    >Unit / bagian<input v-model="form.unit" maxlength="255"
                /></label>
            </div>
            <hr />
            <div class="password-section">
                <h2>Keamanan</h2>
                <button type="button" class="btn" @click="openPassword">
                    <Icon name="lock" :size="16" />Ubah kata sandi
                </button>
            </div>
            <div class="form-actions">
                <button class="btn primary" :disabled="busy">
                    <Icon name="check" />{{
                        busy ? "Menyimpan…" : "Simpan profil"
                    }}
                </button>
            </div>
        </form>
    </div>
    <MechanicalTransition kind="popup">
        <div
            v-if="passwordModal"
            class="modal-backdrop"
            @click.self="closePassword"
            @keydown.esc="closePassword"
        >
            <section
                class="modal small-modal"
                role="dialog"
                v-focus-trap
                aria-modal="true"
                aria-labelledby="password-title"
            >
                <div class="panel-heading">
                    <h2 id="password-title">Ubah kata sandi</h2>
                    <button
                        class="icon-btn"
                        type="button"
                        @click="closePassword"
                        :disabled="passwordBusy"
                        aria-label="Tutup formulir kata sandi"
                    >
                        <Icon name="close" />
                    </button>
                </div>
                <form @submit.prevent="savePassword">
                    <div class="form-grid">
                        <label class="full"
                            >Kata sandi saat ini <b>*</b
                            ><input
                                type="password"
                                v-model="passwordForm.current_password"
                                required
                                autocomplete="current-password" /><small v-if="passwordErrors.current_password" class="field-error">{{ passwordErrors.current_password[0] }}</small></label
                        ><label class="full"
                            >Kata sandi baru <b>*</b
                            ><input
                                type="password"
                                v-model="passwordForm.password"
                                required
                                minlength="12"
                                autocomplete="new-password"
                            /><small
                                >Minimal 12 karakter, huruf dan angka.</small
                            ></label
                        ><label class="full"
                            >Konfirmasi kata sandi baru <b>*</b
                            ><input
                                type="password"
                                v-model="passwordForm.password_confirmation"
                                required
                                minlength="12"
                                autocomplete="new-password"
                        /></label>
                    </div>
                    <div class="form-actions">
                        <button
                            type="button"
                            class="btn"
                            @click="closePassword"
                            :disabled="passwordBusy"
                        >
                            Batal
                        </button>
                        <button class="btn primary" :disabled="passwordBusy">
                            <Icon name="check" />{{
                                passwordBusy
                                    ? "Menyimpan…"
                                    : "Simpan kata sandi"
                            }}
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </MechanicalTransition>
</template>
