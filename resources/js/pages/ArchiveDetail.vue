<script setup>
import { openArchiveEdit } from "../stores/archiveDraft";
import MechanicalTransition from "../components/MechanicalTransition.vue";
import { ref, onMounted, onBeforeUnmount, computed, watch, nextTick } from "vue";
import { useRoute, useRouter } from "vue-router";
import { api, can, date, bytes, session } from "../api";
import { notify } from "../stores/notice";
import Icon from "../components/Icon.vue";
import State from "../components/State.vue";
async function copyNumber() {
    try {
        await navigator.clipboard.writeText(archive.value.document_number);
        notify("success", "Nomor arsip berhasil disalin.");
    } catch {
        notify("error", "Tidak dapat menyalin. Pilih nomor arsip untuk menyalin secara manual.");
    }
}
const activeTab = ref('files');
const tabs = computed(() => [
    { id: 'files', label: 'Berkas' },
    ...(archive.value?.unit || archive.value?.description || keywords.value.length ? [{ id: 'info', label: 'Informasi' }] : []),
    ...(archive.value?.metadata.length ? [{ id: 'metadata', label: 'Rincian arsip' }] : []),
    { id: 'history', label: 'Riwayat' },
]);
async function navigateTab(event, index) {
    const keys = ['ArrowRight', 'ArrowLeft', 'Home', 'End'];
    if (!keys.includes(event.key)) return;
    event.preventDefault();
    const count = tabs.value.length;
    const target = event.key === 'Home' ? 0 : event.key === 'End' ? count - 1
        : (index + (event.key === 'ArrowRight' ? 1 : -1) + count) % count;
    activeTab.value = tabs.value[target].id;
    await nextTick();
    document.getElementById(`detail-tab-${activeTab.value}`)?.focus();
}
const route = useRoute(),
    router = useRouter(),
    data = ref(null),
    loading = ref(true),
    error = ref(null),
    actionError = ref(""),
    busy = ref(false),
    confirmDelete = ref(false),
    preview = ref(null),
    fileBusy = ref(null),
    showAllActivity = ref(false);
const archive = computed(() => data.value?.archive),
    files = computed(
        () => archive.value?.versions.flatMap((v) => v.files) || [],
    );
