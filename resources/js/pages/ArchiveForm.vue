<script setup>
import { ref, computed, onMounted, nextTick } from "vue";
import { useRoute, useRouter } from "vue-router";
import { api, upload, bytes } from "../api";
import { notify } from "../stores/notice";
import Icon from "../components/Icon.vue";
import State from "../components/State.vue";
import {
    createFormState,
    draft,
    finishDraft,
    closeDraft,
} from "../stores/archiveDraft";
import {
    archiveFormPayload,
    metadataFieldComplete,
    fileSelectionErrors,
    summarizeArchiveProgress,
} from "../utils/archiveFormUx";
import "../../css/editor-motion.css";
import "../../css/archive-experience.css";
import { todayJakarta } from "../utils/todayJakarta";

const props = defineProps({ modal: Boolean, archiveId: [Number, String] });
const emit = defineEmits(["close", "saved"]);
const today = todayJakarta();
const route = useRoute(),
    router = useRouter();
const editing = Boolean(props.archiveId || (!props.modal && route.params.id));
const archiveId = props.archiveId || route.params.id;
const state = props.modal && !editing ? draft : createFormState();
const { form, category, files, metaFiles, error, errors, busy, progress } =
    state;
// Kategori, jenis, serta isian arsip adalah konfigurasi Admin. Jangan memakai
// cache draft di sini supaya perubahan Admin selalu tampak ketika form dibuka.
const loading = ref(true);
const loadError = ref(null);
const lookups = ref({ categories: [], limits: {} });
const formElement = ref(null);
const activeSection = ref("archive-classification");
const dragging = ref(false);
const fileError = ref("");
const optionalOpen = ref(
    editing ||
        Boolean(
            form.value.document_number ||
            form.value.document_date ||
            form.value.description ||
            form.value.keywords,
        ),
);
const optionalMetadataOpen = ref(editing);
const types = computed(
    () =>
        lookups.value.categories
            .find((c) => c.id == category.value)
            ?.types.filter((t) => editing || t.active) || [],
);
const selectedType = computed(() =>
    types.value.find((t) => t.id == form.value.archive_type_id),
);
const configuredFields = computed(
    () => selectedType.value?.fields.filter((f) => f.active) || [],
);
const titleField = computed(() =>
    configuredFields.value.find((f) => f.key === "judul_arsip"),
);
const keywordsField = computed(() =>
    configuredFields.value.find((f) => f.key === "kata_kunci"),
);
const fields = computed(() =>
    configuredFields.value.filter(
        (f) => !["judul_arsip", "kata_kunci"].includes(f.key),
    ),
);
const isMedia = computed(() => Boolean(selectedType.value?.is_media));
const titleSource = computed(
    () => fields.value.find((f) => f.type === "text")?.label,
);
const dateSource = computed(
    () => fields.value.find((f) => f.type === "date")?.label,
);
const dateSourceFieldId = computed(
    () => fields.value.find((f) => f.type === "date")?.id,
);
const fieldGroups = computed(() =>
    [
        { optional: false, fields: fields.value.filter((f) => f.required) },
        { optional: true, fields: fields.value.filter((f) => !f.required) },
    ].filter((group) => group.fields.length),
);
const completion = computed(() =>
    summarizeArchiveProgress({
        categoryId: category.value,
        type: selectedType.value,
        form: form.value,
        fields: configuredFields.value,
        files: files.value,
        metaFiles: metaFiles.value,
        editing,
        limits: lookups.value.limits,
        serverErrors: errors.value,
    }),
);
const sectionStatus = (id) =>
    completion.value.sections.find((s) => s.id === id);
const metadataComplete = (f) =>
    metadataFieldComplete(f, form.value.metadata[f.id], metaFiles.value[f.id], {
        editing,
        limits: lookups.value.limits,
    });
const journeyTitle = computed(() =>
    !selectedType.value
        ? "Pilih kategori dan jenis arsip"
        : completion.value.ready
        ? "Siap disimpan!"
        : completion.value.percent >= 65
          ? "Lengkapi isian yang tersisa"
          : "Kelengkapan arsip",
);
const payload = () =>
    archiveFormPayload(form.value, configuredFields.value);
