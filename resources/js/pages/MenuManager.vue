<script setup>
import { computed, onMounted, ref } from "vue";
import { api, session } from "../api";
import Icon from "../components/Icon.vue";
import MechanicalTransition from "../components/MechanicalTransition.vue";
import State from "../components/State.vue";
import { loadMenu } from "../stores/menu";
import { notify } from "../stores/notice";

const KIND_LABEL = { page: 'Halaman aplikasi', group: 'Grup menu', categories: 'Kategori otomatis', url: 'Tautan luar' };
const showPreview = ref(false);
const features = ref([]);
const categories = ref([]);
const categoryEditing = ref(null);
const categoryRoles = ref([]);
function editCategory(category) {
    categoryEditing.value = category;
    categoryRoles.value = [...(category.roles ?? category.effective_roles)];
    formError.value = "";
}
async function saveCategoryRoles() {
    if (saving.value) return;
    saving.value = true;
    formError.value = "";
    try {
        await api(`/menus/categories/${categoryEditing.value.id}`, {
            method: "PUT", body: JSON.stringify({ roles: categoryRoles.value }),
        });
        await after("Akses kategori diperbarui.");
        categoryEditing.value = null;
    } catch (e) {
        formError.value = e.message;
    } finally {
        saving.value = false;
    }
}
const featureEditing = ref(null);
const featureRoles = ref([]);
function editFeature(feature) {
    featureEditing.value = feature;
    featureRoles.value = [...feature.roles];
    formError.value = "";
}
async function saveFeature() {
    if (saving.value) return;
    saving.value = true;
    formError.value = "";
    try {
        await api('/features/' + featureEditing.value.permission, {
            method: 'PUT', body: JSON.stringify({ roles: featureRoles.value }),
        });
        const me = await api('/me');
        session.permissions = me.permissions;
        await after("Akses fitur diperbarui.");
        featureEditing.value = null;
    } catch (e) {
        formError.value = e.message;
    } finally {
        saving.value = false;
    }
}
const collapsedGroups = ref(new Set());
let groupsInitialized = false;
function toggleGroup(id) {
    const next = new Set(collapsedGroups.value);
    next.has(id) ? next.delete(id) : next.add(id);
    collapsedGroups.value = next;
}
const moving = ref(false);
const currentItem = computed(() => items.value.find(item => item.id === editing.value));
const siblings = computed(() => currentItem.value?.parent_id ? childrenOf(currentItem.value.parent_id) : tops.value);
const position = computed(() => siblings.value.findIndex(item => item.id === editing.value));
const previews = ref({}),
    previewRole = ref("Pelihat");
const items = ref([]),
    pages = ref([]),
    icons = ref([]),
    roles = ref([]),
    loading = ref(true),
    error = ref(null),
    saving = ref(false),
    formError = ref(""),
    errors = ref({}),
    editing = ref(null),
    form = ref(blank());

function blank() {
    return {
        kind: "page",
        page: "",
        url: "",
        label: "",
        description: "",
        icon: "file",
        parent_id: "",
        roles: [],
        active: true,
    };
}

const tops = computed(() =>
    items.value
        .filter((i) => !i.parent_id)
        .sort((a, b) => a.sort_order - b.sort_order),
);
const childrenOf = (id) =>
    items.value
        .filter((i) => i.parent_id === id)
        .sort((a, b) => a.sort_order - b.sort_order);
const childCount = (id) => {
    const children = childrenOf(id);
    return children.some((c) => c.kind === "categories")
        ? children.filter((c) => c.kind !== "categories").length + categories.value.length
        : children.length;
};
const groups = computed(() =>
    tops.value.filter((i) => i.kind === "group" && i.id !== editing.value),
);
const pageOf = (key) => pages.value.find((p) => p.key === key);
const destination = (item) =>
    item.kind === "page"
        ? pageOf(item.page)?.path
        : item.kind === "url"
          ? item.url
          : item.kind === "categories"
            ? "Kategori arsip yang dapat diakses"
            : `${childrenOf(item.id).length} submenu`;
