<script setup>
import { computed, ref } from "vue";
import Icon from "../Icon.vue";
import { formatNumber, percent } from "./scale";

// Batang horizontal satu seri untuk kategori nominal: satu warna untuk semua
// batang (panjang batang sudah menyandikan besaran), nilai tertulis di ujungnya.
const props = defineProps({
    title: { type: String, required: true },
    items: { type: Array, default: () => [] }, // [{ key, label, value, locked }]
    unit: { type: String, default: "arsip" },
    clickable: Boolean,
});
const emit = defineEmits(["select"]);

const active = ref(null);
const total = computed(() => props.items.reduce((s, i) => s + i.value, 0));
const max = computed(() => Math.max(1, ...props.items.map((i) => i.value)));
const empty = computed(() => !props.items.length || total.value === 0);
const canSelect = (item) => props.clickable && !item.locked && item.value > 0;
</script>

<template>
    <figure class="viz bar-list">
        <p v-if="empty" class="viz-empty">Belum ada data pada rentang ini.</p>
        <ul v-else :aria-label="title">
            <li
                v-for="(item, i) in items"
                :key="item.key ?? item.label"
                :style="{ '--i': i }"
                :class="{
                    'row-active': active === i,
                    'row-locked': item.locked,
                }"
                @pointerenter="active = i"
                @pointerleave="active = null"
            >
                <component
                    :is="canSelect(item) ? 'button' : 'div'"
                    :type="canSelect(item) ? 'button' : undefined"
                    class="row"
                    :aria-label="
                        `${item.label}: ${formatNumber(item.value)} ${unit}, ${percent(item.value, total)}` +
                        (item.locked ? ', akses terbatas' : '')
                    "
                    @focus="active = i"
                    @blur="active = null"
                    @click="canSelect(item) && emit('select', item)"
                >
                    <span class="label"
                        ><Icon
                            v-if="item.locked"
                            name="lock"
                            :size="12"
                            class="lock"
                        />{{ item.label }}</span
                    >
                    <span class="track">
                        <span
                            class="fill"
                            :style="{ width: (item.value / max) * 100 + '%' }"
                        ></span>
                    </span>
                    <span class="value">{{ formatNumber(item.value) }}</span>
                </component>
                <div v-if="active === i" class="viz-tooltip bar-tip">
                    <strong>{{ percent(item.value, total) }}</strong
                    ><span
                        >{{ formatNumber(item.value) }} dari
                        {{ formatNumber(total) }} {{ unit }}</span
                    >
                </div>
            </li>
        </ul>
    </figure>
</template>

<style scoped>
ul {
    display: grid;
    gap: 4px;
    margin: 0;
    padding: 0;
    list-style: none;
}
li {
    position: relative;
}
.row {
    display: grid;
    grid-template-columns: minmax(110px, 38%) minmax(0, 1fr) 48px;
    align-items: center;
    gap: 12px;
    width: 100%;
    padding: 7px 8px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    font: inherit;
    text-align: left;
    color: inherit;
    transition: background-color 160ms ease;
}
button.row {
    cursor: pointer;
}
.row-active .row {
    background: rgb(42 120 214 / 6%);
}
.label {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12.5px;
    color: var(--viz-text-2);
}
.lock {
    margin-right: 5px;
    vertical-align: -1px;
}
.track {
    height: 12px;
}
.fill {
    display: block;
    height: 100%;
    min-width: 2px;
    border-radius: 0 4px 4px 0;
    background: var(--viz-series-1);
    transform-origin: left;
    animation: bar-grow 620ms cubic-bezier(0.16, 1, 0.3, 1) both;
    animation-delay: calc(var(--i) * 35ms);
    transition: filter 160ms ease;
}
.row-active .fill {
    filter: brightness(1.12);
}
.row-locked .fill {
    background: var(--viz-other);
}
.value {
    text-align: right;
    font-size: 12.5px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    color: var(--viz-text-1);
}
.bar-tip {
    left: 70%;
    top: 0;
}
@keyframes bar-grow {
    from {
        transform: scaleX(0);
    }
    to {
        transform: scaleX(1);
    }
}
</style>
