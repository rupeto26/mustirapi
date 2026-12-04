import { onBeforeUnmount, onMounted, ref } from "vue";
import { createSurfaceParallax } from "../utils/surfaceParallax.js";

// Pembungkus Vue dengan API yang sama seperti PLUS: { surface, move, reset }.
export function useSurfaceParallax() {
    const surface = ref(null);
    const engine = createSurfaceParallax();

    onMounted(() => engine.attach(surface.value));
    onBeforeUnmount(() => engine.detach());

    return { surface, move: engine.move, reset: engine.reset };
}
