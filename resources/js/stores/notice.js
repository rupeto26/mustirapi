import { ref } from "vue";

export const notice = ref(null);
let timer;

export function notify(type, message) {
    if (!message) return;
    clearTimeout(timer);
    notice.value = { type, message: String(message), id: Date.now() };
    timer = setTimeout(dismissNotice, type === "error" ? 7000 : 4500);
}

export function dismissNotice() {
    clearTimeout(timer);
    notice.value = null;
}