const fieldError = (key) => errors.value[key]?.[0];
const original = ref(null);
const discardOpen = ref(false);
const dirty = computed(() => editing && original.value !== null && JSON.stringify({ category: category.value, form: form.value }) !== original.value);
function finishClose() {
    discardOpen.value = false;
    if (props.modal && editing) emit("close");
    else if (props.modal) closeDraft();
    else router.push(editing ? "/arsip/" + archiveId : "/arsip");
}
function closeForm() {
    if (busy.value) return;
    if (dirty.value) { discardOpen.value = true; return; }
    if (props.modal && editing) emit("close");
    else if (props.modal) closeDraft();
    else router.push(editing ? "/arsip/" + route.params.id : "/arsip");
}
function clearError(key) {
    for (const existing of Object.keys(errors.value)) {
        if (
            existing === key ||
            existing.startsWith(key + ".") ||
            key.startsWith(existing + ".")
        )
            delete errors.value[existing];
    }
    if (!Object.keys(errors.value).length) error.value = "";
}
function reconcileDraftConfiguration() {
    if (editing || !category.value) return;

    const configuredCategory = lookups.value.categories.find(
        (item) => item.id == category.value && item.active,
    );
    if (!configuredCategory) {
        category.value = "";
        form.value.archive_type_id = "";
        resetMetadata();
        notify(
            "info",
            "Kategori arsip yang sebelumnya dipilih sudah tidak tersedia. Pilih kategori aktif dari pengaturan Admin.",
        );
        return;
    }

    if (
        form.value.archive_type_id &&
        !configuredCategory.types.some(
            (item) =>
                item.id == form.value.archive_type_id && item.active,
        )
    ) {
        form.value.archive_type_id = "";
        resetMetadata();
        notify(
            "info",
            "Jenis arsip yang sebelumnya dipilih sudah tidak tersedia. Pilih jenis arsip aktif dari pengaturan Admin.",
        );
    }
}
async function load() {
    loading.value = true;
    loadError.value = null;
    try {
        // cache: no-store memastikan browser juga tidak memakai respons lama.
        lookups.value = await api("/lookups", { cache: "no-store" });
        reconcileDraftConfiguration();
        if (editing) {
            const d = await api("/archives/" + archiveId);
            if (!d.can_edit)
                throw Object.assign(
                    new Error("Anda tidak dapat mengubah arsip ini."),
                    { status: 403 },
                );
            const a = d.archive;
            category.value = a.type.archive_category_id || a.type.category.id;
            form.value = {
                title: a.title,
                archive_type_id: a.archive_type_id || a.type.id,
                document_number: a.document_number || "",
                document_date: a.document_date || "",
                year: a.year,
                unit: a.unit || "",
                description: a.description || "",
                keywords: a.keywords || "",
                metadata: {},
            };
            a.metadata.forEach((v) => {
                if (v.field.active) {
                    let value = v.value;
                    if (v.field.type === "checkbox") {
                        try {
                            value = JSON.parse(value) || [];
                        } catch {
                            value = [];
                        }
                    }
                    form.value.metadata[v.archive_metadata_field_id] = value;
                }
            });
            original.value = JSON.stringify({ category: category.value, form: form.value });
        }
    } catch (e) {
        loadError.value = e;
    } finally {
        loading.value = false;
    }
}
function resetMetadata() {
    form.value.metadata = {};
    metaFiles.value = {};
    clearError("metadata");
    clearError("metadata_files");
    clearError("archive_type_id");
    optionalMetadataOpen.value = false;
}
function resetType() {
    form.value.archive_type_id = "";
    resetMetadata();
}
async function changeType() {
    resetMetadata();
    if (!category.value || !selectedType.value) return;
    // Wait for the document/media sections to reflect the selected type.
    await nextTick();
    const nextSection = completion.value.sections[1];
    if (nextSection) goToSection(nextSection.id, false, "start");
}
function addFiles(chosen) {
    if (busy.value || !chosen.length) return;
    const next = [...files.value];
    for (const file of chosen) {
        if (!next.some((f) => f.name === file.name && f.size === file.size))
            next.push(file);
    }
    const problems = fileSelectionErrors(next, lookups.value.limits);
    if (problems.length) {
        fileError.value = problems.join(" ");
        notify("error", fileError.value);
        return;
    }
    files.value = next;
    fileError.value = "";
    clearError("files");
}
function chooseFiles(event) {
    addFiles(Array.from(event.target.files || []));
    event.target.value = "";
}
function dropFiles(event) {
    dragging.value = false;
    addFiles(Array.from(event.dataTransfer?.files || []));
}
function removeFile(index) {
    files.value.splice(index, 1);
    clearError("files");
    fileError.value = "";
}
function chooseMetadataFile(f, event) {
    const file = event.target.files?.[0];
    if (!file) return;
    const problems = fileSelectionErrors([file], lookups.value.limits);
    if (problems.length) {
        errors.value[`metadata_files.${f.id}`] = problems;
        notify("error", problems.join(" "));
        event.target.value = "";
        return;
    }
    metaFiles.value[f.id] = file;
    clearError(`metadata_files.${f.id}`);
}
function removeMetadataFile(f) {
    delete metaFiles.value[f.id];
    const input = formElement.value?.querySelector(`#meta-${f.id}`);
    if (input) input.value = "";
    clearError(`metadata_files.${f.id}`);
    input?.focus();
}
const scrollBehavior = () =>
    window.matchMedia("(prefers-reduced-motion: reduce)").matches
        ? "instant"
        : "smooth";
