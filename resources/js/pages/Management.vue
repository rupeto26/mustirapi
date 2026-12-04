<script setup>
import MechanicalTransition from "../components/MechanicalTransition.vue";
import { ref, computed, onMounted } from "vue";
import { useRoute } from "vue-router";
import { api, query } from "../api";
import Icon from "../components/Icon.vue";
import State from "../components/State.vue";
import Pagination from "../components/Pagination.vue";
const route = useRoute();
const config = {
    pengguna: {
        resource: "users",
        title: "Pengguna",
        singular: "pengguna",
        icon: "users",
    },
    kategori: {
        resource: "categories",
        title: "Kategori arsip",
        singular: "kategori",
        icon: "folder",
    },
    jenis: {
        resource: "types",
        title: "Jenis arsip",
        singular: "jenis arsip",
        icon: "tags",
    },
    isian: {
        resource: "fields",
        title: "Isian arsip",
        singular: "isian arsip",
        icon: "settings",
    },
}[route.params.section];
const data = ref(null),
    loading = ref(true),
    error = ref(null),
    q = ref(""),
    typeFilter = ref(""),
    lookups = ref({ categories: [] }),
    modal = ref(false),
    form = ref({}),
    errors = ref({}),
    saving = ref(false),
    optionsText = ref("");
