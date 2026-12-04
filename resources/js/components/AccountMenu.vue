<script setup>
import { nextTick, onBeforeUnmount, ref } from "vue";
import { useRouter } from "vue-router";
import { session } from "../api";
import Avatar from "./Avatar.vue";
import Icon from "./Icon.vue";

defineProps({ busy: Boolean });
const emit = defineEmits(["logout"]);
const router = useRouter();

const root = ref(null),
    trigger = ref(null),
    menu = ref(null),
    open = ref(false);
let leaveTimer = 0;
// Dibuka lewat hover: klik berikutnya pada pemicu mengunci menu, bukan menutupnya.
let openedByHover = false;

const items = () => [
    ...(menu.value?.querySelectorAll('[role="menuitem"]') || []),
];

async function show(focusFirst = false) {
    clearTimeout(leaveTimer);
    open.value = true;
    if (focusFirst) {
        await nextTick();
        items()[0]?.focus();
    }
}

function hide(returnFocus = false) {
    clearTimeout(leaveTimer);
    openedByHover = false;
    open.value = false;
    if (returnFocus) trigger.value?.focus();
}

// Hover hanya untuk tetikus; sentuhan dan keyboard membuka lewat klik/Enter.
function pointerEnter(event) {
    if (event.pointerType !== "mouse") return;
    if (!open.value) openedByHover = true;
    show();
}

function toggle() {
    if (open.value && openedByHover) {
        openedByHover = false;
        return;
    }
    open.value ? hide() : show();
}
function pointerLeave(event) {
    if (event.pointerType !== "mouse") return;
    // Jeda singkat agar menu tidak tertutup saat kursor melintas celah trigger–menu.
    leaveTimer = setTimeout(() => hide(), 180);
}

function onTriggerKey(event) {
    if (["ArrowDown", "Enter", " "].includes(event.key)) {
        event.preventDefault();
        show(true);
    }
}

function onMenuKey(event) {
    const list = items();
    const index = list.indexOf(document.activeElement);
    if (event.key === "Escape") {
        event.preventDefault();
        hide(true);
    } else if (event.key === "ArrowDown") {
        event.preventDefault();
        list[(index + 1) % list.length]?.focus();
    } else if (event.key === "ArrowUp") {
        event.preventDefault();
        list[(index - 1 + list.length) % list.length]?.focus();
    } else if (event.key === "Tab") {
        hide();
    }
}

function outside(event) {
    if (open.value && !root.value?.contains(event.target)) hide();
}
document.addEventListener("pointerdown", outside);
onBeforeUnmount(() => {
    clearTimeout(leaveTimer);
    document.removeEventListener("pointerdown", outside);
});

function editProfile() {
    hide();
    router.push("/profil");
}
function logout() {
    hide();
    emit("logout");
}
</script>

<template>
    <div
        ref="root"
        class="account-menu"
        :class="{ 'account-open': open }"
        @pointerenter="pointerEnter"
        @pointerleave="pointerLeave"
    >
        <button
            ref="trigger"
            type="button"
            class="account-trigger"
            aria-haspopup="menu"
            :aria-expanded="open"
            aria-controls="account-menu-list"
            :aria-label="'Menu akun ' + (session.user?.name || '')"
            @click="toggle"
            @keydown="onTriggerKey"
        >
            <Avatar :user="session.user" />
            <span class="account-text"
                ><strong>{{ session.user?.name }}</strong
                ><span>{{ session.user?.role }}</span></span
            >
            <Icon name="down" :size="16" class="account-chevron" />
        </button>
        <div
            id="account-menu-list"
            ref="menu"
            v-parallax
            class="account-dropdown"
            role="menu"
            aria-label="Menu akun"
            :inert="!open"
            @keydown="onMenuKey"
        >
            <button
                type="button"
                role="menuitem"
                class="account-item"
                @click="editProfile"
            >
                <span class="account-icon"
                    ><Icon name="user-edit" :size="17" /></span
                >Edit profil
            </button>
            <button
                type="button"
                role="menuitem"
                class="account-item account-logout"
                :disabled="busy"
                @click="logout"
            >
                <span class="account-icon"
                    ><Icon name="logout" :size="17" /></span
                >{{ busy ? "Keluar…" : "Keluar" }}
            </button>
        </div>
    </div>
