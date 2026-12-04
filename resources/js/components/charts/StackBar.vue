<script setup>
import { computed, ref } from "vue";
import { formatNumber, percent } from "./scale";

// Komposisi satu keseluruhan. Maksimal lima slot warna kategorikal berurutan;
// sisanya dilipat ke "Lainnya" (abu). Warna mengikuti entitas, bukan peringkat.
const props = defineProps({
    title: { type: String, required: true },
    items: { type: Array, default: () => [] }, // [{ key, label, value }]
    unit: { type: String, default: "berkas" },
    clickable: Boolean,
});
const emit = defineEmits(["select"]);
const SLOTS = 5;

const active = ref(null);
const segments = computed(() => {
    const sorted = [...props.items].sort((a, b) => b.value - a.value);
    const head = sorted.slice(0, SLOTS).map((item, i) => ({
        ...item,
        color: `var(--viz-series-${i + 1})`,
    }));
    const tail = sorted.slice(SLOTS);
    if (tail.length)
        head.push({
            key: "lainnya",
            label: "Lainnya",
            value: tail.reduce((s, i) => s + i.value, 0),
            color: "var(--viz-other)",
            other: true,
        });

    return head.filter((s) => s.value > 0);
});
const total = computed(() => segments.value.reduce((s, i) => s + i.value, 0));
const canSelect = (s) => props.clickable && !s.other;
</script>

<template>
    <figure class="viz stack-bar">
        <p v-if="!total" class="viz-empty">
            Belum ada berkas pada rentang ini.
        </p>
        <template v-else>
            <div class="bar" aria-hidden="true" @pointerleave="active = null">
                <span
                    v-for="(s, i) in segments"
                    :key="s.key"
                    class="segment"
                    :class="{ dim: active != null && active !== i }"
                    :style="{ flexGrow: s.value, background: s.color }"
                    @pointerenter="active = i"
                ></span>
                <div
                    v-if="active != null"
                    class="viz-tooltip"
                    :style="{
                        left:
                            ((segments
                                .slice(0, active)
                                .reduce((sum, s) => sum + s.value, 0) +
                                segments[active].value / 2) /
                                total) *
                                100 +
                            '%',
                        top: '0',
                    }"
                >
                    <strong>{{ percent(segments[active].value, total) }}</strong
                    ><span
                        >{{ segments[active].label }} ·
                        {{ formatNumber(segments[active].value) }}
                        {{ unit }}</span
                    >
                </div>
            </div>
            <ul class="legend" :aria-label="title">
                <li
                    v-for="(s, i) in segments"
                    :key="s.key"
                    :class="{ dim: active != null && active !== i }"
                    @pointerenter="active = i"
                    @pointerleave="active = null"
                >
                    <component
                        :is="canSelect(s) ? 'button' : 'div'"
                        :type="canSelect(s) ? 'button' : undefined"
                        class="legend-row"
                        :aria-label="`${s.label}: ${formatNumber(s.value)} ${unit}, ${percent(s.value, total)}`"
                        @focus="active = i"
                        @blur="active = null"
                        @click="canSelect(s) && emit('select', s)"
                    >
                        <i :style="{ background: s.color }"></i>
                        <span class="name">{{ s.label }}</span>
                        <span class="count">{{ formatNumber(s.value) }}</span>
                        <span class="share">{{ percent(s.value, total) }}</span>
                    </component>
                </li>
            </ul>
        </template>
    </figure>
</template>

<style scoped>
.bar {
    position: relative;
    display: flex;
    gap: 2px;
    height: 16px;
    margin-top: 26px;
}
.segment {
    min-width: 3px;
    transform-origin: left;
    animation: stack-grow 700ms cubic-bezier(0.16, 1, 0.3, 1) both;
    transition: opacity 160ms ease;
}
.segment:first-child {
    border-radius: 4px 0 0 4px;
}
.segment:last-child {
    border-radius: 0 4px 4px 0;
}
.segment:only-child {
    border-radius: 4px;
}
.dim {
    opacity: 0.35;
}
.legend {
    display: grid;
    gap: 2px;
    margin: 18px 0 0;
    padding: 0;
    list-style: none;
}
.legend li {
    transition: opacity 160ms ease;
}
.legend-row {
    display: grid;
    grid-template-columns: 10px minmax(0, 1fr) 56px 44px;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 6px 8px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    font: inherit;
    text-align: left;
    color: inherit;
}
button.legend-row {
    cursor: pointer;
}
button.legend-row:hover {
    background: rgb(42 120 214 / 6%);
}
.legend i {
    width: 10px;
    height: 10px;
    border-radius: 2px;
}
.name {
    font-size: 12.5px;
    color: var(--viz-text-2);
}
.count,
.share {
    text-align: right;
    font-size: 12.5px;
    font-variant-numeric: tabular-nums;
}
.count {
    font-weight: 700;
    color: var(--viz-text-1);
}
.share {
    color: var(--viz-text-3);
}
@keyframes stack-grow {
    from {
        transform: scaleX(0);
    }
    to {
        transform: scaleX(1);
    }
}
</style>