const activity = computed(() => (data.value?.activity || []).filter((item) => !['archive.view', 'archive.preview'].includes(item.action)));
const visibleActivity = computed(() => showAllActivity.value ? activity.value : activity.value.slice(0, 3));
const keywords = computed(() => (archive.value?.keywords || '').split(',').map((word) => word.trim()).filter(Boolean));
watch(tabs, (available) => {
    if (!available.some(tab => tab.id === activeTab.value)) activeTab.value = 'files';
});
function activityLabel(action) {
    return ({ 'archive.upload': 'Diunggah', 'archive.edit': 'Diperbarui', 'archive.download': 'Diunduh', 'archive.delete': 'Dihapus' })[action] || action.replace('archive.', '');
}
async function load(showLoading = true) {
    if (showLoading) loading.value = true;
    error.value = null;
    try {
        data.value = await api("/archives/" + route.params.id);
    } catch (e) {
        error.value = e;
    } finally {
        loading.value = false;
    }
}
async function remove() {
    busy.value = true;
    actionError.value = "";
    try {
        await api("/archives/" + route.params.id, { method: "DELETE" });
        router.push("/arsip");
    } catch (e) {
        actionError.value = e.message;
        notify("error", e.message);
    } finally {
        busy.value = false;
    }
}
function closePreview() {
    if (preview.value) URL.revokeObjectURL(preview.value.url);
    preview.value = null;
}
async function fileAction(file, mode) {
    actionError.value = "";
    fileBusy.value = file.id;
    try {
        const response = await fetch(`/files/${file.id}/${mode}`, {
            headers: { Accept: "application/json" },
            credentials: "same-origin",
        });
        if (!response.ok) {
            const e = await response
                .json()
                .catch(() => ({ message: "File tidak dapat diakses." }));
            if ([401, 419].includes(response.status)) {
                session.user = null;
                session.permissions = [];
                session.message = "Sesi berakhir. Silakan masuk kembali.";
                window.dispatchEvent(new Event("session-expired"));
            }
            throw new Error(e.message || "File tidak dapat diakses.");
        }
        const blob = await response.blob();
        const url = URL.createObjectURL(blob);
        if (mode === "preview") {
            closePreview();
            preview.value = { ...file, url };
        } else {
            const a = document.createElement("a");
            a.href = url;
            a.download = file.original_name;
            a.click();
            setTimeout(() => URL.revokeObjectURL(url), 15000);
        }
    } catch (e) {
        actionError.value = e.message;
        notify("error", e.message);
    } finally {
        fileBusy.value = null;
    }
}
function displayValue(v) {
    if (v.field.type === "checkbox") {
        try {
            return JSON.parse(v.value).join(", ") || "—";
        } catch {
            return v.value || "—";
        }
    }
    return v.value || "—";
}
function refreshArchive() { load(false); }
onMounted(() => {
    load();
    window.addEventListener("archive-updated", refreshArchive);
});
onBeforeUnmount(() => {
    closePreview();
    window.removeEventListener("archive-updated", refreshArchive);
});
</script>
<template>
    <div class="archive-detail-page">
    <RouterLink to="/arsip" class="back-link detail-back"
        ><Icon name="back" :size="17" />Semua arsip</RouterLink
    ><State :loading="loading" :error="error" @retry="load" /><template
        v-if="archive && !loading && !error"
        ><div class="page-heading detail-hero">
            <div>
                <span class="detail-kicker">{{ archive.type.category.name }} <span>/</span> {{ archive.type.name }}</span>
                <h2 class="record-title">{{ archive.title }}</h2>
                <div class="detail-hero-facts">
                    <span v-if="archive.document_number"><Icon name="file" :size="15" />{{ archive.document_number }}<button type="button" class="detail-copy" aria-label="Salin nomor arsip" title="Salin nomor arsip" @click="copyNumber"><Icon name="document" :size="14" /></button></span>
                    <span v-if="archive.document_date"><Icon name="calendar" :size="15" />{{ date(archive.document_date) }}</span>
                    <span title="Tahun arsip"><Icon name="archive" :size="15" />Tahun arsip {{ archive.year }}</span>
                </div>
            </div>
            <div v-if="data.can_edit" class="button-group">
                <button type="button" class="btn" @click="openArchiveEdit(archive.id)"
                    ><Icon name="edit" />Edit arsip</button
                ><button class="btn danger-light" @click="confirmDelete = true">
                    <Icon name="trash" />Hapus
                </button>
            </div>
        </div>
        <nav class="detail-section-nav" role="tablist" aria-label="Navigasi detail arsip">
            <button v-for="(tab, index) in tabs" :key="tab.id" type="button" role="tab"
                :id="`detail-tab-${tab.id}`" :aria-selected="activeTab === tab.id"
                :aria-controls="`detail-panel-${tab.id}`" :tabindex="activeTab === tab.id ? 0 : -1"
                @click="activeTab = tab.id" @keydown="navigateTab($event, index)">
                <Icon v-if="tab.id === 'files'" name="file" :size="16" />{{ tab.label }}
                <span v-if="tab.id === 'files'">{{ files.length }}</span>
            </button>
        </nav>
        <MechanicalTransition kind="panel" mode="out-in">
        <div :key="activeTab" :id="`detail-panel-${activeTab}`" role="tabpanel"
            :aria-labelledby="`detail-tab-${activeTab}`" tabindex="0" class="detail-grid">
            <div v-if="activeTab !== 'history'">
                <section v-if="activeTab === 'files'" id="detail-files" tabindex="-1" class="panel form-panel detail-files">
                    <div
                        v-for="f in files"
                        :key="f.id"
                        class="document-row"
                    >
                        <span class="file-icon"
                            ><Icon name="file" :size="26" /></span>
                        <div class="document-info">
                            <strong>{{ f.original_name }}</strong
                            ><small
                                >{{ f.extension.toUpperCase() }} ·
                                {{ bytes(f.size)
                                }}<span v-if="f.field">
                                    · {{ f.field.label }}</span
                                ></small
                            >
                            <p
                                v-if="
                                    ![
                                        'application/pdf',
                                        'image/jpeg',
                                        'image/png',
                                        'image/webp',
                                    ].includes(f.mime)
                                "
                                class="muted"
                            >
                                Preview belum tersedia untuk format ini.
                            </p>
                        </div>
                        <div class="button-group">
                            <button
                                v-if="
                                    can('archive.preview') &&
                                    [
                                        'application/pdf',
                                        'image/jpeg',
                                        'image/png',
                                        'image/webp',
                                    ].includes(f.mime)
                                "
                                class="btn compact primary"
                                :disabled="fileBusy !== null"
                                @click="fileAction(f, 'preview')"
                            >
                                <Icon :name="fileBusy === f.id ? 'loader' : 'eye'" :size="17" />Preview</button
                            ><button
                                v-if="can('archive.download')"
                                class="btn compact detail-download"
                                :disabled="fileBusy !== null"
                                @click="fileAction(f, 'download')"
                                :aria-label="'Unduh ' + f.original_name"
                            >
                                <Icon name="download" :size="17" />Unduh
                            </button>
                        </div>
                    </div>
                    <p v-if="!files.length" class="detail-empty"><Icon name="folder" :size="28" />Belum ada berkas pada arsip ini.</p>
                    <p v-if="fileBusy !== null" role="status" class="muted">
                        Membuka file…
                    </p>
                </section>
                <section v-if="activeTab === 'info'" id="detail-info" tabindex="-1" class="panel form-panel detail-info">
                    <dl class="details">
                        <div v-if="archive.unit">
                            <dt>Unit / bagian</dt>
                            <dd>{{ archive.unit }}</dd>
                        </div>
                        <div v-if="archive.description" class="full">
                            <dt>Deskripsi</dt>
                            <dd class="preserve-lines">{{ archive.description }}</dd>
                        </div>
                        <div v-if="keywords.length" class="full">
                            <dt>Kata kunci</dt>
                            <dd>
                                <span
                                    v-for="k in keywords" :key="k"
                                    class="pill keyword"
                                    >{{ k }}</span>
                            </dd>
                        </div>
                    </dl>
                </section>
                <section
                    v-if="activeTab === 'metadata'"
                    id="detail-metadata" tabindex="-1"
                    class="panel form-panel"
                >
                    <dl class="details">
                        <div
                            v-for="v in archive.metadata"
                            :key="v.id"
                            :class="{ full: v.field.type === 'textarea' }"
                        >
                            <dt>
                                {{ v.field.label }}
                                <span
                                    v-if="!v.field.active"
                                    class="subtle-badge"
                                    >Histori</span
                                >
                            </dt>
                            <dd class="preserve-lines">
                                {{ displayValue(v) }}
                            </dd>
                        </div>
                    </dl>
                </section>

            </div>
            <aside v-if="activeTab === 'history'">
                <section id="detail-history" tabindex="-1" class="panel form-panel">
                    
                    <dl class="details single">
                        <div>
                            <dt>Diunggah oleh</dt>
                            <dd>{{ archive.uploader.name }}</dd>
                        </div>
                        <div>
                            <dt>Waktu unggah</dt>
                            <dd>
                                {{ date(archive.created_at) }} ·
                                {{
                                    new Date(
                                        archive.created_at,
                                    ).toLocaleTimeString("id-ID", {
                                        hour: "2-digit",
                                        minute: "2-digit",
                                    })
                                }}
                            </dd>
                        </div>
                        <div v-if="archive.updated_at !== archive.created_at">
                            <dt>Terakhir diperbarui</dt>
                            <dd>{{ date(archive.updated_at) }}</dd>
                        </div>
                        <div v-if="archive.versions.length > 1"><dt>Versi</dt><dd>{{ archive.versions.length }}</dd></div>
                    </dl>
                </section>
                <section v-if="activity.length" class="panel form-panel detail-activity">
                    <h2>Aktivitas</h2>
                    <div
                        class="activity-item"
                        v-for="a in visibleActivity"
                        :key="a.id"
                    >
                        <span class="activity-dot"></span>
                        <div>
                            <strong>{{ activityLabel(a.action) }}</strong>
                            <p>{{ a.user?.name || "Sistem" }}</p>
                            <small>{{ date(a.created_at) }}</small>
                        </div>
                    </div>
                    <button v-if="activity.length > 3" type="button" class="detail-activity-more" @click="showAllActivity = !showAllActivity">{{ showAllActivity ? 'Lebih sedikit' : `Lihat semua (${activity.length})` }}</button>
                </section>
            </aside>
        </div>
        </MechanicalTransition>
        <MechanicalTransition kind="popup">
            <div
                v-if="confirmDelete"
                class="modal-backdrop"
                @click.self="!busy && (confirmDelete = false)"
                @keydown.esc="!busy && (confirmDelete = false)"
            >
                <section
                    role="dialog"
                    v-focus-trap
                    aria-modal="true"
                    aria-labelledby="delete-title"
                    class="modal small-modal"
                >
                    <span class="delete-icon"
                        ><Icon name="trash" :size="26"
                    /></span>
                    <h2 id="delete-title">Hapus arsip ini?</h2>
                    <p>
                        “{{ archive.title }}” akan dihapus dari daftar. File dan
                        rincian arsip tetap tersimpan sebagai arsip terhapus.
                    </p>
                    <p v-if="actionError" class="field-error">
                        {{ actionError }}
                    </p>
                    <div class="form-actions">
                        <button
                            class="btn"
                            :disabled="busy"
                            @click="confirmDelete = false"
                        >
                            Batal</button
                        ><button
                            class="btn danger"
                            :disabled="busy"
                            @click="remove"
                        >
                            {{ busy ? "Menghapus…" : "Ya, hapus arsip" }}
                        </button>
                    </div>
                </section>
            </div>
        </MechanicalTransition>
        <MechanicalTransition kind="popup">
            <div
                v-if="preview"
                class="modal-backdrop"
                @click.self="closePreview"
                @keydown.esc="closePreview"
            >
                <section
                    class="modal preview-modal"
                    role="dialog"
                    v-focus-trap
                    aria-modal="true"
                    aria-label="Preview dokumen"
                >
                    <div class="panel-heading">
                        <h2>{{ preview.original_name }}</h2>
                        <button
                            class="icon-btn"
                            @click="closePreview"
                            aria-label="Tutup preview"
                        >
                            <Icon name="close" />
                        </button>
                    </div>
                    <iframe
                        v-if="preview.mime === 'application/pdf'"
                        :src="preview.url"
                        title="Preview PDF"
                    ></iframe
                    ><img
                        v-else
                        :src="preview.url"
                        :alt="preview.original_name"
                    />
                </section>
            </div>
        </MechanicalTransition>
    </template>
    </div>