</template>

<style scoped>
.account-menu {
    position: relative;
}
.account-trigger {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 6px 8px 6px 6px;
    border: 1px solid transparent;
    border-radius: 10px;
    background: transparent;
    line-height: 1.5;
    text-align: left;
    cursor: pointer;
    transition:
        background-color 160ms ease,
        border-color 160ms ease;
}
.account-trigger:hover,
.account-open .account-trigger {
    background: var(--archive-tone-10);
    border-color: var(--archive-tone-9);
}
.account-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}
.account-text strong {
    font-size: 14px;
    color: var(--archive-tone-2);
}
.account-text span {
    font-size: 12px;
    color: var(--archive-tone-3);
}
.account-chevron {
    color: var(--archive-tone-3);
    transition: transform 220ms cubic-bezier(0.16, 1, 0.3, 1);
}
.account-open .account-chevron {
    transform: rotate(180deg);
}
.account-dropdown {
    position: absolute;
    right: 0;
    top: calc(100% + 8px);
    z-index: 50;
    min-width: 210px;
    padding: 6px;
    border: 1px solid var(--archive-tone-9);
    border-radius: 12px;
    background:
        radial-gradient(
            ellipse at var(--surface-light-x, 50%) 0%,
            var(--archive-tone-10),
            transparent 70%
        ),
        #fff;
    box-shadow: 0 16px 40px -18px rgb(15 23 42 / 35%);
    opacity: 0;
    visibility: hidden;
    transform: translateY(-6px) scale(0.98);
    transform-origin: top right;
    /* Saat menutup, visibility baru berubah setelah animasi selesai. */
    transition:
        opacity 160ms ease,
        transform 240ms cubic-bezier(0.16, 1, 0.3, 1),
        visibility 0s 240ms;
}
/* Jembatan tak terlihat menutup celah 8px agar hover tidak putus. */
.account-dropdown::before {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    top: -9px;
    height: 9px;
}
.account-open .account-dropdown {
    opacity: 1;
    visibility: visible;
    transform: none;
    /* Saat membuka, langsung terlihat agar item menu bisa segera difokus. */
    transition:
        opacity 160ms ease,
        transform 240ms cubic-bezier(0.16, 1, 0.3, 1),
        visibility 0s;
}
.account-item {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 9px 10px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    font: inherit;
    font-size: 13px;
    font-weight: 600;
    color: var(--archive-tone-2);
    text-align: left;
    cursor: pointer;
    transition: background-color 140ms ease;
}
.account-item:hover,
.account-item:focus-visible {
    background: var(--archive-tone-10);
    outline: none;
}
.account-icon {
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: var(--archive-tone-10);
    color: var(--archive-tone-4);
    transform: translate(
        calc(var(--surface-x, 0px) * 0.4),
        calc(var(--surface-y, 0px) * 0.4)
    );
    transition: transform 200ms ease-out;
}
.account-logout {
    color: #b42318;
}
.account-logout .account-icon {
    background: #fdecea;
    color: #b42318;
}
.account-logout:hover,
.account-logout:focus-visible {
    background: #fff4f3;
}
.account-item:disabled {
    opacity: 0.6;
    cursor: wait;
}
@media (max-width: 640px) {
    .account-text,
    .account-chevron {
        display: none;
    }
}
@media (prefers-reduced-motion: reduce) {
    .account-dropdown,
    .account-chevron,
    .account-icon {
        transition: none;
    }
    .account-icon {
        transform: none;
    }
}
</style>
