<script setup>
import { computed, onMounted, onBeforeUnmount, ref } from 'vue';
import { api } from '../api';
import { notify } from '../stores/notice';
import Icon from '../components/Icon.vue';
import State from '../components/State.vue';
const data = ref(null), loading = ref(true), error = ref(''), busy = ref(false);
const destinationOpen = ref(false), detail = ref(null), page = ref(1), filePage = ref(1), detailLoading = ref(false);
let timer, disposed = false, refreshing = false;
const labels = { queued: 'Dalam antrean', running: 'Sedang mencadangkan', pausing: 'Menjeda', paused: 'Dijeda', completed: 'Selesai', partial: 'Sebagian gagal', failed: 'Gagal' };
const stages = { queued: 'Menunggu worker', uploading: 'Mengunggah berkas', manifest: 'Menyimpan data arsip', finished: 'Selesai' };
const date = value => value ? new Intl.DateTimeFormat('id-ID', {dateStyle:'medium', timeStyle:'short'}).format(new Date(value)) : '—';
const bytes = value => value < 1024 * 1024 ? `${Math.ceil(value / 1024)} KB` : `${(value / 1024 / 1024).toFixed(1)} MB`;
const canStart = computed(() => data.value?.destination.folder_state === 'available' && data.value?.file_count > 0 && !data.value?.active && !busy.value);
const latest = computed(() => data.value?.latest_run);
const runStatus = run => run?.availability === 'missing' ? 'Tidak tersedia di Drive' : run?.availability === 'unknown' ? 'Belum dapat diperiksa' : run?.availability === 'other_destination' ? 'Tujuan sebelumnya' : labels[run?.status];
async function refresh(initial = false, check = false) {
    if (refreshing || disposed) return;
    refreshing = true;
    try {
        const result = await api('/backups?page=' + page.value + (check ? '&check=1' : ''));
        if (!disposed) { data.value = result; if(result.oauth_notice) notify(result.oauth_notice === 'Google Drive terhubung.' ? 'success' : 'error', result.oauth_notice); error.value = ''; }
    } catch(e) { if(!disposed) error.value = e.message; }
    finally { refreshing = false; if(initial) loading.value = false; }
}
async function checkDrive() { if(busy.value) return; busy.value = true; await refresh(false, true); if(error.value) notify('error', error.value); busy.value = false; }
async function action(path, method = 'POST') {
    if(busy.value) return;
    busy.value = true; error.value = '';
    try { await api(path, {method}); await refresh(); if(detail.value) await showDetail(detail.value.run.id); }
    catch(e) { error.value = e.message; }
    finally { busy.value = false; }
}
async function connect() {
    if(busy.value) return;
    busy.value = true; error.value = '';
    try { const result = await api('/backup-destination/connect', {method:'POST'}); window.location.assign(result.url); }
    catch(e) { error.value = e.message; busy.value = false; }
}
async function disconnect() {
    await action('/backup-destination', 'DELETE');
    destinationOpen.value = false;
}
async function showDetail(id, targetPage = 1) {
    if(detailLoading.value) return;
    detailLoading.value = true; filePage.value = targetPage;
    try { detail.value = await api(`/backups/${id}?page=${targetPage}`); }
    catch(e) { error.value = e.message; notify('error', e.message); }
    finally { detailLoading.value = false; }
}
async function changePage(value) { page.value = value; await refresh(); }
function escape(e) { if(e.key === 'Escape') { destinationOpen.value = false; detail.value = null; } }
onMounted(async () => {
    document.addEventListener('keydown', escape);
    await refresh(true);
    timer = setInterval(() => { if(!document.hidden) refresh(); }, 5000);
});
onBeforeUnmount(() => { disposed = true; clearInterval(timer); document.removeEventListener('keydown', escape); });
</script>