const visibility = (item) => {
    if (!item.active) return "Disembunyikan";
    const effective = item.effective_roles || [];
    return effective.length ? effective.join(", ") : "Tidak terlihat untuk peran mana pun";
};
function availableRoles(item) {
    const allowed = item.kind === 'page' ? pageOf(item.page)?.allowed_roles || [] : roles.value;
    const parent = items.value.find(entry => entry.id === item.parent_id);
    return allowed.filter(role => !parent || parent.roles == null || parent.roles.includes(role));
}
const eligibleRoles = computed(() => availableRoles(form.value));

async function load() {
    error.value = null;
    try {
        const d = await api("/menus");
        items.value = d.items;
        features.value = d.features;
        categories.value = d.categories;
        if (!groupsInitialized) {
            collapsedGroups.value = new Set(d.items.filter(item => item.kind === 'group').map(item => item.id));
            groupsInitialized = true;
        }
        previews.value = d.previews;
        pages.value = d.pages;
        icons.value = d.icons;
        roles.value = d.roles;
    } catch (e) {
        error.value = e;
    } finally {
        loading.value = false;
    }
}

function closeEditor() {
    if (saving.value || moving.value) return;
    editing.value = null;
    formError.value = "";
    errors.value = {};
}
function startEdit(item) {
    editing.value = item.id;
    form.value = {
        kind: item.kind,
        page: item.page || "",
        url: item.url || "",
        label: item.label,
        description: item.description || "",
        icon: item.icon,
        parent_id: item.parent_id || "",
        roles: item.active ? (item.roles ?? availableRoles(item)).filter(role => availableRoles(item).includes(role)) : [],
        active: item.active,
    };
    formError.value = "";
    errors.value = {};
}

async function after(message) {
    notify("success", message);
    await load();
    await loadMenu();
}

async function save() {
    if (editing.value === null || moving.value || saving.value) return;
    saving.value = true;
    formError.value = "";
    errors.value = {};
    try {
        const body = JSON.stringify({
            ...form.value,
            active: form.value.roles.length > 0,
            parent_id: form.value.parent_id || null,
        });
        await api(`/menus/${editing.value}`, { method: "PUT", body });
        await after("Menu diperbarui.");
        editing.value = null;
    } catch (e) {
        formError.value = e.message;
        errors.value = e.errors || {};
    } finally {
        saving.value = false;
    }
}

async function move(item, step) {
    if (moving.value || saving.value) return;
    const siblings = item.parent_id ? childrenOf(item.parent_id) : tops.value;
    const index = siblings.findIndex((s) => s.id === item.id);
    const target = index + step;
    if (target < 0 || target >= siblings.length) return;
    const ids = siblings.map((s) => s.id);
    [ids[index], ids[target]] = [ids[target], ids[index]];
    moving.value = true;
    try {
        await api("/menus/reorder", {
            method: "POST",
            body: JSON.stringify({ ids }),
        });
        await after("Urutan menu disimpan.");
    } catch (e) {
        formError.value = e.message;
    } finally {
        moving.value = false;
    }
}

async function remove(item) {
    const extra =
        item.kind === "group" && childrenOf(item.id).length
            ? " beserta seluruh isinya"
            : "";
    if (!confirm(`Hapus menu "${item.label}"${extra}?`)) return;
    try {
        await api(`/menus/${item.id}`, { method: "DELETE" });
        if (editing.value === item.id) closeEditor();
        await after("Menu dihapus.");
    } catch (e) {
    }
}

onMounted(load);
</script>

