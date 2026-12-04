// Mesin parallax PLUS (useSurfaceParallax): amplitudo, gating, dan nama variabel
// dijaga sama persis agar gerak MUSTIRAPI seirama dengan PLUS.
const properties = [
    "--surface-x",
    "--surface-y",
    "--surface-scroll",
    "--surface-light-x",
];
const clamp = (value, minimum, maximum) =>
    Math.min(maximum, Math.max(minimum, value));

export function createSurfaceParallax() {
    let element = null;
    let motionPreference = null;
    let pointerPreference = null;
    let observer = null;
    let visible = true;
    let frame = null;
    let pointer = null;

    function enabled() {
        return (
            element &&
            visible &&
            motionPreference &&
            !motionPreference.matches &&
            !pointerPreference.matches
        );
    }

    function reset() {
        if (frame !== null) cancelAnimationFrame(frame);
        frame = null;
        pointer = null;
        properties.forEach((property) =>
            element?.style.removeProperty(property),
        );
    }

    function render() {
        frame = null;
        if (!enabled()) return;

        const bounds = element.getBoundingClientRect();
        if (!bounds.width || !bounds.height) return;

        const height = Math.max(window.innerHeight, 1);
        const scroll = clamp(
            ((height / 2 - bounds.top - bounds.height / 2) / height) * 32,
            -16,
            16,
        );
        element.style.setProperty("--surface-scroll", `${scroll.toFixed(2)}px`);

        if (pointer) {
            const x = clamp(
                ((pointer.x - bounds.left) / bounds.width) * 2 - 1,
                -1,
                1,
            );
            const y = clamp(
                ((pointer.y - bounds.top) / bounds.height) * 2 - 1,
                -1,
                1,
            );
            element.style.setProperty(
                "--surface-x",
                `${(x * 10).toFixed(2)}px`,
            );
            element.style.setProperty("--surface-y", `${(y * 7).toFixed(2)}px`);
            element.style.setProperty(
                "--surface-light-x",
                `${(50 + x * 30).toFixed(2)}%`,
            );
        }
    }

    function schedule() {
        if (enabled() && frame === null) frame = requestAnimationFrame(render);
    }

    function move(event) {
        if (!enabled() || event.pointerType === "touch") return;
        pointer = { x: event.clientX, y: event.clientY };
        schedule();
    }

    function attach(target) {
        if (typeof window === "undefined" || !window.matchMedia) return;
        element = target;
        if (!element) return;

        motionPreference = window.matchMedia(
            "(prefers-reduced-motion: reduce)",
        );
        pointerPreference = window.matchMedia("(pointer: coarse)");
        motionPreference.addEventListener("change", reset);
        pointerPreference.addEventListener("change", reset);
        window.addEventListener("scroll", schedule, {
            passive: true,
            capture: true,
        });
        window.addEventListener("resize", schedule, { passive: true });

        if (window.IntersectionObserver) {
            visible = false;
            observer = new window.IntersectionObserver(([entry]) => {
                visible = entry.isIntersecting;
                if (visible) schedule();
                else reset();
            });
            observer.observe(element);
        } else {
            schedule();
        }
    }

    function detach() {
        reset();
        observer?.disconnect();
        observer = null;
        motionPreference?.removeEventListener("change", reset);
        pointerPreference?.removeEventListener("change", reset);
        if (typeof window !== "undefined") {
            window.removeEventListener("scroll", schedule, true);
            window.removeEventListener("resize", schedule);
        }
        element = null;
    }

    return { attach, detach, move, reset, schedule };
}
