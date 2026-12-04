import { createSurfaceParallax } from "./utils/surfaceParallax.js";

// Directive v-parallax memakai mesin PLUS yang sama dengan composable,
// dengan pointer listener terpasang otomatis pada elemennya.
const engines = new WeakMap();

export default {
    mounted(element) {
        const engine = createSurfaceParallax();
        engine.attach(element);
        element.addEventListener("pointermove", engine.move, { passive: true });
        element.addEventListener("pointerleave", engine.reset);
        element.addEventListener("pointercancel", engine.reset);
        engines.set(element, engine);
    },
    beforeUnmount(element) {
        const engine = engines.get(element);
        if (!engine) return;
        element.removeEventListener("pointermove", engine.move);
        element.removeEventListener("pointerleave", engine.reset);
        element.removeEventListener("pointercancel", engine.reset);
        engine.detach();
        engines.delete(element);
    },
};
