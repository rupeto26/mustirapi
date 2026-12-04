<script setup>
import { computed, ref } from "vue";
import { formatCompact, formatNumber, niceScale } from "./scale";

// Grafik kolom satu seri. Satu kolom dapat ditonjolkan (mis. bulan berjalan);
// label angka hanya pada kolom yang ditonjolkan dan nilai tertinggi.
const props = defineProps({
    title: { type: String, required: true },
    points: { type: Array, default: () => [] }, // [{ label, long, value }]
    emphasis: { type: Number, default: -1 },
    unit: { type: String, default: "arsip" },
    height: { type: Number, default: 190 },
    clickable: Boolean,
});
const emit = defineEmits(["select"]);

const active = ref(null);
const plot = ref(null);
const scale = computed(() =>
    niceScale(Math.max(0, ...props.points.map((p) => p.value))),
);
const ticks = computed(() =>
    Array.from(
        { length: scale.value.intervals + 1 },
        (_, i) => i * scale.value.step,
    ),
);
const maxIndex = computed(() => {
    const max = Math.max(...props.points.map((p) => p.value));
    return max > 0 ? props.points.findIndex((p) => p.value === max) : -1;
});
const empty = computed(() => props.points.every((p) => !p.value));
// Batang yang terlalu pendek untuk terbaca ikut diberi label, agar nilai
// kecil (mis. 1 arsip) tidak disangka nol.
const tiny = (value) => value > 0 && value / scale.value.max < 0.06;
const labelled = (i) =>
    props.points[i].value > 0 &&
    (i === props.emphasis ||
        i === maxIndex.value ||
        tiny(props.points[i].value));
const heightOf = (value) =>
    value > 0 ? `max(3px, ${(value / scale.value.max) * 100}%)` : "0";
const summary = computed(
    () =>
        `${props.title}. ${props.points.map((p) => `${p.long || p.label} ${formatNumber(p.value)}`).join(", ")}.`,
);

function onKey(event) {
    const last = props.points.length - 1;
    if (event.key === "ArrowRight" || event.key === "ArrowLeft") {
        event.preventDefault();
        const step = event.key === "ArrowRight" ? 1 : -1;
        active.value =
            active.value == null
                ? 0
                : Math.min(last, Math.max(0, active.value + step));
    } else if (event.key === "Home") {
        active.value = 0;
    } else if (event.key === "End") {
        active.value = last;
    } else if (event.key === "Escape") {
        active.value = null;
    } else if (
        (event.key === "Enter" || event.key === " ") &&
        active.value != null &&
        props.clickable
    ) {
        event.preventDefault();
        emit("select", props.points[active.value]);
    }
}
</script>

<template>
    <figure class="viz column-chart">
        <p v-if="empty" class="viz-empty">Belum ada data pada rentang ini.</p>
        <template v-else>
            <div class="plot" :style="{ height: height + 'px' }">
                <div class="grid" aria-hidden="true">
                    <span
                        v-for="t in ticks"
                        :key="t"
                        :style="{ bottom: (t / scale.max) * 100 + '%' }"
                        ><em>{{ formatCompact(t) }}</em></span
                    >
                </div>
                <div
                    ref="plot"
                    class="columns"
                    tabindex="0"
                    role="group"
                    :aria-label="summary + ' Gunakan panah kiri dan kanan.'"
                    @keydown="onKey"
                    @pointerleave="active = null"
                    @focus="active = null"
                    @blur="active = null"
                >
                    <div
                        v-for="(p, i) in points"
                        :key="p.label"
                        class="slot"
                        :class="{
                            'slot-active': active === i,
                            'slot-clickable': clickable && p.value > 0,
                        }"
                        :style="{ '--i': i }"
                        @pointerenter="active = i"
                        @click="clickable && p.value > 0 && emit('select', p)"
                    >
                        <span
                            class="bar"
                            :class="{ 'bar-emphasis': i === emphasis }"
                            :style="{ height: heightOf(p.value) }"
                            ><b v-if="labelled(i)" class="bar-value">{{
                                formatCompact(p.value)
                            }}</b></span
                        >
                    </div>
                    <div
                        v-if="active != null"
                        class="viz-tooltip"
                        :style="{
                            left: ((active + 0.5) / points.length) * 100 + '%',
                            top: `calc(${100 - (points[active].value / scale.max) * 100}% )`,
                        }"
                    >
                        <strong
                            >{{ formatNumber(points[active].value) }}
                            {{ unit }}</strong
                        ><span>{{
                            points[active].long || points[active].label
                        }}</span>
                    </div>
                </div>
            </div>
            <div class="x-labels" aria-hidden="true">
                <span
                    v-for="(p, i) in points"
                    :key="p.label"
                    :class="{ 'x-emphasis': i === emphasis }"
                    >{{ p.label }}</span
                >
            </div>
            <p class="visually-hidden" aria-live="polite">
                {{
                    active != null
                        ? `${points[active].long || points[active].label}: ${formatNumber(points[active].value)} ${unit}`
                        : ""
                }}
            </p>
            <table class="visually-hidden">
                <caption>
                    {{
                        title
                    }}
                </caption>
                <tr v-for="p in points" :key="p.label">
                    <th scope="row">{{ p.long || p.label }}</th>
                    <td>{{ formatNumber(p.value) }}</td>
                </tr>
            </table>
        </template>
    </figure>
</template>

<style scoped>
.plot {
    position: relative;
    margin: 18px 0 0 34px;
}
.grid span {
    position: absolute;
    left: 0;
    right: 0;
    height: 1px;
    background: var(--viz-grid);
}
.grid span:first-child {
    background: var(--viz-axis);
}
.grid em {
    position: absolute;
    right: calc(100% + 8px);
    top: -7px;
    font-size: 11px;
    font-style: normal;
    font-variant-numeric: tabular-nums;
    color: var(--viz-text-3);
}
.columns {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: flex-end;
}
.slot {
    position: relative;
    flex: 1;
    height: 100%;
    display: flex;
    align-items: flex-end;
    justify-content: center;
}
.slot-clickable {
    cursor: pointer;
}
.slot-active::before {
    content: "";
    position: absolute;
    inset: 0 2px;
    border-radius: 6px;
    background: rgb(42 120 214 / 6%);
}
.bar {
    position: relative;
    width: min(24px, 58%);
    min-height: 0;
    border-radius: 4px 4px 0 0;
    background: var(--viz-series-1);
    transform-origin: bottom;
    animation: column-rise 560ms cubic-bezier(0.16, 1, 0.3, 1) both;
    animation-delay: calc(var(--i) * 28ms);
    transition: filter 160ms ease;
}
.bar-emphasis {
    background: var(--viz-emphasis);
}
.slot-active .bar {
    filter: brightness(1.12);
}
.bar-value {
    position: absolute;
    bottom: calc(100% + 4px);
    left: 50%;
    transform: translateX(-50%);
    font-size: 11.5px;
    font-weight: 700;
    color: var(--viz-text-1);
    white-space: nowrap;
}
.x-labels {
    display: flex;
    margin: 8px 0 0 34px;
}
.x-labels span {
    flex: 1;
    text-align: center;
    font-size: 11px;
    color: var(--viz-text-3);
}
.x-labels .x-emphasis {
    font-weight: 700;
    color: var(--viz-text-1);
}
@keyframes column-rise {
    from {
        transform: scaleY(0);
    }
    to {
        transform: scaleY(1);
    }
}
</style>