async function scrollToOptionalDetails(event) {
    // Pointer focus happens before click; scrolling then can move the click target.
    if (event.type === "focus" && !event.target.matches(":focus-visible")) return;
    const details = event.target.closest("details");
    await nextTick();
    details?.scrollIntoView({ behavior: scrollBehavior(), block: "start" });
}
function toggleOptionalDetails(event) {
    const opened = event.target.open && !optionalOpen.value;
    optionalOpen.value = event.target.open;
    if (opened) scrollToOptionalDetails(event);
}
function goToSection(id, focusInput = false, block = "center") {
    const section = formElement.value?.querySelector("#" + id);
    if (!section) return;
    activeSection.value = id;
    const missing =
        focusInput &&
        Array.from(section.querySelectorAll("input, select, textarea")).find(
            (control) => {
                if (control.disabled) return false;
                const key = control.dataset.errorKey;
                return (
                    !control.validity.valid ||
                    (key &&
                        completion.value.invalidKeys.some(
                            (invalid) =>
                                invalid === key ||
                                invalid.startsWith(key + "."),
                        ))
                );
            },
        );
    const target = missing || section;
    target.closest("details")?.setAttribute("open", "");
    target.focus({ preventScroll: true });
    target.scrollIntoView({ behavior: scrollBehavior(), block });
}
function showInvalid(event) {
    event.target.closest("details")?.setAttribute("open", "");
    activeSection.value =
        event.target.closest("section")?.id || activeSection.value;
}
function clearInputError(event) {
    if (event.target.type === "file") return;
    const key = event.target.dataset.errorKey;
    if (key) clearError(key);
}
function toggle(f, value, checked) {
    const old = Array.isArray(form.value.metadata[f.id])
        ? form.value.metadata[f.id]
        : [];
    form.value.metadata[f.id] = checked
        ? [...old, value]
        : old.filter((x) => x !== value);
    clearError(`metadata.${f.id}`);
}
async function save() {
    if (busy.value) return;
    if (!completion.value.ready && completion.value.nextSection) {
        for (const key of completion.value.invalidKeys) {
            if (errors.value[key]) continue;
            const field = fields.value.find(
                (f) =>
                    key === `metadata.${f.id}` ||
                    key === `metadata_files.${f.id}`,
            );
            const label =
                field?.label ||
                {
                    title: "Judul arsip",
                    year: "Tahun",
                    category: "Kategori",
                    archive_type_id: "Jenis arsip",
                    document_number: "Nomor dokumen",
                    document_date: "Tanggal dokumen",
                    unit: "Unit / bagian",
                    description: "Deskripsi",
                    keywords: "Kata kunci",
                    files: "File dokumen",
                }[key] ||
                "Isian ini";
            errors.value[key] = [
                field?.type === "checkbox"
                    ? `${label}: pilih minimal satu opsi yang tersedia.`
                    : key === "files"
                      ? "Tambahkan minimal satu file dokumen yang sesuai ketentuan."
                      : `${label}: lengkapi dengan nilai yang valid.`,
            ];
        }
        error.value = "Masih ada isian yang perlu dilengkapi atau diperbaiki.";
        notify("error", error.value);
        await nextTick();
        goToSection(completion.value.nextSection, true);
        return;
    }
    busy.value = true;
    error.value = "";
    errors.value = {};
    progress.value = 0;
    try {
        let d;
        if (editing)
            d = await api("/archives/" + archiveId, {
                method: "PUT",
                body: JSON.stringify(payload()),
            });
        else {
            const fd = new FormData();
            Object.entries(payload()).forEach(([k, v]) => {
                if (k !== "metadata" && v !== "" && v != null) fd.append(k, v);
            });
            Object.entries(form.value.metadata).forEach(([k, v]) => {
                if (Array.isArray(v))
                    v.forEach((x) => fd.append(`metadata[${k}][]`, x));
                else if (v != null && v !== "") fd.append(`metadata[${k}]`, v);
            });
            files.value.forEach((f) => fd.append("files[]", f));
            Object.entries(metaFiles.value).forEach(([k, f]) => {
                if (f) fd.append(`metadata_files[${k}]`, f);
            });
            d = await upload("/archives", fd, (p) => (progress.value = p));
        }
        if (props.modal && editing) {
            original.value = JSON.stringify({ category: category.value, form: form.value });
            emit("saved", d.archive);
            return;
        }
        if (props.modal) finishDraft();
        router.push({ path: "/arsip/" + d.archive.id, query: { saved: "1" } });
    } catch (e) {
        error.value = e.message;
        errors.value = e.errors || {};
        optionalOpen.value = true;
        optionalMetadataOpen.value = true;
        await nextTick();
        formElement.value
            ?.querySelector(".form-error")
            ?.scrollIntoView({ behavior: scrollBehavior(), block: "center" });
    } finally {
        busy.value = false;
    }
}
defineExpose({ requestClose: closeForm });
onMounted(load);
</script>
<template>
    <div class="archive-experience" :class="{ 'archive-edit-mode': editing }">
        <RouterLink
            v-if="!modal"
            :to="editing ? '/arsip/' + route.params.id : '/arsip'"
            class="back-link"
            ><Icon name="back" :size="17" />Kembali ke
            {{ editing ? "detail" : "daftar" }} arsip</RouterLink
        >
        <State :loading="loading" :error="loadError" @retry="load" />
        <div v-if="loading || loadError" class="savebar-buttons">
            <button
                type="button"
                class="btn archive-close-button"
                :disabled="busy"
                @click="closeForm"
            >
                <Icon name="close" />{{ editing ? "Batal" : "Tutup form" }}
            </button>
        </div>
        <template v-if="!loading && !loadError">
            <section
                v-if="!editing"
                v-parallax
                class="archive-journey"
                :class="{ 'is-ready': completion.ready }"
                aria-label="Progres pengisian arsip"
            >
                <div class="journey-top">
                    <div class="journey-intro">
                        <h3 class="journey-title">{{ journeyTitle }}</h3>
                    </div>
                </div>
                <div class="journey-meter">
                    <div
                        class="journey-meter-label"
                        role="status"
                        aria-live="polite"
                        aria-atomic="true"
                    >
                        <strong
                            >{{ completion.done }} dari
                            {{ completion.total }} isian lengkap</strong
                        ><span>{{ completion.percent }}%</span>
                    </div>
                    <div
                        class="journey-track"
                        role="progressbar"
                        aria-label="Kelengkapan arsip"
                        :aria-valuenow="completion.percent"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-valuetext="`${completion.done} dari ${completion.total} isian lengkap`"
                    >
                        <span
                            :style="{ width: completion.percent + '%' }"
                        ></span>
                    </div>
                </div>
                <nav
                    class="journey-steps"
                    aria-label="Bagian formulir arsip"
                    :style="{
                        '--journey-step-count': completion.sections.length,
                    }"
                >
                    <button
                        v-for="s in completion.sections"
                        :key="s.id"
                        type="button"
                        class="journey-step"
                        :class="{
                            'is-complete': s.complete,
                            'is-current': activeSection === s.id,
                        }"
                        :aria-current="
                            activeSection === s.id ? 'step' : undefined
                        "
                        :aria-label="'Buka bagian ' + s.label"
                        :disabled="busy"
                        @click="goToSection(s.id)"
                    >
                        <span class="journey-step-icon"><Icon :name="s.complete ? 'check' : s.icon" :size="18" /></span>
                        <span class="journey-step-copy"
                            ><strong>{{ s.label }}</strong
                            ><small>{{
                                s.complete
                                    ? s.total
                                        ? "Lengkap"
                                        : "Opsional"
                                    : s.done + "/" + s.total + " terisi"
                            }}</small></span
                        >
                    </button>
                </nav>
            </section>
            <form
                ref="formElement"
                @submit.prevent="save"
                @input="clearInputError"
                @change="clearInputError"
                @invalid.capture="showInvalid"
                @focusin="
                    activeSection =
                        $event.target.closest('section')?.id || activeSection
                "
                class="archive-form archive-editor archive-experience-form"
                :aria-busy="busy"
            >
                <div class="form-main">
                    <div
                        v-if="error"
                        class="alert error form-error"
                        role="alert"
                        tabindex="-1"
                    >
                        <strong>{{ error }}</strong>
                        <ul v-if="Object.keys(errors).length">
                            <li v-for="(messages, key) in errors" :key="key">
                                {{ messages.join(" ") }}
                            </li>
                        </ul>
                    </div>
                    <fieldset class="archive-inputs" :disabled="busy">
                        <section
                            id="archive-classification"
                            tabindex="-1"
                            class="panel form-panel archive-section section-classification"
                        >
                            <div class="section-title section-title-compact">
                                <span class="step"
                                    ><Icon name="folder" :size="18" /></span>
                                <div>
                                    <h2>Kategori arsip</h2>
                                </div>
                                <span
                                    class="section-completion"
                                    :class="{
                                        'is-complete': sectionStatus(
                                            'archive-classification',
                                        )?.complete,
                                    }"
                                    ><Icon
                                        v-if="
                                            sectionStatus(
                                                'archive-classification',
                                            )?.complete
                                        "
                                        name="check"
                                        :size="13"
                                    />{{
                                        sectionStatus("archive-classification")
                                            ?.done
                                    }}/{{
                                        sectionStatus("archive-classification")
                                            ?.total
                                    }}</span
                                >
                            </div>
                            <div class="form-grid">
                                <label
                                    >Kategori <b>*</b
                                    ><select
                                        v-model="category"
                                        @change="resetType"
                                        :disabled="editing"
                                        required
                                        aria-label="Kategori"
                                        data-error-key="category"
                                    >
                                        <option value="" disabled>
                                            Pilih kategori
                                        </option>
                                        <option
                                            v-for="c in lookups.categories.filter(
                                                (c) => editing || c.active,
                                            )"
                                            :key="c.id"
                                            :value="c.id"
                                        >
                                            {{ c.name }}
                                        </option>
                                        <option
                                            v-for="c in editing
                                                ? []
                                                : lookups.restricted_categories ||
                                                  []"
                                            :key="'restricted-' + c.id"
                                            :value="c.id"
                                            disabled
                                        >
                                            {{ c.name }} — akses terbatas
                                        </option>
                                    </select></label
                                >
                                <label
                                    >Jenis arsip <b>*</b
                                    ><select
                                        v-model="form.archive_type_id"
                                        aria-label="Jenis arsip"
                                        @change="changeType"
                                        :disabled="editing || !category"
                                        required
                                        data-error-key="archive_type_id"
                                    >
                                        <option value="" disabled>
                                            {{
                                                category
                                                    ? "Pilih jenis arsip"
                                                    : "Pilih kategori terlebih dahulu"
                                            }}
                                        </option>
                                        <option
                                            v-for="t in types"
                                            :key="t.id"
                                            :value="t.id"
                                        >
                                            {{ t.name }}
                                        </option></select
                                    ><small class="field-error">{{
                                        fieldError("archive_type_id")
                                    }}</small></label
                                >
                            </div>
                        </section>
                        <section
                            v-if="titleField"
                            id="archive-information"
                            tabindex="-1"
                            class="panel form-panel archive-section section-information"
                        >
                            <div class="section-title">
                                <span class="step"
                                    ><Icon name="file" :size="18" /></span>
                                <div>
                                    <h2>{{ titleField.label }}</h2>
                                    <p>Isian ini diatur oleh Admin.</p>
                                </div>
                                <span
                                    v-if="selectedType"
                                    class="section-completion"
                                    :class="{
                                        'is-complete': sectionStatus(
                                            'archive-information',
                                        )?.complete,
                                    }"
                                    ><Icon
                                        v-if="
                                            sectionStatus('archive-information')
                                                ?.complete
                                        "
                                        name="check"
                                        :size="13"
                                    />{{
                                        sectionStatus("archive-information")
                                            ?.done
                                    }}/{{
                                        sectionStatus("archive-information")
                                            ?.total
                                    }}</span
                                >
                            </div>
                            <div class="form-grid">
                                <label class="full"
                                    ><span class="field-label"
                                        ><Icon name="file" :size="14" />Judul
                                        arsip <b>*</b></span
                                    ><input
                                        v-model="form.title"
                                        :required="titleField.required"
                                        maxlength="255"
                                        placeholder="Contoh: Laporan kegiatan bulanan"
                                        data-error-key="title"
                                    /><small class="field-error">{{
                                        fieldError("title")
                                    }}</small></label
                                >
                                <label v-if="keywordsField" class="full"
                                    ><span class="field-label"
                                        ><Icon name="search" :size="14" />{{
                                            keywordsField.label
                                        }}<b v-if="keywordsField.required"
                                            >*</b
                                        ></span
                                    ><input
                                        v-model="form.keywords"
                                        :required="keywordsField.required"
                                        maxlength="2000"
                                        placeholder="Contoh: evaluasi, rapat koordinasi, triwulan III"
                                        data-error-key="keywords"
                                    /><small
                                        >Pisahkan dengan koma agar arsip mudah
                                        dicari.</small
                                    ><small class="field-error">{{
                                        fieldError("keywords")
                                    }}</small></label
                                >
                                <template v-if="false">
                                    <label
                                    ><span class="field-label"
                                        ><Icon
                                            name="calendar"
                                            :size="14"
                                        />Tahun <b>*</b></span
                                    ><input
                                        type="number"
                                        aria-label="Tahun"
                                        min="1900"
                                        max="2200"
                                        v-model="form.year"
                                        required
                                        data-error-key="year"
                                    /><small class="field-error">{{
                                        fieldError("year")
                                    }}</small></label
                                >
                                    <label
                                    ><span class="field-label"
                                        ><Icon name="users" :size="14" />Unit /
                                        bagian</span
                                    ><input
                                        v-model="form.unit"
                                        maxlength="255"
                                        placeholder="Unit pemilik dokumen"
                                        data-error-key="unit"
                                    /></label>
                                </template>
                            </div>
                            <details
                                v-if="false"
                                class="archive-optional"
                                :open="optionalOpen"
                                @toggle="toggleOptionalDetails"
                            >
                                <summary @focus="scrollToOptionalDetails">
                                    <Icon name="plus" :size="16" /><span
                                        class="optional-summary-copy"
                                        ><strong>Rincian tambahan</strong
                                        ><small
                                            >Opsional · nomor, tanggal,
                                            deskripsi, kata kunci</small
                                        ></span
                                    ><Icon name="down" :size="16" />
                                </summary>
                                <div class="form-grid">
                                    <label
                                        >Nomor dokumen<input
                                            v-model="form.document_number"
                                            maxlength="255"
                                            placeholder="Masukkan nomor dokumen"
                                            data-error-key="document_number"
                                        /><small class="field-error">{{
                                            fieldError("document_number")
                                        }}</small></label
                                    >
                                    <label
                                        >Tanggal dokumen<input
                                            type="date"
                                            aria-label="Tanggal dokumen"
                                            :max="today"
                                            v-model="form.document_date"
                                            data-error-key="document_date"
                                        /><small class="field-hint"
                                            >Isi tanggal yang tertera pada
                                            dokumen.</small
                                        ><small class="field-error">{{
                                            fieldError("document_date")
                                        }}</small></label
                                    >
                                    <label class="full"
                                        >Deskripsi<textarea
                                            v-model="form.description"
                                            rows="3"
                                            maxlength="10000"
                                            placeholder="Jelaskan isi atau konteks dokumen secara singkat"
                                            data-error-key="description"
                                        ></textarea>
                                    </label>
                                    <label class="full"
                                        >Kata kunci<input
                                            v-model="form.keywords"
                                            maxlength="2000"
                                            placeholder="Contoh: evaluasi, rapat koordinasi, triwulan III"
                                            data-error-key="keywords"
                                        /><small
                                            >Pisahkan dengan koma agar arsip
                                            mudah dicari.</small
                                        ></label
                                    >
                                </div>
                            </details>
                        </section>
                        <section
                            v-if="fields.length"
                            id="archive-metadata"
                            tabindex="-1"
                            class="panel form-panel archive-section section-metadata"
                        >
                            <div class="section-title">
                                <span class="step"
                                    ><Icon name="settings" :size="18"
                                /></span>
                                <div>
                                    <h2>Rincian {{ selectedType?.name }}</h2>
                                    <p v-if="isMedia && titleSource">
                                        Arsip multimedia: judul diambil dari «{{
                                            titleSource
                                        }}»<template v-if="dateSource">
                                            dan tanggal dari «{{
                                                dateSource
                                            }}»</template
                                        >.
                                    </p>
                                    <p v-else>
                                        Kolom bertanda * wajib diisi.
                                    </p>
                                </div>
                                <span
                                    class="section-completion"
                                    :class="{
                                        'is-complete':
                                            sectionStatus('archive-metadata')
                                                ?.complete,
                                    }"
                                    ><Icon
                                        v-if="
                                            sectionStatus('archive-metadata')
                                                ?.complete
                                        "
                                        name="check"
                                        :size="13"
                                    />{{
                                        sectionStatus("archive-metadata")?.done
                                    }}/{{
                                        sectionStatus("archive-metadata")?.total
                                    }}</span
                                >
                            </div>
                            <component
                                v-for="group in fieldGroups"
                                :key="String(group.optional)"
                                :is="group.optional ? 'details' : 'div'"
                                :class="
                                    group.optional
                                        ? 'archive-optional'
                                        : 'metadata-required'
                                "
                                :open="
                                    group.optional
                                        ? optionalMetadataOpen
                                        : undefined
                                "
                                @toggle="
                                    group.optional &&
                                    (optionalMetadataOpen = $event.target.open)
                                "
                            >
                                <summary v-if="group.optional">
                                    <Icon name="plus" :size="16" /><span
                                        class="optional-summary-copy"
                                        ><strong>Isian opsional</strong
                                        ><small
                                            >Opsional ·
                                            {{ group.fields.length }} detail
                                            tersedia</small
                                        ></span
                                    ><Icon name="down" :size="16" />
                                </summary>
                                <div class="form-grid">
                                    <div
                                        v-for="f in group.fields"
                                        :key="f.id"
                                        class="metadata-field"
                                        :class="{
                                            'is-complete': metadataComplete(f),
                                            full: [
                                                'textarea',
                                                'checkbox',
                                                'radio',
                                                'file',
                                            ].includes(f.type),
                                        }"
                                    >
                                        <label :for="'meta-' + f.id"
                                            >{{ f.label }}
                                            <b v-if="f.required">*</b
                                            ><span
                                                v-if="metadataComplete(f)"
                                                class="field-complete"
                                                ><Icon
                                                    name="check"
                                                    :size="13" /></span></label
                                        ><textarea
                                            v-if="f.type === 'textarea'"
                                            :id="'meta-' + f.id"
                                            v-model="form.metadata[f.id]"
                                            :required="f.required"
                                            :data-error-key="'metadata.' + f.id"
                                            :aria-invalid="
                                                Boolean(
                                                    fieldError(
                                                        'metadata.' + f.id,
                                                    ),
                                                )
                                            "
                                            :aria-describedby="
                                                'meta-error-' + f.id
                                            "
                                            rows="3"
                                        ></textarea
                                        ><select
                                            v-else-if="f.type === 'select'"
                                            :id="'meta-' + f.id"
                                            v-model="form.metadata[f.id]"
                                            :required="f.required"
                                            :data-error-key="'metadata.' + f.id"
                                            :aria-invalid="
                                                Boolean(
                                                    fieldError(
                                                        'metadata.' + f.id,
                                                    ),
                                                )
                                            "
                                            :aria-describedby="
                                                'meta-error-' + f.id
                                            "
                                        >
                                            <option value="">
                                                Pilih
                                                {{ f.label.toLowerCase() }}
                                            </option>
                                            <option
                                                v-for="o in f.options"
                                                :value="o"
                                            >
                                                {{ o }}
                                            </option>
                                        </select>
                                        <div
                                            v-else-if="
                                                ['checkbox', 'radio'].includes(
                                                    f.type,
                                                )
                                            "
                                            class="choice-group"
                                            :role="
                                                f.type === 'radio'
                                                    ? 'radiogroup'
                                                    : 'group'
                                            "
                                            :aria-label="f.label"
                                            :aria-required="f.required"
                                            :aria-invalid="
                                                Boolean(
                                                    fieldError(
                                                        'metadata.' + f.id,
                                                    ),
                                                )
                                            "
                                            :aria-describedby="
                                                'meta-error-' + f.id
                                            "
                                        >
                                            <label
                                                v-for="o in f.options"
                                                class="choice"
                                                ><input
                                                    v-if="f.type === 'radio'"
                                                    type="radio"
                                                    :name="'meta-' + f.id"
                                                    :value="o"
                                                    v-model="
                                                        form.metadata[f.id]
                                                    "
                                                    :required="f.required"
                                                    :data-error-key="
                                                        'metadata.' + f.id
                                                    "
                                                    :aria-invalid="
                                                        Boolean(
                                                            fieldError(
                                                                'metadata.' +
                                                                    f.id,
                                                            ),
                                                        )
                                                    "
                                                    :aria-describedby="
                                                        'meta-error-' + f.id
                                                    "
                                                /><input
                                                    v-else
                                                    type="checkbox"
                                                    :data-error-key="
                                                        'metadata.' + f.id
                                                    "
                                                    :checked="
                                                        form.metadata[
                                                            f.id
                                                        ]?.includes(o)
                                                    "
                                                    @change="
                                                        toggle(
                                                            f,
                                                            o,
                                                            $event.target
                                                                .checked,
                                                        )
                                                    "
                                                />{{ o }}</label
                                            >
                                        </div>
                                        <template v-else-if="f.type === 'file'"
                                            ><p v-if="editing" class="muted">
                                                Lampiran tersimpan
                                                dipertahankan. Penggantian file
                                                tersedia pada rilis versioning
                                                berikutnya.
                                            </p>
                                            <input
                                                v-else
                                                type="file"
                                                :data-error-key="
                                                    'metadata_files.' + f.id
                                                "
                                                :aria-invalid="
                                                    Boolean(
                                                        fieldError(
                                                            'metadata_files.' +
                                                                f.id,
                                                        ),
                                                    )
                                                "
                                                :aria-describedby="
                                                    'meta-error-' + f.id
                                                "
                                                :id="'meta-' + f.id"
                                                accept=".pdf,.jpg,.jpeg,.png,.webp,.mp4,.docx,.xlsx,.pptx"
                                                :required="
                                                    f.required &&
                                                    !metaFiles[f.id]
                                                "
                                                @change="
                                                    chooseMetadataFile(
                                                        f,
                                                        $event,
                                                    )
                                                " /><small
                                                v-if="metaFiles[f.id]"
                                                class="selected-file"
                                                ><Icon name="file" /><span>{{
                                                    metaFiles[f.id].name
                                                }}</span
                                                ><button
                                                    type="button"
                                                    class="file-remove icon-btn"
                                                    :aria-label="
                                                        'Hapus lampiran ' +
                                                        f.label
                                                    "
                                                    @click="
                                                        removeMetadataFile(f)
                                                    "
                                                >
                                                    <Icon
                                                        name="close"
                                                        :size="16"
                                                    /></button></small></template
                                        ><input
                                            v-else
                                            :id="'meta-' + f.id"
                                            :type="
                                                {
                                                    datetime: 'datetime-local',
                                                    number: 'number',
                                                    date: 'date',
                                                    url: 'url',
                                                }[f.type] || 'text'
                                            "
                                            :step="
                                                f.type === 'number'
                                                    ? 'any'
                                                    : undefined
                                            "
                                            :max="isMedia && f.id === dateSourceFieldId ? today : undefined"
                                            v-model="form.metadata[f.id]"
                                            :required="f.required"
                                            :data-error-key="'metadata.' + f.id"
                                            :aria-invalid="
                                                Boolean(
                                                    fieldError(
                                                        'metadata.' + f.id,
                                                    ),
                                                )
                                            "
                                            :aria-describedby="
                                                'meta-error-' + f.id
                                            "
                                        /><small
                                            :id="'meta-error-' + f.id"
                                            class="field-error"
                                            >{{
                                                fieldError(
                                                    (f.type === "file"
                                                        ? "metadata_files."
                                                        : "metadata.") + f.id,
                                                )
                                            }}</small
                                        >
                                    </div>
                                </div>
                            </component>
                        </section>
                        <section
                            v-if="false"
                            id="archive-files"
                            tabindex="-1"
                            class="panel form-panel archive-section section-files"
                        >
                            <div class="section-title section-title-compact">
                                <span class="step"
                                    ><Icon name="upload" :size="18" /></span>
                                <div>
                                    <h2>File dokumen</h2>
                                </div>
                                <span
                                    class="section-completion"
                                    :class="{
                                        'is-complete':
                                            sectionStatus('archive-files')
                                                ?.complete,
                                    }"
                                    ><Icon
                                        v-if="
                                            sectionStatus('archive-files')
                                                ?.complete
                                        "
                                        name="check"
                                        :size="13"
                                    />{{ files.length }} file</span
                                >
                            </div>
                            <label
                                class="upload-area archive-dropzone"
                                :class="{
                                    'is-dragging': dragging,
                                    'has-files': files.length,
                                }"
                                @dragover.prevent="dragging = true"
                                @dragleave.self="dragging = false"
                                @drop.prevent="dropFiles"
                            >
                                <span class="upload-orbit"
                                    ><Icon
                                        :name="
                                            files.length ? 'check' : 'upload'
                                        "
                                        :size="28"
                                /></span>
                                <strong>{{
                                    dragging
                                        ? "Lepaskan file di sini"
                                        : files.length
                                          ? "Tambahkan file lainnya"
                                          : "Tarik file ke sini, atau pilih dari perangkat"
                                }}</strong>
                                <span class="upload-choose"
                                    ><Icon name="plus" :size="15" />Pilih
                                    file</span
                                >
                                <span
                                    >PDF, JPG, PNG, WEBP, MP4, DOCX, XLSX,
                                    PPTX</span
                                ><small
                                    >Maks.
                                    {{
                                        bytes(lookups.limits.max_file_kb * 1024)
                                    }}
                                    per file ·
                                    {{ lookups.limits.max_files }} file
                                    utama</small
                                >
                                <input
                                    class="archive-file-input"
                                    type="file"
                                    multiple
                                    :required="!files.length"
                                    accept=".pdf,.jpg,.jpeg,.png,.webp,.mp4,.docx,.xlsx,.pptx"
                                    @change="chooseFiles"
                                    data-error-key="files"
                                    aria-label="File dokumen"
                                />
                            </label>
                            <p
                                v-if="fileError"
                                class="archive-file-error field-error"
                                role="alert"
                            >
                                {{ fileError }}
                            </p>
                            <div
                                v-for="(f, i) in files"
                                :key="`${f.name}-${f.size}-${f.lastModified}`"
                                class="selected-file archive-file-row"
                            >
                                <span class="file-kind"
                                    ><Icon name="file" :size="20"
                                /></span>
                                <div class="file-details">
                                    <strong>{{ f.name }}</strong
                                    ><small
                                        >{{ bytes(f.size) }} · Siap
                                        diunggah</small
                                    >
                                </div>
                                <button
                                    class="file-remove icon-btn"
                                    type="button"
                                    :aria-label="'Hapus file ' + f.name"
                                    @click="removeFile(i)"
                                >
                                    <Icon name="close" :size="17" />
                                </button>
                            </div>
                            <small class="field-error">{{
                                fieldError("files")
                            }}</small>
                        </section>
                    </fieldset>
                    <div v-if="discardOpen" class="edit-discard" role="alert">
                        <p>Perubahan belum disimpan.</p>
                        <div>
                            <button type="button" class="btn" @click="discardOpen = false">Lanjut edit</button>
                            <button type="button" class="btn danger-light" @click="finishClose">Buang perubahan</button>
                        </div>
                    </div>
                    <div class="form-actions archive-savebar">
                        <div
                            v-if="busy"
                            class="savebar-status"
                            role="status"
                            aria-live="polite"
                            aria-atomic="true"
                        >
                            <Icon
                                name="loader"
                                :size="20"
                                class="is-spinning"
                            />
                            <div>
                                <strong>{{
                                    progress === 100
                                        ? "Memvalidasi dan menyimpan…"
                                        : editing
                                          ? "Menyimpan perubahan…"
                                          : "Mengunggah " + progress + "%"
                                }}</strong>
                                <p>Tunggu sebentar, arsip sedang diproses.</p>
                            </div>
                        </div>
                        <div class="savebar-buttons">
                            <button
                                type="button"
                                class="btn archive-close-button"
                                :disabled="busy"
                                @click="closeForm"
                            >
                                <Icon name="close" />{{ editing ? "Batal" : "Tutup form" }}
                            </button>
                            <button
                                class="btn primary"
                                :class="{ 'is-ready': completion.ready }"
                                :disabled="busy"
                            >
                                <Icon
                                    :name="
                                        busy
                                            ? 'loader'
                                            : completion.ready
                                              ? 'check'
                                              : 'upload'
                                    "
                                    :class="{ 'is-spinning': busy }"
                                />{{
                                    busy
                                        ? "Menyimpan…"
                                        : editing
                                          ? "Simpan perubahan"
                                          : "Simpan arsip"
                                }}
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </template>
    </div>
</template>