<template>
<div class="backup-page">
    <State v-if="loading" loading />
    <p v-if="error" class="backup-error" role="alert">{{ error }}</p>
    <button v-if="!loading && !data" class="btn" @click="refresh(true)">Coba lagi</button>
    <template v-if="data">
        <section class="backup-panel">
            <header class="backup-header"><h2>Tujuan cadangan</h2><button class="btn btn-primary" :disabled="!canStart" @click="action('/backups')"><Icon name="upload" />{{ busy ? 'Memproses…' : 'Cadangkan sekarang' }}</button></header>
            <div class="backup-destination">
                <div><h3>Google Drive</h3><p>{{ data.destination.connected ? data.destination.account : 'Belum terhubung' }}</p><a v-if="data.destination.folder_url" :href="data.destination.folder_url" target="_blank" rel="noopener noreferrer">Folder MUSTIRAPI <Icon name="external" /></a></div>
                <div v-if="data.destination.connected" class="backup-destination-actions"><button class="btn" :disabled="busy" @click="checkDrive">{{ busy ? 'Memeriksa…' : 'Periksa Drive' }}</button><button class="btn" :disabled="!!data.active || busy" @click="destinationOpen=true">Atur tujuan</button></div>
                <button v-else class="btn" :disabled="!data.destination.configured || busy" @click="destinationOpen=true">Hubungkan Google Drive</button>
            </div>
            <p v-if="!data.destination.configured" class="backup-hint">Sambungan Google Drive belum dikonfigurasi. Hubungi pengelola aplikasi.</p>
            <p v-else-if="data.destination.folder_state === 'missing'" class="backup-warning" role="status">Folder MUSTIRAPI tidak ditemukan di Drive. Hubungkan kembali akun lewat Atur tujuan untuk membuat folder baru.</p>
            <p v-else-if="data.destination.folder_state === 'unavailable'" class="backup-warning" role="status">Google Drive belum dapat diperiksa. Coba Periksa Drive lagi.</p>
            <p v-else-if="latest?.availability === 'missing'" class="backup-warning" role="status">Cadangan sebelumnya tidak lengkap di Drive. Buat cadangan baru atau pulihkan berkas dari Sampah.</p>
            <div class="backup-summary"><div v-if="latest"><span>Cadangan terakhir</span><strong>{{ date(latest.created_at) }}</strong><small>{{ runStatus(latest) }}</small></div><div><span>Arsip belum tercadangkan</span><strong>{{ data.pending_archive_count == null ? 'Belum diperiksa' : `${data.pending_archive_count} dari ${data.archive_count}` }}</strong></div></div>
            <p v-if="!data.file_count" class="backup-hint">Belum ada berkas untuk dicadangkan.</p>
            <div v-if="data.active" class="backup-progress">
                <div class="backup-progress-heading"><strong>{{ ['pausing','paused'].includes(data.active.status) ? labels[data.active.status] : stages[data.active.stage] }}</strong><span>{{ data.active.verified }} / {{ data.active.total }} berkas</span></div>
                <div class="backup-track" role="progressbar" aria-label="Progres cadangan arsip" :aria-valuenow="data.active.progress" aria-valuemin="0" aria-valuemax="100"><div :style="{transform:`scaleX(${data.active.progress / 100})`}"></div></div>
                <div class="backup-progress-footer"><p>{{ data.active.status === 'paused' ? 'Lanjutkan kapan saja dari berkas berikutnya.' : data.active.status === 'pausing' ? 'Menunggu berkas yang sedang diunggah selesai.' : data.active.status === 'queued' ? 'Proses menunggu worker cadangan. Jika tidak berubah, hubungi pengelola aplikasi.' : 'Proses tetap berjalan saat halaman ditutup.' }}</p><button v-if="['queued','running'].includes(data.active.status)" class="btn" :disabled="busy" @click="action(`/backups/${data.active.id}/pause`)">Jeda</button><button v-else-if="data.active.status === 'paused'" class="btn btn-primary" :disabled="busy" @click="action(`/backups/${data.active.id}/resume`)">Lanjutkan</button></div>
            </div>
        </section>
        <section class="backup-panel backup-history"><h2>Riwayat cadangan</h2>
            <p v-if="!data.runs.length" class="backup-hint">Belum ada cadangan.</p>
            <table v-else><thead><tr><th>Waktu</th><th>Hasil</th><th>Berkas tercatat</th><th>Ukuran</th><th>Dibuat oleh</th><th><span class="sr-only">Aksi</span></th></tr></thead><tbody><tr v-for="run in data.runs" :key="run.id"><td data-label="Waktu">{{date(run.created_at)}}</td><td data-label="Hasil"><span :class="['backup-status',run.availability === 'missing' ? 'missing' : run.status]">{{runStatus(run)}}</span></td><td data-label="Berkas tercatat">{{run.verified}} / {{run.total}}</td><td data-label="Ukuran">{{bytes(run.bytes)}}</td><td data-label="Dibuat oleh">{{run.creator}}</td><td><button class="btn" :aria-busy="detailLoading" @click="showDetail(run.id)" :aria-label="`Rincian cadangan ${run.id}`">Rincian</button></td></tr></tbody></table>
            <nav v-if="data.last_page > 1" class="backup-pagination" aria-label="Halaman riwayat"><button class="btn" :disabled="page <= 1" @click="changePage(page-1)">Sebelumnya</button><span>{{page}} / {{data.last_page}}</span><button class="btn" :disabled="page >= data.last_page" @click="changePage(page+1)">Berikutnya</button></nav>
        </section>
    </template>
    <Teleport to="body">
        <div v-if="destinationOpen" class="backup-overlay" @click.self="destinationOpen=false"><section v-focus-trap class="backup-dialog" role="dialog" aria-modal="true" aria-labelledby="backup-destination-title"><header><h2 id="backup-destination-title">Tujuan cadangan</h2><button class="btn" aria-label="Tutup" @click="destinationOpen=false"><Icon name="close" /></button></header><p>Satu akun Google Drive untuk seluruh aplikasi. Folder MUSTIRAPI dibuat saat akun dihubungkan.</p><p v-if="data.destination.connected"><strong>{{data.destination.account}}</strong></p><p v-if="error" role="alert">{{error}}</p><footer><button v-if="data.destination.connected" class="btn" :disabled="busy || !!data.active" @click="disconnect">Lepas sambungan</button><button class="btn btn-primary" :disabled="busy || !!data.active || !data.destination.configured" @click="connect">{{data.destination.connected ? 'Hubungkan kembali' : 'Lanjut ke Google'}}</button></footer></section></div>
        <div v-if="detail" class="backup-overlay" @click.self="detail=null"><section v-focus-trap class="backup-dialog backup-detail" role="dialog" aria-modal="true" aria-labelledby="backup-detail-title"><header><h2 id="backup-detail-title">Cadangan #{{detail.run.id}}</h2><button class="btn" aria-label="Tutup" @click="detail=null"><Icon name="close" /></button></header><p>{{date(detail.run.created_at)}} · {{runStatus(detail.run)}}</p><p>{{detail.run.verified}} dari {{detail.run.total}} berkas tercatat · {{bytes(detail.run.bytes)}}</p><p v-if="detail.run.availability === 'missing'" class="backup-error">Berkas di Drive sudah tidak lengkap. Cadangan ini tidak dapat dipulihkan.</p><p v-if="detail.run.error" class="backup-error">{{detail.run.error}}</p><ul class="backup-file-list"><li v-for="file in detail.files.data" :key="file.id"><div><strong>{{file.original_name}}</strong><span v-if="file.error">{{file.error}}</span></div><small>{{file.status==='verified'?'Tercatat':file.status==='failed'?'Gagal':'Menunggu'}}</small></li></ul><nav v-if="detail.files.last_page > 1" class="backup-pagination" aria-label="Halaman berkas"><button class="btn" :disabled="filePage<=1 || detailLoading" @click="showDetail(detail.run.id,filePage-1)">Sebelumnya</button><span>{{filePage}} / {{detail.files.last_page}}</span><button class="btn" :disabled="filePage>=detail.files.last_page || detailLoading" @click="showDetail(detail.run.id,filePage+1)">Berikutnya</button></nav><footer><a v-if="detail.run.drive_url" class="btn" :href="detail.run.drive_url" target="_blank" rel="noopener noreferrer">Buka di Drive</a><button v-if="['failed','partial'].includes(detail.run.status)" class="btn btn-primary" :disabled="busy || !!data.active" @click="action(`/backups/${detail.run.id}/retry`)">Coba lagi</button></footer></section></div>
    </Teleport>
