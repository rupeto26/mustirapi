<script setup>
import { onBeforeUnmount } from "vue";
import {
    attachPopupDepth,
    createEyelidSurface,
    pageTransitionSuppressed,
} from "../utils/mechanicalMotion";

defineOptions({ inheritAttrs: false });

const props = defineProps({
    kind: { type: String, default: "popup" },
    mode: String,
    appear: { type: Boolean, default: true },
});
let surface = null;
let depth = null;
let sequence = 0;
let restoreInteraction = null;

function target(element) {
    return props.kind === "popup"
        ? element.querySelector(".modal") || element
        : element;
}

function cancel() {
    sequence++;
    surface?.dispose();
    surface = null;
    depth?.();
    depth = null;
    restoreInteraction?.();
    restoreInteraction = null;
}

async function enter(element, done) {
    // View Transition yang sedang berjalan sudah menganimasikan perpindahan ini.
    // Tetap asinkron seperti jalur animasi biasa; `done()` sinkron membuat
    // mode out-in kehilangan titik sisip halaman baru.
    if (props.kind === "page" && pageTransitionSuppressed())
        return queueMicrotask(done);
    if (props.kind !== "page") cancel();
    const current = ++sequence;
    const panel = target(element);
    if (!surface) surface = createEyelidSurface(panel, props.kind);
    else surface.retarget(panel);
    try {
        await surface.play("enter");
    } finally {
        if (sequence === current) {
            surface?.dispose();
            surface = null;
            if (props.kind === "popup") depth = attachPopupDepth(panel);
        }
        done();
    }
}

async function leave(element, done) {
    if (props.kind === "page" && pageTransitionSuppressed())
        return queueMicrotask(done);
    cancel();
    const current = sequence;
    const wasInert = element.inert;
    element.inert = true;
    restoreInteraction = () => {
        element.inert = wasInert;
    };
    surface = createEyelidSurface(target(element), props.kind);
    try {
        await surface.play("leave");
    } finally {
        if (sequence === current) {
            if (props.kind !== "page") {
                surface?.dispose();
                surface = null;
            }
            restoreInteraction?.();
            restoreInteraction = null;
        }
        done();
    }
}

onBeforeUnmount(cancel);
</script>

<template>
    <Transition
        v-bind="$attrs"
        :css="false"
        :mode="mode"
        :appear="appear"
        @enter="enter"
        @leave="leave"
        @enter-cancelled="cancel"
        @leave-cancelled="cancel"
    >
        <slot />
    </Transition>
</template>

<style src="../../css/mechanical-motion.css"></style>
