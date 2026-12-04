<script setup>
import Icon from "../components/Icon.vue";
</script>
<template>
    <div class="panel state">
        <Icon name="folder" :size="50" />
        <h2>Halaman tidak ditemukan</h2>
        <p>Alamat yang Anda buka tidak tersedia.</p>
        <RouterLink to="/dashboard" class="btn primary"
            >Kembali ke dashboard</RouterLink
        >
    </div>
</template>
