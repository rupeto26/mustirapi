const popupMotions = new WeakMap();

function motionPreference() {
    return window.matchMedia("(prefers-reduced-motion: reduce)");
}

// Animate decorative lids, never the text or the fixed-header ancestors.
export function createEyelidSurface(target, kind = "popup") {
    const preference = motionPreference();
    let layer = null;
    let lids = [];
    let animations = [];
    let disposed = false;
    let pointerFrame = 0;

    function bounds() {
        if (!layer || kind !== "page") return;
        const page = target.closest("main");
        const bar = page && document.querySelector(".topbar");
        const footer =
            page && document.querySelector(".main-shell > .application-footer");
        const rect = page?.getBoundingClientRect();
        const top = Math.max(
            0,
            Math.min(
                window.innerHeight,
                bar?.getBoundingClientRect().bottom || 0,
            ),
        );
        const bottom = footer
            ? Math.max(top, footer.getBoundingClientRect().top)
            : window.innerHeight;
        Object.assign(layer.style, {
            left: `${Math.max(0, rect?.left || 0)}px`,
            right: "0px",
            top: `${top}px`,
            height: `${Math.max(0, Math.min(window.innerHeight, bottom) - top)}px`,
        });
    }

    function pointer(event) {
        if (!layer || event.pointerType !== "mouse" || preference.matches)
            return;
        const rect = layer.getBoundingClientRect();
        const x = Math.max(
            0,
            Math.min(1, (event.clientX - rect.left) / Math.max(1, rect.width)),
        );
        cancelAnimationFrame(pointerFrame);
        pointerFrame = requestAnimationFrame(() =>
            layer?.style.setProperty("--blink-light-x", `${20 + x * 60}%`),
        );
    }

    function finishForReducedMotion() {
        if (!preference.matches) return;
        if (layer) layer.hidden = true;
        animations.forEach((animation) => {
            try {
                animation.finish();
            } catch {
                animation.cancel();
            }
        });
    }

    function mount() {
        if (layer) return;
        layer = document.createElement("div");
        layer.className = `mechanical-eyelids mechanical-eyelids-${kind}`;
        layer.setAttribute("aria-hidden", "true");
        lids = ["upper", "lower"].map((side) => {
            const lid = document.createElement("div");
            lid.className = `mechanical-lid mechanical-lid-${side}`;
            layer.append(lid);
            return lid;
        });
        if (kind === "page") document.body.append(layer);
        else target.append(layer);
        bounds();
        window.addEventListener("resize", bounds, { passive: true });
        window.addEventListener("pointermove", pointer, { passive: true });
        preference.addEventListener("change", finishForReducedMotion);
    }

    async function play(phase) {
        if (
            disposed ||
            preference.matches ||
            typeof target.animate !== "function"
        )
            return;
        mount();
        layer.hidden = false;
        bounds();
        const opening = phase === "enter";
        const duration = opening ? (kind === "page" ? 280 : 260) : 140;
        animations.forEach((animation) => animation.cancel());
        try {
            animations = lids.map((lid, index) => {
                const open = {
                    transform: `translateY(${index === 0 ? "-103%" : "103%"})`,
                    borderRadius:
                        index === 0
                            ? "0 0 48% 48% / 0 0 12% 12%"
                            : "48% 48% 0 0 / 12% 12% 0 0",
                };
                const closed = {
                    transform: "translateY(0)",
                    borderRadius: "0",
                };
                return lid.animate(opening ? [closed, open] : [open, closed], {
                    duration,
                    delay: opening && index === 1 ? 18 : 0,
                    easing: opening
                        ? "cubic-bezier(.16, 1, .3, 1)"
                        : "cubic-bezier(.4, 0, 1, 1)",
                    fill: "both",
                });
            });
            await Promise.allSettled(
                animations.map((animation) => animation.finished),
            );
        } catch {
            // A browser without usable animation support must still finish navigation.
            dispose();
        }
    }

    function dispose() {
        disposed = true;
        cancelAnimationFrame(pointerFrame);
        animations.forEach((animation) => animation.cancel());
        layer?.remove();
        layer = null;
        window.removeEventListener("resize", bounds);
        window.removeEventListener("pointermove", pointer);
        preference.removeEventListener("change", finishForReducedMotion);
    }

    return {
        play,
        dispose,
        retarget: (element) => {
            target = element;
            bounds();
        },
    };
}

export function attachPopupDepth(target) {
    const preference = motionPreference();
    const sheen = document.createElement("span");
    sheen.className = "mechanical-depth";
    sheen.setAttribute("aria-hidden", "true");
    target.append(sheen);
    let frame = 0;
    function reset() {
        cancelAnimationFrame(frame);
        sheen.style.opacity = "0";
    }
    function move(event) {
        if (event.pointerType !== "mouse" || preference.matches) return;
        const rect = target.getBoundingClientRect();
        const x = (event.clientX - rect.left) / Math.max(1, rect.width);
        const y = (event.clientY - rect.top) / Math.max(1, rect.height);
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            sheen.style.setProperty("--depth-x", `${35 + x * 30}%`);
            sheen.style.setProperty("--depth-y", `${20 + y * 25}%`);
            sheen.style.opacity = "1";
        });
    }
    target.addEventListener("pointermove", move, { passive: true });
    target.addEventListener("pointerleave", reset);
    preference.addEventListener("change", reset);
    return () => {
        reset();
        target.removeEventListener("pointermove", move);
        target.removeEventListener("pointerleave", reset);
        preference.removeEventListener("change", reset);
        sheen.remove();
    };
}

export function clearPopupMotion(target) {
    if (!target) return;
    const current = popupMotions.get(target);
    current?.surface.dispose();
    current?.depth?.();
    current?.restoreInteraction?.();
    popupMotions.delete(target);
}

export async function animatePopup(target, phase) {
    if (!target) return false;
    clearPopupMotion(target);
    const state = { surface: createEyelidSurface(target) };
    if (phase === "leave") {
        const wasInert = target.inert;
        target.inert = true;
        state.restoreInteraction = () => {
            target.inert = wasInert;
        };
    }
    popupMotions.set(target, state);
    await state.surface.play(phase);
    if (popupMotions.get(target) !== state) return false;
    state.surface.dispose();
    state.restoreInteraction?.();
    if (phase === "enter" && target.isConnected)
        state.depth = attachPopupDepth(target);
    else popupMotions.delete(target);
    return true;
}

// Transisi halaman dilewati sementara ketika View Transition sedang memindahkan
// elemen lintas halaman, agar kelopak tidak menutupi elemen yang berpindah.
let pageSuppressed = false;
export const pageTransitionSuppressed = () => pageSuppressed;
export function suppressPageTransition(value) {
    pageSuppressed = value;
}
