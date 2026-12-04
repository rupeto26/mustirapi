import { ref } from "vue";
import { can } from "../api.js";

// Draft tambah arsip hidup di level modul, bukan di komponen, supaya menutup kartu
// tidak menghapus isian. Refresh halaman memuat modul baru, jadi draft ikut bersih.
export const emptyForm = () => ({
    title: "",
    archive_type_id: "",
    document_number: "",
    document_date: "",
    year: "",
    unit: "",
    description: "",
    keywords: "",
    metadata: {},
});

export function createFormState() {
    return {
        form: ref(emptyForm()),
        category: ref(""),
        files: ref([]),
        metaFiles: ref({}),
        error: ref(""),
        errors: ref({}),
        busy: ref(false),
        progress: ref(0),
    };
}

export const draft = createFormState();
export const draftOpen = ref(false);

export const openDraft = () => { if (can("archive.upload")) draftOpen.value = true; };

export function closeDraft() {
    if (!draft.busy.value) draftOpen.value = false;
}

// Dipakai setelah simpan berhasil: melewati penjagaan "sedang mengunggah".
export function finishDraft() {
    draft.busy.value = false;
    resetDraft();
    draftOpen.value = false;
}

export function resetDraft() {
    draft.form.value = emptyForm();
    draft.category.value = "";
    draft.files.value = [];
    draft.metaFiles.value = {};
    draft.error.value = "";
    draft.errors.value = {};
    draft.progress.value = 0;
}

// Edit memakai state form terpisah sehingga draft tambah tetap tersimpan.
export const editArchiveId = ref(null);
export function openArchiveEdit(id) {
    if (!draft.busy.value) {
        draftOpen.value = false;
        editArchiveId.value = id;
    }
}
export const closeArchiveEdit = () => (editArchiveId.value = null);
