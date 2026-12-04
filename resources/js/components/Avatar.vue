<script setup>
const props = defineProps({
    user: Object,
    size: { type: String, default: "" },
    src: String,
});
const initial = () => props.user?.name?.slice(0, 1) || "?";
</script>
<template>
    <span class="avatar" :class="size">
        <img
            v-if="src || user?.avatar_url"
            :src="src || user.avatar_url"
            :alt="'Foto profil ' + (user?.name || '')"
            loading="lazy"
        />
        <template v-else>{{ initial() }}</template>
    </span>
</template>
