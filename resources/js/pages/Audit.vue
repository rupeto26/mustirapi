<script setup>
import { ref, onMounted } from "vue";
import { api, query, date } from "../api";
import Icon from "../components/Icon.vue";
import State from "../components/State.vue";
import Pagination from "../components/Pagination.vue";
const data = ref(null),
    loading = ref(true),
    error = ref(null),
    filters = ref({ q: "", action: "", from: "", to: "" });
const actions = [
    "backup.connect", "backup.disconnect", "backup.start", "backup.retry", "backup.complete",
    "login",
    "logout",
    "archive.upload",
    "archive.view",
    "archive.preview",
    "archive.download",
    "archive.edit",
    "archive.delete",
    "profile.update",
    "profile.avatar",
    "profile.password",
    "users.create",
    "users.update",
    "categories.create",
    "categories.update",
    "types.create",
    "types.update",
    "fields.create",
    "fields.update",
];
const actionNames = {
    "backup.connect": "Hubungkan cadangan", "backup.disconnect": "Lepas sambungan cadangan", "backup.start": "Mulai cadangan", "backup.retry": "Ulang cadangan", "backup.complete": "Hasil cadangan",
    login: 'Masuk', logout: 'Keluar',
    'archive.upload': 'Tambah arsip', 'archive.view': 'Buka arsip',
    'archive.preview': 'Lihat berkas', 'archive.download': 'Unduh berkas',
    'archive.edit': 'Edit arsip', 'archive.delete': 'Hapus arsip',
    'profile.update': 'Edit profil', 'profile.avatar': 'Ubah foto profil',
    'profile.password': 'Ubah kata sandi',
    'users.create': 'Tambah pengguna', 'users.update': 'Edit pengguna',
    'categories.create': 'Tambah kategori', 'categories.update': 'Edit kategori',
    'types.create': 'Tambah jenis arsip', 'types.update': 'Edit jenis arsip',
    'fields.create': 'Tambah isian arsip', 'fields.update': 'Edit isian arsip',
    'menu.update': 'Edit menu', 'menu.delete': 'Hapus menu',
    'menu.move': 'Ubah urutan menu', 'feature.update': 'Ubah akses fitur',
};
async function load(page = 1) {
    loading.value = true;
    error.value = null;
    try {
        data.value = await api("/audit?" + query({ ...filters.value, page }));
    } catch (e) {
        error.value = e;
    } finally {
        loading.value = false;
    }
}
onMounted(() => load());
</script>
<template>
    <section class="panel">
        <form class="filters" @submit.prevent="load()">
            <div class="filter-row">
                <label class="search-field"
                    ><Icon name="search" /><input
                        v-model="filters.q"
                        placeholder="Cari aktivitas atau pengguna…"
                        aria-label="Cari aktivitas" /></label
                ><select v-model="filters.action" aria-label="Jenis aktivitas">
                    <option value="">Semua aktivitas</option>
                    <option v-for="a in actions" :value="a">
                        {{ actionNames[a] || a }}
                    </option></select
                ><label class="inline-date"
                    >Dari<input type="date" v-model="filters.from" /></label
                ><label class="inline-date"
                    >Sampai<input type="date" v-model="filters.to" /></label
                ><button class="btn primary">Terapkan</button>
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
                            <th>Waktu</th>
                            <th>Pengguna</th>
                            <th>Aktivitas</th>
                            <th>Keterangan</th>
                            <th>Alamat IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(a, index) in data.data"
                            :key="a.id"
                            :style="{
                                '--row-delay': `${Math.min(index, 6) * 35}ms`,
                            }"
                        >
                            <td class="nowrap">
                                {{ date(a.created_at)
                                }}<small class="cell-secondary">{{
                                    new Date(a.created_at).toLocaleTimeString(
                                        "id-ID",
                                    )
                                }}</small>
                            </td>
                            <td>{{ a.user?.name || "Sistem" }}</td>
                            <td>
                                <span>{{ actionNames[a.action] || a.action }}</span>
                            </td>
                            <td>{{ a.action === 'archive.edit' ? a.description?.replace(/^Mengubah metadata:/, 'Mengubah arsip:') : a.description }}</td>
                            <td class="monospace">{{ a.ip || "—" }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :data="data" @page="load"
        /></template>
    </section>
</template>
