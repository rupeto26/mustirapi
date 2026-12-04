<script setup>
import { computed } from "vue";
import Icon from "../Icon.vue";
import { formatBytes, formatNumber } from "./scale";

// Stat tile: label · nilai · delta (opsional) · sparkline atau meter (opsional).
const props = defineProps({
    label: { type: String, required: true },
    value: { type: Number, default: 0 },
    format: { type: String, default: "number" }, // number | bytes
    hero: Boolean,
    delta: { type: Number, default: null },
    deltaLabel: { type: String, default: "" },
    spark: { type: Array, default: null },
    sparkLabel: { type: String, default: "" },
    meter: { type: Object, default: null }, // { used, total }
    note: { type: String, default: "" },
});

const display = computed(() =>
    props.format === "bytes"
        ? formatBytes(props.value)
        : formatNumber(props.value),
);
const direction = computed(() =>
    props.delta == null
        ? null
        : props.delta > 0
          ? "up"
          : props.delta < 0
            ? "down"
            : "flat",
);
const deltaText = computed(() => {
    if (props.delta == null) return "";
    const sign = props.delta > 0 ? "+" : props.delta < 0 ? "−" : "±";

    return `${sign}${formatNumber(Math.abs(props.delta))} ${props.deltaLabel}`;
});

// Sparkline 12 titik: garis netral, titik terakhir beraksen.
const points = computed(() => {
    if (!props.spark?.length) return "";
    const max = Math.max(1, ...props.spark);
    const last = props.spark.length - 1;

    return props.spark
        .map((v, i) => `${(i / last) * 100},${30 - (v / max) * 26}`)
        .join(" ");
});
const lastPoint = computed(() => {
    if (!props.spark?.length) return null;
    const max = Math.max(1, ...props.spark);

    return { y: 30 - (props.spark[props.spark.length - 1] / max) * 26 };
});

const ratio = computed(() =>
    props.meter?.total ? Math.min(1, props.meter.used / props.meter.total) : 0,
);
const level = computed(() =>
    ratio.value >= 0.95
        ? "critical"
        : ratio.value >= 0.8
          ? "warning"
          : "normal",
);
</script>

<template>
    <article v-parallax class="viz stat-tile" :class="{ hero }">
        <p class="label">{{ label }}</p>
        <p class="value">{{ display }}</p>
        <p v-if="direction" class="delta" :class="'delta-' + direction">
            <Icon
                :name="direction === 'down' ? 'arrow-down' : 'arrow'"
                :size="14"
                class="delta-icon"
            />{{ deltaText }}
        </p>
        <p v-else-if="note" class="note">{{ note }}</p>
        <div v-if="points" class="spark-wrap">
            <svg
                class="spark"
                viewBox="0 0 100 32"
                preserveAspectRatio="none"
                role="img"
                :aria-label="sparkLabel"
            >
                <polyline :points="points" vector-effect="non-scaling-stroke" />
            </svg>
            <span
                class="spark-dot"
                aria-hidden="true"
                :style="{ top: (lastPoint.y / 32) * 100 + '%' }"
            ></span>
        </div>
        <div
            v-if="meter"
            class="meter"
            :class="'meter-' + level"
            role="meter"
            :aria-valuenow="Math.round(ratio * 100)"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-label="`${label}: ${Math.round(ratio * 100)}% dari kuota`"
        >
            <span :style="{ width: ratio * 100 + '%' }"></span>
        </div>
        <p v-if="meter" class="meter-caption">
            <Icon v-if="level !== 'normal'" name="shield" :size="13" />{{
                Math.round(ratio * 100)
            }}% dari {{ formatBytes(meter.total)
            }}<template v-if="level === 'critical'"> · hampir penuh</template
            ><template v-else-if="level === 'warning'">
                · perlu dipantau</template
            >
        </p>
    </article>
</template>

<style scoped>
.stat-tile {
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-height: 150px;
    padding: 18px 18px 16px;
    overflow: hidden;
    border: 1px solid var(--archive-tone-9);
    border-radius: 12px;
    background:
        radial-gradient(
            circle at var(--surface-light-x, 80%) 0%,
            var(--archive-tone-10),
            transparent 60%
        ),
        #fff;
}
.label {
    margin: 0;
    font-size: 12.5px;
    color: var(--viz-text-2);
}
/* Angka proporsional untuk nilai besar yang berdiri sendiri. */
.value {
    margin: 2px 0 0;
    font-size: 30px;
    font-weight: 700;
    letter-spacing: -0.6px;
    color: var(--viz-text-1);
}
.hero .value {
    font-size: 48px;
    line-height: 1.05;
}
.delta,
.note {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin: 0;
    font-size: 12px;
    color: var(--viz-text-3);
}
.delta-up {
    color: var(--viz-good-text);
}
.delta-down .delta-icon {
    color: var(--viz-text-3);
}
.spark-wrap {
    position: relative;
    height: 34px;
    margin-top: auto;
}
.spark {
    width: 100%;
    height: 100%;
    overflow: visible;
}
.spark polyline {
    fill: none;
    stroke: var(--archive-tone-8);
    stroke-width: 2;
    stroke-linejoin: round;
    stroke-linecap: round;
}
.spark-dot {
    position: absolute;
    right: -4px;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--viz-series-1);
    box-shadow: 0 0 0 2px var(--viz-surface);
    transform: translateY(-50%);
}
.meter {
    height: 8px;
    margin-top: auto;
    border-radius: 4px;
    background: var(--viz-track);
    overflow: hidden;
}
.meter span {
    display: block;
    height: 100%;
    border-radius: 4px;
    background: var(--viz-series-1);
    transform-origin: left;
    animation: meter-fill 800ms cubic-bezier(0.16, 1, 0.3, 1) both;
}
.meter-warning span {
    background: var(--viz-warning);
}
.meter-critical span {
    background: var(--viz-critical);
}
.meter-caption {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin: 6px 0 0;
    font-size: 11.5px;
    color: var(--viz-text-3);
}
@keyframes meter-fill {
    from {
        transform: scaleX(0);
    }
    to {
        transform: scaleX(1);
    }
}
</style>
