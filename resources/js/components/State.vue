<script setup>
import Icon from "./Icon.vue";
defineProps({ loading: Boolean, error: [Object, String], empty: Boolean });
defineEmits(["retry"]);
</script>
<template>
    <div v-if="loading" class="state" role="status">
        <span class="spinner"></span>
        <h3>Memuat data…</h3>
    </div>
    <div v-else-if="error" class="state error" role="alert">
        <span class="state-icon"><Icon name="shield" :size="30" /></span>
        <h3>
            {{
                error.status === 403
                    ? "Akses tidak diizinkan"
                    : "Data belum dapat ditampilkan"
            }}
        </h3>
        <p>{{ error.message || error }}</p>
        <button class="btn" @click="$emit('retry')">
            <Icon name="refresh" />Coba lagi
        </button>
    </div>
    <div v-else-if="empty" class="state">
        <span class="state-icon empty-icon"
            ><Icon name="folder" :size="30"
        /></span>
        <h3>Belum ada data</h3>
        <p>Coba ubah pencarian atau filter.</p>
    </div>
</template>
