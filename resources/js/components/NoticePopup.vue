<script setup>
import { notice, dismissNotice } from "../stores/notice";
import Icon from "./Icon.vue";
</script>

<template>
    <Teleport to="body">
        <Transition name="notice-popup">
            <div v-if="notice" :key="notice.id" class="notice-popup" :class="notice.type" :role="notice.type === 'error' ? 'alert' : 'status'">
                <Icon :name="notice.type === 'error' ? 'shield' : 'check'" :size="20" />
                <span>{{ notice.message }}</span>
                <button type="button" aria-label="Tutup notifikasi" @click="dismissNotice"><Icon name="close" :size="18" /></button>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.notice-popup { position: fixed; z-index: 3000; top: 24px; right: 24px; width: min(420px, calc(100vw - 32px)); display: flex; align-items: flex-start; gap: 12px; padding: 14px 16px; border-radius: 10px; background: #fff; color: #292820; border: 1px solid #d9d3c5; box-shadow: 0 12px 35px #1d1b1730; line-height: 1.5; overflow-wrap: anywhere; }
.notice-popup > :first-child { color: #356342; flex: none; }
.notice-popup.error > :first-child { color: #a12f28; }
.notice-popup span { flex: 1; }
.notice-popup button { display: grid; place-items: center; background: transparent; border: 0; color: inherit; cursor: pointer; min-width: 44px; min-height: 44px; margin: -10px -10px -10px 0; }
.notice-popup button:focus-visible { outline: 2px solid #8a690d; outline-offset: 2px; border-radius: 6px; }
.notice-popup-enter-active, .notice-popup-leave-active { transition: opacity .18s, transform .18s; }
.notice-popup-enter-from, .notice-popup-leave-to { opacity: 0; transform: translateY(-8px); }
@media (max-width: 600px) { .notice-popup { top: 12px; right: 16px; } }
@media (prefers-reduced-motion: reduce) { .notice-popup-enter-active, .notice-popup-leave-active { transition: none; } }
</style>
