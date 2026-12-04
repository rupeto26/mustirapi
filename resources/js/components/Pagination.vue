<script setup>
import Icon from "./Icon.vue";
defineProps({ data: Object });
defineEmits(["page"]);
</script>
<template>
    <div class="pagination" v-if="data">
        <span
            >Menampilkan {{ data.from || 0 }}–{{ data.to || 0 }} dari
            {{ data.total }} data</span
        >
        <div>
            <button
                class="icon-btn"
                aria-label="Halaman sebelumnya"
                :disabled="data.current_page <= 1"
                @click="$emit('page', data.current_page - 1)"
            >
                <Icon name="left" /></button
            ><span class="page-number"
                >{{ data.current_page }} / {{ data.last_page }}</span
            ><button
                class="icon-btn"
                aria-label="Halaman berikutnya"
                :disabled="data.current_page >= data.last_page"
                @click="$emit('page', data.current_page + 1)"
            >
                <Icon name="right" />
            </button>
        </div>
    </div>
</template>