</div>
</template>

<style>
.backup-page{max-width:1160px;margin:0 auto}.backup-panel{background:var(--surface,#fff);border:1px solid var(--border,#e6e2d7);border-radius:12px;padding:24px;margin-bottom:20px}.backup-page h2,.backup-dialog h2{font-size:20px;margin:0;font-weight:650}.backup-page .btn{min-height:44px}.backup-page h3{font-size:16px;margin:0 0 6px}.backup-header,.backup-destination,.backup-progress-heading,.backup-progress-footer,.backup-dialog header,.backup-dialog footer{display:flex;align-items:center;justify-content:space-between;gap:16px}.backup-header{padding-bottom:24px;border-bottom:1px solid var(--border,#e6e2d7)}.backup-destination{padding:24px 0}.backup-destination p{margin:0 0 8px;overflow-wrap:anywhere}.backup-destination a{display:inline-flex;align-items:center;gap:8px;font-size:14px}.backup-summary{display:flex;gap:64px;padding:20px 0;border-top:1px solid var(--border,#e6e2d7)}.backup-summary>div{display:flex;flex-direction:column;gap:6px}.backup-summary span,.backup-summary small,.backup-hint,.backup-progress p{color:var(--muted,#706b5e);font-size:14px}.backup-summary strong{font-size:16px;font-weight:550}.backup-progress{padding-top:18px;border-top:1px solid var(--border,#e6e2d7)}.backup-progress-footer p{margin:0}.backup-progress-heading{font-size:14px}.backup-track{height:6px;background:#ede9df;border-radius:3px;overflow:hidden;margin:14px 0}.backup-track>div{height:100%;background:#8a690d;transform-origin:left;transition:transform 200ms ease-out}.backup-history h2{margin-bottom:20px}.backup-history table{border-collapse:collapse;width:100%;font-size:14px;font-variant-numeric:tabular-nums}.backup-history th{text-align:left;color:var(--muted,#706b5e);font-weight:500;padding:12px 8px}.backup-history td{padding:14px 8px;border-top:1px solid var(--border,#e6e2d7)}.backup-status{font-size:13px;color:#655226}.backup-status.failed,.backup-status.partial{color:#a12f28}.backup-status.completed{color:#356342}.backup-pagination{display:flex;justify-content:flex-end;align-items:center;gap:14px;margin-top:20px;font-size:14px}.backup-error{color:#a12f28;font-size:14px;overflow-wrap:anywhere}.backup-notice{font-size:14px}.backup-overlay{position:fixed;inset:0;background:rgba(30,29,24,.48);z-index:1200;display:flex;align-items:center;justify-content:center;padding:20px}.backup-dialog{background:#fff;color:#292820;border-radius:12px;width:min(100%,560px);max-height:90dvh;overflow-y:auto;padding:24px;font-family:'DM Sans Variable',sans-serif;animation:backup-open 180ms ease-out}.backup-dialog .btn{min-height:44px}.backup-dialog p{font-size:14px;line-height:1.6}.backup-dialog header{margin-bottom:20px}.backup-dialog footer{justify-content:flex-end;margin-top:24px;padding-top:20px;border-top:1px solid #e6e2d7;flex-wrap:wrap}.backup-detail{width:min(100%,720px)}.backup-file-list{padding:0;list-style:none}.backup-file-list li{display:flex;justify-content:space-between;gap:16px;padding:12px 0;border-top:1px solid #e6e2d7;font-size:14px}.backup-file-list li>div{min-width:0;display:flex;flex-direction:column;gap:6px;overflow-wrap:anywhere}.backup-file-list strong{font-weight:500}.backup-file-list small{font-size:12px;white-space:nowrap;color:#706b5e}@keyframes backup-open{from{transform:translateY(8px)}to{transform:translateY(0)}}@media(prefers-reduced-motion:reduce){.backup-dialog{animation:none}.backup-track>div{transition:none}}@media(max-width:700px){.backup-panel{padding:18px}.backup-header{align-items:flex-start;flex-direction:column}.backup-header .btn{width:100%}.backup-summary{gap:22px;flex-direction:column}.backup-destination{align-items:flex-start;flex-direction:column}.backup-history thead{display:none}.backup-history table,.backup-history tbody,.backup-history tr,.backup-history td{display:block}.backup-history tr{padding:14px 0;border-top:1px solid #e6e2d7}.backup-history td{padding:5px 0;border:0;display:flex;align-items:center;justify-content:space-between;gap:12px}.backup-history td[data-label]:before{content:attr(data-label);color:#706b5e}.backup-overlay{padding:12px}.backup-dialog{padding:20px}.backup-file-list li{flex-direction:column;gap:8px}.backup-progress-heading,.backup-progress-footer{align-items:flex-start;flex-direction:column;gap:6px}}
.backup-destination-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.backup-warning{margin:0;padding:12px 14px;background:#fff6dc;border:1px solid #e9d89c;border-radius:8px;color:#58420c;font-size:14px;line-height:1.5}.backup-status.missing{color:#a12f28}@media(max-width:700px){.backup-destination-actions{width:100%}.backup-destination-actions .btn{flex:1}}
</style>