const allTypes = computed(() =>
    lookups.value.categories.flatMap((c) =>
        c.types.map((t) => ({ ...t, category_name: c.name })),
    ),
);
const fieldTypes = {
    text: "Teks",
    textarea: "Teks panjang",
    number: "Angka",
    date: "Tanggal",
    datetime: "Tanggal & waktu",
    select: "Pilihan dropdown",
    radio: "Pilihan tunggal",
    checkbox: "Pilihan jamak",
    url: "URL",
    file: "Lampiran file",
};
async function load(page = 1) {
    loading.value = true;
    error.value = null;
    try {
        const result = await Promise.all([
            api(
                "/manage/" +
                    config.resource +
                    "?" +
                    query({ q: q.value, type_id: typeFilter.value, page }),
            ),
            api("/lookups"),
        ]);
        data.value = result[0];
        lookups.value = result[1];
    } catch (e) {
        error.value = e;
    } finally {
        loading.value = false;
    }
}
function edit(row = null) {
    form.value = row
        ? JSON.parse(JSON.stringify(row))
        : {
              name: "",
              username: "",
              password: "",
              role: "Pelihat",
              unit: "",
              active: true,
              // Jenis baru mengikuti akses umum. Admin tetap dapat membatasi
              // jenis tertentu (mis. data kepegawaian) dari pilihan di bawah.
              allowed_roles: ["Admin", "Pelaksana", "Pelihat"],
              is_media: false,
              archive_category_id: "",
              archive_type_id: typeFilter.value || "",
              key: "",
              label: "",
              type: "text",
              required: false,
              sort_order: 0,
              options: [],
          };
    if (config.resource === "users") form.value.password = "";
    optionsText.value = (form.value.options || []).join("\n");
    errors.value = {};
    modal.value = true;
}
async function save() {
    saving.value = true;
    errors.value = {};
    try {
        const payload = { ...form.value };
        if (config.resource === "fields")
            payload.options = ["select", "radio", "checkbox"].includes(
                payload.type,
            )
                ? optionsText.value
                      .split("\n")
                      .map((x) => x.trim())
                      .filter(Boolean)
                : null;
        await api(
            "/manage/" + config.resource + (payload.id ? "/" + payload.id : ""),
            {
                method: payload.id ? "PUT" : "POST",
                body: JSON.stringify(payload),
            },
        );
        modal.value = false;
        await load(data.value?.current_page || 1);
    } catch (e) {
        errors.value = e.errors || {};
    } finally {
        saving.value = false;
    }
}
onMounted(() => load());
</script>
<template>
    <div class="page-actions">
        <button class="btn primary" @click="edit()">
            <Icon name="plus" />Tambah {{ config.singular }}
        </button>
    </div>
    <section class="panel">
        <form class="filters" @submit.prevent="load()">
            <div class="filter-row">
                <label class="search-field"
                    ><Icon name="search" /><input
                        v-model="q"
                        :placeholder="'Cari ' + config.singular + '…'"
                        :aria-label="'Cari ' + config.singular" /></label
                ><select
                    v-if="config.resource === 'fields'"
                    v-model="typeFilter"
                    aria-label="Filter jenis arsip"
                >
                    <option value="">Semua jenis arsip</option>
                    <option v-for="t in allTypes" :value="t.id">
                        {{ t.name }}
                    </option></select
                ><button class="btn" type="submit">Cari</button>
            </div>
        </form>
        <State
            :loading="loading"
            :error="error"
            :empty="data?.data.length === 0"
            @retry="load()"
        /><template v-if="!loading && !error && data?.data.length"
            ><div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>
                                {{
                                    config.resource === "fields"
                                        ? "Label isian"
                                        : "Nama"
                                }}
                            </th>
                            <th v-if="config.resource === 'users'">
                                Peran / unit
                            </th>
                            <th v-if="config.resource === 'types'">Kategori</th>
                            <th v-if="config.resource === 'types'">Peran yang diizinkan</th>
                            <template v-if="config.resource === 'fields'"
                                ><th>Jenis arsip</th>
                                <th>Tipe</th>
                                <th>Wajib</th></template
                            >
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(r, index) in data.data"
                            :key="r.id"
                            :class="{
                                'row-done': r.active !== false,
                                'row-muted': r.active === false,
                            }"
                            :style="{
                                '--row-delay': `${Math.min(index, 6) * 35}ms`,
                            }"
                        >
                            <td>
                                <span class="file-title"
                                    ><span class="file-icon"
                                        ><Icon :name="config.icon" /></span
                                    ><span
                                        >{{ r.name || r.label
                                        }}<small>{{
                                            r.username || r.key || r.description
                                        }}</small></span
                                    ></span
                                >
                            </td>
                            <td v-if="config.resource === 'users'">
                                <span class="pill">{{ r.role }}</span
                                ><small class="cell-secondary">{{
                                    r.unit || "—"
                                }}</small>
                            </td>
                            <td v-if="config.resource === 'types'">
                                {{ r.category?.name
                                }}<small
                                    v-if="r.is_media"
                                    class="cell-secondary"
                                    >Multimedia · tanpa informasi dokumen</small
                                >
                            </td>
                            <td v-if="config.resource === 'types'">
                                <span class="pill keyword" v-for="role in r.allowed_roles" :key="role">{{ role }}</span>
                            </td>
                            <template v-if="config.resource === 'fields'"
                                ><td>
                                    {{
                                        allTypes.find(
                                            (t) => t.id === r.archive_type_id,
                                        )?.name || "—"
                                    }}
                                </td>
                                <td>{{ fieldTypes[r.type] }}</td>
                                <td>
                                    {{ r.required ? "Ya" : "Tidak" }}
                                </td></template
                            >
                            <td>
                                <span
                                    class="status"
                                    :class="{ inactive: !r.active }"
                                    ><span></span
                                    >{{ r.active ? "Aktif" : "Nonaktif" }}</span
                                >
                            </td>
                            <td>
                                <button
                                    class="btn compact"
                                    @click="edit(r)"
                                    :aria-label="'Edit ' + (r.name || r.label)"
                                >
                                    <Icon name="edit" :size="15" />Edit
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :data="data" @page="load"
        /></template>
    </section>
    <MechanicalTransition kind="popup">
        <div
            v-if="modal"
            class="modal-backdrop"
            @click.self="!saving && (modal = false)"
            @keydown.esc="!saving && (modal = false)"
        >
            <section
                class="modal"
                role="dialog"
                v-focus-trap
                aria-modal="true"
                aria-labelledby="manage-title"
            >
                <div class="panel-heading">
                    <h2 id="manage-title">
                        {{ form.id ? "Edit" : "Tambah" }} {{ config.singular }}
                    </h2>
                    <button
                        class="icon-btn"
                        @click="modal = false"
                        :disabled="saving"
                        aria-label="Tutup formulir"
                    >
                        <Icon name="close" />
                    </button>
                </div>
                <form @submit.prevent="save">
                    <div class="form-grid">
                        <template v-if="config.resource !== 'fields'"
                            ><label class="full"
                                >Nama <b>*</b
                                ><input
                                    v-model="form.name"
                                    required
                                    maxlength="255" /><small v-if="errors.name" class="field-error">{{ errors.name[0] }}</small></label></template
                        ><template v-if="config.resource === 'users'"
                            ><label class="full"
                                >Username <b>*</b
                                ><input
                                    v-model="form.username"
                                    @input="form.username = $event.target.value = $event.target.value.toLowerCase()"
                                    required
                                    maxlength="100"
                                    pattern="[a-z0-9_.-]+"
                                    autocomplete="off"
                                /><small v-if="errors.username" class="field-error">{{ errors.username[0] }}</small><small
                                    >Huruf kecil, angka, titik, garis bawah,
                                    atau strip.</small
                                ></label
                            ><label
                                >Peran <b>*</b
                                ><select v-model="form.role">
                                    <option>Admin</option>
                                    <option>Pelaksana</option>
                                    <option>Pelihat</option>
                                </select></label
                            ><label
                                >Unit / bagian<input
                                    v-model="form.unit"
                                    maxlength="255" /></label
                            ><label class="full"
                                >{{
                                    form.id
                                        ? "Kata sandi baru (opsional)"
                                        : "Kata sandi *"
                                }}<input
                                    type="password"
                                    v-model="form.password"
                                    :required="!form.id"
                                    minlength="12"
                                    autocomplete="new-password"
                                /><small v-if="errors.password" class="field-error">{{ errors.password[0] }}</small><small
                                    >Minimal 12 karakter, mengandung huruf dan
                                    angka.</small
                                ></label
                            ></template
                        ><template v-if="config.resource === 'categories'"
                            ><label class="full"
                                >Deskripsi<textarea
                                    v-model="form.description"
                                    maxlength="2000"
                                    rows="3"
                                ></textarea>
                            </label></template
                        ><label v-if="config.resource === 'types'" class="full"
                            >Kategori <b>*</b
                            ><select
                                v-model="form.archive_category_id"
                                required
                            >
                                <option value="" disabled>
                                    Pilih kategori
                                </option>
                                <option
                                    v-for="c in lookups.categories"
                                    :value="c.id"
                                >
                                    {{ c.name }}
                                </option>
                            </select></label
                        ><template v-if="config.resource === 'types'">
                            <div class="full">
                                <label>Peran yang diizinkan</label>
                                <div class="choice-group">
                                    <label
                                        class="choice"
                                        v-for="role in [
                                            'Admin',
                                            'Pelaksana',
                                            'Pelihat',
                                        ]"
                                        ><input
                                            type="checkbox"
                                            :value="role"
                                            v-model="form.allowed_roles"
                                        />{{ role }}</label
                                    >
                                </div>
                                <small
                                    >Jenis baru dapat diakses semua peran. Hapus centang peran untuk membatasi jenis tertentu; Pelihat tetap hanya dapat melihat arsip.</small
                                >
                            </div></template
                        ><template v-if="config.resource === 'fields'"
                            ><label class="full"
                                >Jenis arsip <b>*</b
                                ><select
                                    v-model="form.archive_type_id"
                                    :disabled="!!form.id"
                                    required
                                >
                                    <option value="" disabled>
                                        Pilih jenis
                                    </option>
                                    <option v-for="t in allTypes" :value="t.id">
                                        {{ t.name }} — {{ t.category_name }}
                                    </option>
                                </select></label
                            ><label
                                >Identitas field <b>*</b
                                ><input
                                    v-model="form.key"
                                    :disabled="!!form.id"
                                    required
                                    pattern="[a-z][a-z0-9_]{0,79}"
                                    placeholder="contoh: nama_kegiatan"
                                /><small
                                    >Huruf kecil, angka, dan garis bawah.</small
                                ></label
                            ><label
                                >Label <b>*</b
                                ><input
                                    v-model="form.label"
                                    required
                                    maxlength="255" /></label
                            ><label
                                >Tipe field <b>*</b
                                ><select v-model="form.type">
                                    <option
                                        v-for="(label, key) in fieldTypes"
                                        :value="key"
                                    >
                                        {{ label }}
                                    </option>
                                </select></label
                            ><label
                                >Urutan<input
                                    type="number"
                                    v-model="form.sort_order"
                                    min="0"
                                    max="10000"
                                    required /></label
                            ><label
                                class="full"
                                v-if="
                                    ['select', 'radio', 'checkbox'].includes(
                                        form.type,
                                    )
                                "
                                >Pilihan <b>*</b
                                ><textarea
                                    v-model="optionsText"
                                    rows="5"
                                    required
                                    placeholder="Satu pilihan per baris"
                                ></textarea></label
                            ><label class="choice full"
                                ><input
                                    type="checkbox"
                                    v-model="form.required"
                                />Wajib diisi</label
                            ></template
                        ><label
                            v-if="config.resource === 'types'"
                            class="choice full"
                            ><input
                                type="checkbox"
                                v-model="form.is_media"
                            />Gunakan rincian arsip sebagai judul dan tanggal arsip
                            (foto, video, flyer)</label
                        ><label class="choice full"
                            ><input type="checkbox" v-model="form.active" />{{
                                config.resource === "users"
                                    ? "Akun aktif"
                                    : "Aktif"
                            }}</label
                        >
                    </div>
                    <div class="form-actions">
                        <button
                            type="button"
                            class="btn"
                            :disabled="saving"
                            @click="modal = false"
                        >
                            Batal</button
                        ><button class="btn primary" :disabled="saving">
                            {{ saving ? "Menyimpan…" : "Simpan perubahan" }}
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </MechanicalTransition>
</template>