<template>
    <State :loading="loading" :error="error" @retry="load" />
    <div v-if="!loading && !error" class="menu-manager">
        <section v-parallax class="panel menu-tree" aria-label="Akses Menu">
            <div class="menu-access-summary">
                <div class="menu-summary-heading"><div><h2>Akses menu</h2></div><div class="menu-toolbar"><button type="button" class="btn compact" aria-haspopup="dialog" @click="showPreview = true"><Icon name="eye" :size="16" />Menu pengguna</button></div></div>

            </div>
            <div class="menu-columns" aria-hidden="true"><span>Menu</span><span>Akses</span><span>Aksi</span></div>
            <ol class="tree">
                <li v-for="(item, i) in tops" :key="item.id">
                    <div
                        v-parallax class="tree-row"
                        :class="{
                            muted: !item.active,
                            editing: editing === item.id,
                            'is-group': item.kind === 'group',
                        }"
                    >
                        
                        <span class="row-text">
                            <button v-if="item.kind === 'group'" type="button" class="group-toggle"
                                :aria-expanded="!collapsedGroups.has(item.id)" :aria-controls="`menu-group-${item.id}`"
                                @click="toggleGroup(item.id)">
                                <Icon name="right" :size="15" /><strong>{{ item.label }}</strong><span class="menu-count">{{ childCount(item.id) }}</span>
                            </button>
                            <strong v-else>{{ item.label }}</strong>
                        </span>
                        <span class="row-access">{{ visibility(item) }}</span>
                        <span class="row-actions"><button type="button" class="menu-configure" :aria-label="'Atur ' + item.label" @click="startEdit(item)">Atur</button></span>
                    </div>
                    <div v-if="item.kind === 'group'" :id="`menu-group-${item.id}`" class="group-collapse" :class="{ collapsed: collapsedGroups.has(item.id) }" :inert="collapsedGroups.has(item.id)" :aria-hidden="collapsedGroups.has(item.id)">
                    <div class="group-collapse-inner">
                    <ol class="tree-children">
                        <li
                            v-for="(child, j) in childrenOf(item.id).filter(c => c.kind !== 'categories')"
                            :key="child.id"
                        >
                            <div
                                v-parallax class="tree-row"
                                :class="{
                                    muted: !child.active,
                                    editing: editing === child.id,
                                }"
                            >

                                <span class="row-text"><strong>{{ child.label }}</strong></span>
                                <span class="row-access">{{ visibility(child) }}</span>
                                <span class="row-actions"><button type="button" class="menu-configure" :aria-label="'Atur ' + child.label" @click="startEdit(child)">Atur</button></span>
                            </div>
                        </li>
                        <li
                            v-for="category in (childrenOf(item.id).some(c => c.kind === 'categories') ? categories : [])"
                            :key="'kategori-' + category.id"
                        >
                            <div
                                v-parallax class="tree-row"
                                :class="{
                                    muted: !category.active,
                                    editing: categoryEditing?.id === category.id,
                                }"
                            >
                                <span class="row-text"><strong>{{ category.name }}</strong></span>
                                <span class="row-access">{{ visibility(category) }}</span>
                                <span class="row-actions"><button type="button" class="menu-configure" :aria-label="'Atur akses ' + category.name" @click="editCategory(category)">Atur</button></span>
                            </div>
                        </li>

                    </ol>
                    </div></div>
                </li>
            </ol>
        </section>

        <section class="panel menu-tree feature-access" aria-label="Akses fitur">
            <div class="menu-summary-heading"><h2>Akses fitur</h2></div>
            <div v-for="feature in features" :key="feature.permission" class="tree-row">
                <span class="row-text"><strong>{{ feature.label }}</strong></span>
                <span class="row-access">{{ feature.roles.length ? feature.roles.join(', ') : 'Tidak aktif' }}</span>
                <span class="row-actions"><button type="button" class="menu-configure" :aria-label="'Atur akses ' + feature.label" @click="editFeature(feature)">Atur</button></span>
            </div>
        </section>
        <MechanicalTransition kind="popup">
            <div v-if="featureEditing" class="modal-backdrop" @click.self="!saving && (featureEditing = null)" @keydown.esc="!saving && (featureEditing = null)">
                <form class="modal feature-access-modal" role="dialog" aria-modal="true" aria-labelledby="feature-title" v-focus-trap @submit.prevent="saveFeature">
                    <div class="panel-heading"><h2 id="feature-title">Akses {{ featureEditing.label.toLowerCase() }}</h2><button type="button" class="icon-btn" aria-label="Tutup akses fitur" :disabled="saving" @click="featureEditing = null"><Icon name="close" /></button></div>
                    <fieldset class="role-picker"><legend>{{ featureEditing.action }}</legend>
                        <label v-for="role in featureEditing.allowed_roles" :key="role" class="choice"><input v-model="featureRoles" type="checkbox" :value="role" :disabled="saving" />{{ role }}</label>
                    </fieldset>
                    <div class="form-actions"><button type="button" class="btn" :disabled="saving" @click="featureEditing = null">Batal</button><button class="btn primary" :disabled="saving">{{ saving ? 'Menyimpan…' : 'Simpan' }}</button></div>
                </form>
            </div>
        </MechanicalTransition>
        <MechanicalTransition kind="popup">
            <div v-if="categoryEditing" class="modal-backdrop" @click.self="!saving && (categoryEditing = null)" @keydown.esc="!saving && (categoryEditing = null)">
                <form class="modal feature-access-modal" role="dialog" aria-modal="true" aria-labelledby="category-access-title" v-focus-trap @submit.prevent="saveCategoryRoles">
                    <div class="panel-heading"><h2 id="category-access-title">Akses kategori {{ categoryEditing.name }}</h2><button type="button" class="icon-btn" aria-label="Tutup akses kategori" :disabled="saving" @click="categoryEditing = null"><Icon name="close" /></button></div>
                    <fieldset class="role-picker"><legend>Terlihat untuk</legend>
                        <label v-for="role in roles" :key="role" class="choice"><input v-model="categoryRoles" type="checkbox" :value="role" :disabled="saving" />{{ role }}</label>
                    </fieldset>
                    <div class="form-actions"><button type="button" class="btn" :disabled="saving" @click="categoryEditing = null">Batal</button><button class="btn primary" :disabled="saving">{{ saving ? 'Menyimpan…' : 'Simpan' }}</button></div>
                </form>
            </div>
        </MechanicalTransition>

                <MechanicalTransition kind="popup">
            <div v-if="showPreview" class="modal-backdrop" @click.self="showPreview = false" @keydown.esc="showPreview = false">
                <section v-parallax class="modal menu-preview-modal" role="dialog" aria-modal="true" aria-labelledby="menu-preview-title" v-focus-trap>
                    <div class="panel-heading"><h2 id="menu-preview-title">Menu pengguna</h2><button type="button" class="icon-btn" aria-label="Tutup menu pengguna" @click="showPreview = false"><Icon name="close" /></button></div>
                <label>Pengguna
                    <select v-model="previewRole" aria-label="Pengguna"><option v-for="role in roles" :key="role" :value="role">{{ role }}</option></select>
                </label>
                <div class="menu-role-preview" aria-live="polite">
                    <p v-if="!previews[previewRole]?.length">Tidak ada menu yang terlihat.</p>
                    <div v-for="entry in previews[previewRole] || []" :key="entry.id" class="preview-entry">
                        <strong><Icon :name="entry.icon || 'folder'" :size="15" />{{ entry.label }}</strong>
                        <ul v-if="entry.children"><li v-for="child in entry.children" :key="child.id">{{ child.label }}</li></ul>
                    </div>
                </div>
                </section></div></MechanicalTransition>
        <MechanicalTransition kind="popup">
        <div v-if="editing !== null" class="modal-backdrop" @click.self="closeEditor" @keydown.esc="closeEditor">
        <form v-parallax class="modal menu-form" role="dialog" aria-modal="true" aria-labelledby="menu-edit-title" v-focus-trap @submit.prevent="save">
            <div class="panel-heading"><h2 id="menu-edit-title">Ubah {{ items.find(item => item.id === editing)?.label }}</h2><button type="button" class="icon-btn" aria-label="Tutup pengaturan menu" :disabled="saving || moving" @click="closeEditor"><Icon name="close" /></button></div>

            <p class="menu-destination">{{ KIND_LABEL[form.kind] }} · {{ currentItem ? destination(currentItem) : '' }}</p>
            <div class="form-grid">
                <label
                    >Label <b>*</b>
                    <input
                        v-model="form.label"
                        required
                        maxlength="60"
                    />
                </label>
                <label
                    >Letak
                    <select
                        v-model="form.parent_id"
                        :disabled="form.kind === 'group'"
                    >
                        <option value="">Menu utama</option>
                        <option v-for="g in groups" :key="g.id" :value="g.id">
                            Di dalam grup {{ g.label }}
                        </option>
                    </select>
                </label>
                <label class="full"
                    >Keterangan
                    <input
                        v-model="form.description"
                        maxlength="120"
                        placeholder="Muncul saat kursor diarahkan ke menu"
                    />
                </label>
            </div>

            <details class="menu-extra"><summary>Ganti ikon</summary><fieldset class="icon-picker">
                <legend>Ikon</legend>
                <label
                    v-for="icon in icons"
                    :key="icon"
                    class="icon-option"
                    :class="{ chosen: form.icon === icon }"
                    :title="icon"
                >
                    <input
                        v-model="form.icon"
                        type="radio"
                        name="icon"
                        :value="icon"
                        :aria-label="'Ikon ' + icon"
                    />
                    <Icon :name="icon" :size="18" />
                </label>
            </fieldset></details>

            <fieldset class="role-picker">
                <legend>Terlihat untuk</legend>
                <label v-for="role in roles" :key="role" class="choice">
                    <input
                        v-model="form.roles"
                        type="checkbox"
                        :value="role"
                        :disabled="!eligibleRoles.includes(role) && !form.roles.includes(role)"
                    />{{ role }}
                </label>
            </fieldset>

            <div class="menu-order"><div><strong>Urutan menu</strong><small>{{ position + 1 }} dari {{ siblings.length }} · perubahan langsung tersimpan</small></div><div class="button-group"><button type="button" class="btn compact" :disabled="position <= 0 || moving || saving" @click="move(currentItem, -1)">Naik</button><button type="button" class="btn compact" :disabled="position >= siblings.length - 1 || moving || saving" @click="move(currentItem, 1)">Turun</button></div></div>
            <details class="menu-extra"><summary>Hapus menu</summary><p>Menu akan dihapus dari navigasi.</p><button type="button" class="btn danger-light" :disabled="saving || moving" @click="remove(currentItem)">Hapus menu ini</button></details>
            <div class="form-actions">
                <button
                    v-if="editing"
                    type="button"
                    class="btn"
                    @click="closeEditor()"
                >
                    Batal
                </button>
                <button class="btn primary" :disabled="saving || moving">
                    <Icon name="check" />{{
                        saving ? "Menyimpan…" : "Simpan menu"
                    }}
                </button>
            </div>
        </form>
        </div>
        </MechanicalTransition>
    </div>
