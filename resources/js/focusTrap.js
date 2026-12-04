// Keep keyboard focus in open dialogs and restore it to the triggering control.
export default {
    mounted(element) {
        element._previousFocus = document.activeElement;
        const controls = () =>
            [
                ...element.querySelectorAll(
                    'button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), iframe, [tabindex="0"]',
                ),
            ].filter((el) => el.getClientRects().length);
        element._trapHandler = (event) => {
            if (event.key !== "Tab") return;
            const items = controls();
            if (!items.length) {
                event.preventDefault();
                return;
            }
            const first = items[0],
                last = items[items.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        };
        element.addEventListener("keydown", element._trapHandler);
        queueMicrotask(() => controls()[0]?.focus());
    },
    unmounted(element) {
        element.removeEventListener("keydown", element._trapHandler);
        if (element._previousFocus?.isConnected) element._previousFocus.focus();
    },
};