</template>

<style scoped>
.detail-back { display: inline-flex; align-items: center; gap: 7px; margin-bottom: 15px; color: var(--archive-tone-4); font-size: 12px; }
.plus-shell .detail-hero {
    position: relative;
    align-items: flex-end;
    margin: 0 0 28px;
    padding: 20px 0 24px;
    border: 0;
    border: 0;
    border-radius: 0;
    background: transparent;
    box-shadow: none;
    animation: detail-enter 260ms ease-out both;
}
.detail-hero > div:first-child { min-width: 0; }
.detail-kicker { color: var(--archive-tone-3); font-size: 11px; font-weight: 700; letter-spacing: .05em; }
.detail-kicker span { padding: 0 5px; color: var(--archive-tone-6); }
.plus-shell .detail-hero .record-title { max-width: 840px; margin: 9px 0 14px; color: var(--archive-ink); font-size: clamp(24px, 2.1vw, 32px); line-height: 1.17; letter-spacing: -.035em; }
.detail-hero-facts { display: flex; flex-wrap: wrap; gap: 8px 20px; color: var(--archive-tone-3); font-size: 12px; }
.detail-hero-facts span { display: inline-flex; align-items: center; gap: 7px; overflow-wrap: anywhere; }
.detail-hero-facts svg { flex: none; color: var(--archive-tone-5); }
.detail-hero .button-group { position: relative; z-index: 1; }
.detail-hero .button-group .btn { min-height: 36px; border-color: transparent; background: transparent; color: var(--archive-tone-2); }
.detail-hero .button-group .danger-light { border-color: #f2c8cc; color: #b23f46; }
.detail-hero .button-group .btn:hover { background: var(--archive-tone-9); }
.plus-shell .detail-grid { grid-template-columns: minmax(0, 1fr); gap: 24px; align-items: start; }
.detail-grid > div { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
.detail-grid > aside { border-left: 0; padding-left: 0; display: flex; flex-direction: column; gap: 16px; min-width: 0; }
.plus-shell .detail-grid .panel { margin: 0; padding: 24px; border: 1px solid var(--archive-tone-9); border-radius: 18px; background: #fff; box-shadow: 0 4px 20px color-mix(in srgb, var(--archive-tone-2) 1.6%, transparent); animation: detail-enter 440ms cubic-bezier(.2,.8,.2,1) both; }
.plus-shell .detail-grid .panel:nth-child(2) { animation-delay: 75ms; }
.plus-shell .detail-grid .panel:nth-child(3) { animation-delay: 130ms; }
.detail-grid .panel-heading { margin-bottom: 15px; padding: 0; border: 0; }
.detail-grid h2 { margin: 0; color: var(--archive-tone-2); font-size: 15px; letter-spacing: -.01em; }
.detail-grid .details { gap: 16px 30px; }
.detail-grid .details div { min-width: 0; }
.detail-grid .details dt { margin-bottom: 3px; color: var(--archive-tone-3); font-size: 11px; }
.detail-grid .details dd { color: var(--archive-tone-3); font-size: 13px; line-height: 1.55; }
.detail-info .details > div:not(:last-child) { padding-bottom: 13px; border-bottom: 1px solid var(--archive-tone-9); }
.detail-grid .details.single { margin-top: 13px; gap: 14px; }
.detail-grid .document-row { padding: 18px; margin-top: 12px; border: 1px solid var(--archive-tone-9); border-radius: 13px; background: var(--archive-tone-10); transition: border-color 180ms, box-shadow 180ms; }
.detail-grid .document-info strong { color: var(--archive-tone-3); font-size: 13px; }
.detail-grid .document-info small { color: var(--archive-tone-3); font-size: 11px; }
.detail-grid .document-row .btn:hover, .detail-grid .document-row .icon-btn:hover { transform: translateY(-2px); box-shadow: 0 7px 16px color-mix(in srgb, var(--archive-tone-2) 11.0%, transparent); }
.detail-grid .activity-item { padding: 12px 0; border-bottom: 1px solid var(--archive-tone-9); }
.detail-grid .activity-item strong { color: var(--archive-tone-3); font-size: 12px; }
.detail-grid .activity-item p { color: var(--archive-tone-3); font-size: 11px; }
.detail-grid .activity-item small { color: var(--archive-tone-6); font-size: 10px; }
.detail-activity-more { margin-top: 13px; padding: 0; border: 0; background: none; color: var(--archive-tone-4); font: inherit; font-size: 11px; font-weight: 700; cursor: pointer; }
.detail-activity-more:hover { text-decoration: underline; }
@keyframes detail-enter { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: translateY(0); } }
@media (max-width: 1050px) {
    .plus-shell .detail-grid { grid-template-columns: 1fr; }
    .detail-grid > aside { border-left: 0; padding-left: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 700px) {
    .plus-shell .detail-hero { align-items: stretch; padding: 12px 0 20px; flex-direction: column; }
    .detail-hero .button-group { align-self: flex-start; }
    .detail-grid > aside { border-left: 0; padding-left: 0; display: flex; }
    .plus-shell .detail-grid .panel { padding: 20px; }
}
@media (prefers-reduced-motion: reduce) {
    .plus-shell .detail-hero, .plus-shell .detail-grid .panel { animation: none; }
    .detail-hero .button-group .btn:hover, .detail-grid .document-row .btn:hover, .detail-grid .document-row .icon-btn:hover { transform: none; }
}

.detail-copy { display: inline-flex; padding: 5px; border: 0; border-radius: 5px; background: var(--archive-tone-9); color: var(--archive-tone-4); cursor: pointer; }
.detail-section-nav { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 20px; padding-bottom: 12px; border-bottom: 1px solid var(--archive-tone-9); }
.detail-section-nav button { display: inline-flex; gap: 8px; align-items: center; min-height: 40px; padding: 9px 15px; border: 0; border-radius: 9px; background: transparent; color: var(--archive-tone-3); font: inherit; font-size: 12px; font-weight: 700; cursor: pointer; transition: background 160ms, color 160ms; }
.detail-section-nav button[aria-selected="true"] { background: var(--archive-tone-9); color: var(--archive-tone-4); }
.detail-section-nav button:hover { background: var(--archive-tone-9); color: var(--archive-tone-3); }
.detail-section-nav span { border-radius: 5px; padding: 1px 6px; background: #fff; }
.detail-grid section { scroll-margin-top: 100px; }
.detail-files .document-row:first-child { margin-top: 0; }
.detail-grid .document-row:hover { border-color: var(--archive-tone-8); box-shadow: 0 4px 14px color-mix(in srgb, var(--archive-tone-3) 6.3%, transparent); }
.detail-grid .file-icon { width: 52px; height: 52px; display: flex; flex-direction: column; gap: 5px; justify-content: center; border-radius: 10px; background: var(--archive-tone-10); color: var(--archive-tone-4); flex: none; }
.detail-grid .document-row .btn.compact { min-height: 38px; }
.detail-grid .document-row .btn.compact:not(.detail-download) { color: #fff; background: var(--archive-tone-4); border-color: var(--archive-tone-4); }
.detail-empty { display: flex; gap: 12px; align-items: center; padding: 24px 0; color: var(--archive-tone-3); font-size: 13px; }
.detail-copy:focus-visible, .detail-section-nav button:focus-visible, .detail-grid section:focus-visible { outline: 2px solid var(--archive-tone-5); outline-offset: 4px; }
@media (max-width: 700px) {
    .detail-grid .document-row { flex-wrap: wrap; padding: 14px; }
    .detail-grid .document-row > .button-group { width: 100%; justify-content: flex-end; }
    .detail-grid .document-info { flex-basis: calc(100% - 70px); }
    .detail-hero .button-group { flex-wrap: wrap; }
}
@media (prefers-reduced-motion: reduce) {
    .detail-section-nav button, .detail-grid .document-row { transition: none; }
}
</style>


<style scoped>
.archive-detail-page {
    width: 100%;
    max-width: 1200px;
    margin-inline: auto;
}
.archive-detail-page .detail-back {
    min-height: 36px; margin-bottom: 14px; color: var(--archive-muted); font-size: 13px;
}
.archive-detail-page .detail-back:hover { color: var(--archive-link); }
.archive-detail-page .detail-hero {
    display: grid; grid-template-columns: minmax(0, 1fr) auto;
    align-items: start; gap: 20px; padding: 24px 26px;
    margin-bottom: 22px; background: var(--archive-surface);
    border: 1px solid var(--archive-border); border-radius: 12px;
    box-shadow: none;
}
.archive-detail-page .detail-kicker {
    display: inline-flex; align-items: center; color: var(--archive-link);
    font-size: 12px; font-weight: 600; letter-spacing: 0;
}
.archive-detail-page .detail-hero .record-title {
    font-size: clamp(24px, 2vw, 30px); line-height: 1.25;
    margin: 10px 0 18px; color: var(--archive-ink); text-wrap: balance;
}
.archive-detail-page .detail-hero-facts { gap: 10px 20px; font-size: 13px; color: var(--archive-muted); }
.archive-detail-page .detail-hero .button-group { padding-top: 1px; gap: 8px; }
.archive-detail-page .detail-hero .button-group .btn {
    min-height: 40px; padding: 8px 11px; border: 1px solid var(--archive-border);
    background: white; color: var(--archive-ink);
}
.archive-detail-page .detail-hero .button-group .danger-light {
    border-color: transparent; color: #a72d35;
}
.archive-detail-page .detail-hero .button-group .danger-light:hover { background: #fff0f0; }
.archive-detail-page .detail-section-nav {
    margin-bottom: 16px; gap: 8px; flex-wrap: nowrap;
    overflow-x: auto; padding: 0; border-color: var(--archive-border);
}
.archive-detail-page .detail-section-nav button {
    position: relative; flex-shrink: 0; min-height: 46px;
    padding: 12px 14px; border-radius: 0; color: var(--archive-muted);
    font-size: 13px; font-weight: 600;
}
.archive-detail-page .detail-section-nav button[aria-selected="true"] {
    background: transparent; color: var(--archive-ink);
    box-shadow: inset 0 -3px var(--archive-primary);
}
.archive-detail-page .detail-section-nav button:hover { background: #eaf2fb; }
.archive-detail-page .detail-section-nav button:focus-visible { outline-offset: -3px; }
.archive-detail-page .detail-section-nav span { background: #e1effd; color: #143b68; }
.archive-detail-page .detail-grid .panel {
    padding: 20px 24px; border-color: var(--archive-border); border-radius: 12px;
    box-shadow: none; background: white;
}
.archive-detail-page .detail-grid .document-row {
    padding: 16px 0; margin: 0; gap: 16px;
    border: 0; border-bottom: 1px solid var(--archive-border);
    border-radius: 0; background: transparent; box-shadow: none;
}
.archive-detail-page .detail-grid .document-row:last-of-type { border-bottom: 0; }
.archive-detail-page .document-row .file-icon {
    width: 46px; height: 52px; background: #e6f1fc; border: 0; border-radius: 10px;
}
.archive-detail-page .detail-grid .document-info strong { color: var(--archive-ink); font-size: 14px; line-height: 1.5; overflow-wrap: anywhere; }
.archive-detail-page .detail-grid .document-info small { color: var(--archive-muted); font-size: 12px; margin-top: 4px; }
.archive-detail-page .detail-grid .document-row .btn { min-height: 42px; }
.archive-detail-page .detail-grid .document-row .btn:hover { transform: none; box-shadow: none; }
.archive-detail-page .detail-grid .details dt { font-size: 12px; color: var(--archive-muted); }
.archive-detail-page .detail-grid .details dd { font-size: 14px; color: var(--archive-ink); }
@media (max-width: 900px) {
    .archive-detail-page .detail-hero { grid-template-columns: 1fr; gap: 18px; }
    .archive-detail-page .detail-hero .button-group { justify-self: start; }
}
@media (max-width: 600px) {
    .archive-detail-page .detail-hero { padding: 20px; margin-bottom: 12px; }
    .archive-detail-page .detail-hero .record-title { font-size: 24px; text-wrap: pretty; }
    .archive-detail-page .detail-grid .panel { padding: 8px 18px; }
    .archive-detail-page .detail-grid .document-row { gap: 12px; }
    .archive-detail-page .document-row .button-group { width: 100%; justify-content: flex-end; }
    .archive-detail-page .detail-section-nav { gap: 0; }
    .archive-detail-page .detail-section-nav button { padding-inline: 12px; }
}
</style>