</template>

<style scoped>
.menu-access-summary { padding: 14px; margin-bottom: 12px; border-bottom: 1px solid var(--archive-tone-9); }
.menu-access-summary h2 { font-size: 16px; margin: 0 0 8px; }
.menu-access-summary p { font-size: 12px; color: var(--archive-tone-3); line-height: 1.6; }
.menu-role-preview { margin-top: 14px; padding: 14px; border-radius: 10px; background: var(--archive-tone-10); }
.preview-entry + .preview-entry { margin-top: 10px; }
.preview-entry strong { display: flex; gap: 8px; align-items: center; font-size: 12px; }
.preview-entry ul { margin: 6px 0 0 23px; padding-left: 12px; font-size: 12px; color: var(--archive-tone-3); }
.preview-entry li { margin-top: 5px; }
.role-picker .choice:has(input:disabled) { opacity: .55; }
.menu-manager {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 18px;
    align-items: start;
}
.menu-manager.is-editing { grid-template-columns: minmax(0, 1.15fr) minmax(320px, 0.85fr); }
.menu-tree {
    padding: 10px;
    border-radius: 12px;
}
.tree,
.tree-children {
    margin: 0;
    padding: 0;
    list-style: none;
}
.tree > li + li {
    margin-top: 6px;
    padding-top: 6px;
    border-top: 1px solid var(--archive-tone-9);
}
.tree-children {
    margin: 4px 0 4px 26px;
    padding-left: 12px;
    border-left: 2px solid var(--archive-tone-9);
}
.tree-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px 10px;
    border-radius: 10px;
    transition: background-color 140ms ease;
}
.tree-row:hover,
.tree-row.editing {
    background: var(--archive-tone-10);
}
.tree-row.muted {
    opacity: 0.55;
}
.row-icon {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: var(--archive-tone-10);
    color: var(--archive-tone-4);
}
.row-text {
    display: grid;
    min-width: 0;
    flex: 1;
}
.row-text strong {
    font-size: 13.5px;
    color: var(--archive-tone-2);
}
.row-text small {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: normal;
    font-size: 11.5px;
    color: var(--archive-tone-3);
}
.row-actions {
    display: flex;
    gap: 2px;
    flex-shrink: 0;
}
.row-actions .icon-btn {
    width: 32px;
    height: 32px;
}
.add-child {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin: 4px 0 2px;
    padding: 6px 10px;
    border: 1px dashed var(--archive-tone-8);
    border-radius: 8px;
    background: transparent;
    font: inherit;
    font-size: 12px;
    color: var(--archive-tone-4);
    cursor: pointer;
}
.add-child:hover {
    background: var(--archive-tone-10);
}
.menu-form {
    width: min(560px, calc(100vw - 32px));
    max-height: calc(100dvh - 48px);
    overflow-y: auto;
    display: grid;
    gap: 14px;
    padding: 18px 20px;
    border-radius: 12px;
}
.menu-form h2 {
    font-size: 15px;
}
fieldset {
    margin: 0;
    padding: 0;
    border: 0;
}
legend {
    margin-bottom: 8px;
    font-size: 12px;
    font-weight: 600;
    color: var(--archive-tone-3);
}
.kind-picker {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}
.kind-option {
    position: relative;
    display: grid;
    gap: 2px;
    padding: 10px 12px;
    border: 1px solid var(--archive-tone-9);
    border-radius: 10px;
    cursor: pointer;
    transition:
        border-color 140ms ease,
        background-color 140ms ease;
}
.kind-option input {
    position: absolute;
    opacity: 0;
}
.kind-option strong {
    font-size: 12.5px;
    color: var(--archive-tone-2);
}
.kind-option small {
    font-size: 11px;
    color: var(--archive-tone-3);
}
.kind-option.chosen {
    border-color: var(--archive-tone-4);
    background: var(--archive-tone-10);
}
.kind-option:has(input:focus-visible),
.icon-option:has(input:focus-visible) {
    outline: 3px solid var(--archive-tone-8);
    outline-offset: 2px;
}
.icon-picker {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}
.icon-picker legend {
    width: 100%;
}
.icon-option {
    position: relative;
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border: 1px solid var(--archive-tone-9);
    border-radius: 9px;
    color: var(--archive-tone-3);
    cursor: pointer;
}
.icon-option input {
    position: absolute;
    opacity: 0;
}
.icon-option.chosen {
    border-color: var(--archive-tone-4);
    background: var(--archive-tone-4);
    color: #fff;
}
.role-picker {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 16px;
}
.role-picker legend {
    width: 100%;
}
.role-picker small {
    width: 100%;
    font-size: 11.5px;
    color: var(--archive-tone-3);
}
@media (max-width: 960px) {
    .menu-manager, .menu-manager.is-editing {
        grid-template-columns: minmax(0, 1fr);
    }

}
.menu-summary-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; }
.menu-summary-heading p { margin: 4px 0 0; }
.menu-destination { margin: 0; color: var(--archive-tone-3); font-size: 12px; overflow-wrap: anywhere; }
@media (max-width: 600px) {
    .menu-summary-heading { align-items: flex-start; flex-direction: column; }
    .tree-row { flex-wrap: wrap; }
    .row-actions { margin-left: auto; }
    .row-text { flex-basis: calc(100% - 48px); }
}

.menu-tree { padding: 20px 24px; position: relative; }
.menu-access-summary { padding: 0 0 20px; margin-bottom: 8px; }
.tree-row { position: relative; min-height: 70px; padding: 14px 16px; border-radius: 10px; isolation: isolate; }
.tree-row::before { content: ''; position: absolute; inset: 0; border-radius: inherit; background: radial-gradient(ellipse at var(--surface-light-x, 50%) 40%, var(--archive-tone-9), var(--archive-tone-10)); opacity: 0; transform: translate3d(calc(var(--surface-x, 0px) * .12), calc(var(--surface-y, 0px) * .12), 0); transition: opacity 200ms ease; z-index: -1; pointer-events: none; }
.tree-row:hover { background: transparent; }
.tree-row:hover::before, .tree-row:focus-within::before { opacity: 1; }
.row-text { gap: 5px; }
.row-text strong { font-size: 14px; font-weight: 650; }
.row-text small { font-size: 11px; color: var(--archive-tone-3); }
.tree-children { margin-left: 16px; padding-left: 14px; border-left: 1px solid var(--archive-tone-9); }
.menu-configure { padding: 8px 15px; border: 1px solid var(--archive-tone-9); border-radius: 8px; background: white; color: var(--archive-tone-3); font: inherit; font-size: 12px; cursor: pointer; transition: background 180ms, border-color 180ms, box-shadow 180ms; }
.menu-configure:hover { border-color: var(--archive-tone-7); background: var(--archive-tone-10); box-shadow: 0 3px 10px color-mix(in srgb, var(--archive-tone-3) 4.7%, transparent); }
.menu-configure:focus-visible, .menu-extra summary:focus-visible { outline: 2px solid var(--archive-tone-5); outline-offset: 3px; }
.menu-extra { border-top: 1px solid var(--archive-tone-9); padding-top: 12px; }
.menu-extra summary { cursor: pointer; color: var(--archive-tone-3); font-size: 12px; }
.menu-extra[open] summary { margin-bottom: 14px; }
.menu-order { display: flex; align-items: center; justify-content: space-between; gap: 12px; border-top: 1px solid var(--archive-tone-9); padding-top: 14px; }
.menu-order strong { font-size: 12px; }
.menu-order small { display: block; font-size: 10px; color: var(--archive-tone-3); margin-top: 4px; }
.menu-form { background: radial-gradient(ellipse at var(--surface-light-x, 50%) 0%, var(--archive-tone-10) 0%, #fff 55%); }
.menu-form .panel-heading { margin-bottom: 0; padding-bottom: 12px; }
.menu-role-preview { background: radial-gradient(ellipse at var(--surface-light-x, 50%) 0%, var(--archive-tone-10), var(--archive-tone-10)); }
.menu-reveal-enter-active, .menu-reveal-leave-active { transition: opacity 220ms, transform 220ms; }
.menu-reveal-enter-from, .menu-reveal-leave-to { opacity: 0; transform: perspective(800px) translate3d(0, -8px, -12px); }
@media (max-width: 600px) {
    .menu-tree { padding: 14px; }
    .tree-row { flex-wrap: nowrap; padding: 12px 8px; }
    .row-text { flex-basis: auto; }
    .tree-children { margin-left: 8px; padding-left: 8px; }
    .menu-configure { padding: 8px 11px; }
}
@media (prefers-reduced-motion: reduce) {
    .tree-row::before, .menu-configure, .menu-reveal-enter-active, .menu-reveal-leave-active { transition: none; transform: none; }
}

.menu-manager { width: 100%; max-width: 1100px; margin: 0 auto; }
.menu-manager .menu-tree { padding: 18px 20px 10px; }
.menu-access-summary { padding-bottom: 16px; margin-bottom: 0; border-bottom: 0; }
.menu-toolbar { display: flex; align-items: center; gap: 8px; }
#menu-preview { margin-top: 16px; }
.menu-columns, .menu-manager .tree-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(180px, .8fr) 58px; column-gap: 20px; align-items: center; }
.menu-columns { padding: 10px 12px; border-top: 1px solid var(--archive-tone-9); border-bottom: 1px solid var(--archive-tone-9); font-size: 11px; color: var(--archive-tone-3); }
.menu-columns > :last-child { text-align: right; }
.menu-manager .tree-row { min-height: 52px; padding: 8px 12px; border-radius: 6px; }
.menu-manager .tree > li + li { margin-top: 0; padding-top: 0; }
.menu-manager .row-text { display: flex; align-items: center; gap: 8px; }
.menu-manager .row-text strong { font-size: 13px; font-weight: 550; }
.row-access { color: var(--archive-tone-3); font-size: 11px; line-height: 1.5; }
.menu-manager .row-actions { justify-content: flex-end; margin: 0; }
.menu-manager .tree-children { margin: 0; padding: 0; border: 0; }
.menu-manager .tree-children .row-text { padding-left: 20px; border-left: 1px solid var(--archive-tone-9); min-height: 24px; }
.menu-manager .is-group { background: var(--archive-tone-10); }
.menu-manager .is-group .row-text strong { font-weight: 700; }
.menu-count { padding: 1px 6px; border-radius: 5px; background: var(--archive-tone-9); font-size: 10px; color: var(--archive-tone-3); }
.menu-manager .menu-configure { padding: 6px 11px; min-height: 34px; }
@media (max-width: 600px) {
    .menu-manager .menu-tree { padding: 14px 10px 8px; }
    .menu-summary-heading { gap: 12px; }
    .menu-toolbar { flex-wrap: wrap; }
    .menu-columns { display: none; }
    .menu-manager .tree-row { grid-template-columns: minmax(0, 1fr) 58px; gap: 4px 10px; padding: 10px 6px; }
    .menu-manager .row-text { grid-column: 1; }
    .row-access { grid-column: 1; grid-row: 2; font-size: 10px; }
    .menu-manager .row-actions { grid-column: 2; grid-row: 1 / 3; }
    .menu-manager .tree-children .row-text { padding-left: 12px; }
    .tree-children .row-access { padding-left: 13px; }
}

.group-toggle { display: inline-flex; align-items: center; gap: 8px; padding: 3px 0; border: 0; background: transparent; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.group-toggle svg { flex: none; transition: transform 180ms ease; }
.group-toggle[aria-expanded="true"] svg { transform: rotate(90deg); }
.group-toggle:focus-visible { outline: 2px solid var(--archive-tone-5); outline-offset: 4px; border-radius: 4px; }
.group-collapse { display: grid; grid-template-rows: 1fr; opacity: 1; transition: grid-template-rows 220ms ease, opacity 180ms ease; }
.group-collapse.collapsed { grid-template-rows: 0fr; opacity: 0; }
.group-collapse-inner { min-height: 0; overflow: hidden; }
@media (prefers-reduced-motion: reduce) {
    .group-collapse, .group-toggle svg { transition: none; }
}

.menu-preview-modal { width: min(460px, calc(100vw - 32px)); max-height: calc(100dvh - 48px); overflow-y: auto; padding: 24px; border-radius: 14px; background: radial-gradient(ellipse at var(--surface-light-x, 50%) 0%, var(--archive-tone-10), white 55%); }
.menu-preview-modal .panel-heading { margin-bottom: 20px; padding: 0; }
.menu-preview-modal h2 { font-size: 17px; }
.menu-preview-modal .menu-role-preview { background: var(--archive-tone-10); padding: 16px; }
.menu-preview-modal .preview-entry { padding: 6px 0; }
</style>

<style scoped>
.feature-access-modal { width: min(440px, calc(100vw - 32px)); }
.feature-access-modal .role-picker { margin: 20px 0 28px; }
.feature-access .tree-row { border-bottom: 0; }
</style>
