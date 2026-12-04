<script setup>
import { computed, ref } from "vue";
import { formatNumber } from "./scale";

// Peta panas sekuensial: satu hue biru, makin gelap makin sibuk. Nol memakai
// permukaan netral agar "tidak ada aktivitas" terbaca sebagai kosong.
const props = defineProps({
    title: { type: String, required: true },
    matrix: { type: Array, default: () => [] }, // 7 × 12
    unit: { type: String, default: "aktivitas" },
});
const DAYS = ["Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu", "Minggu"];
const HOURS = Array.from({ length: 12 }, (_, i) =>
    String(i * 2).padStart(2, "0"),
);
const STEPS = 5;

const active = ref(null); // [row, col]
const max = computed(() => Math.max(0, ...props.matrix.flat()));
const empty = computed(() => max.value === 0);
const step = (value) =>
    value ? Math.min(STEPS, Math.ceil((value / max.value) * STEPS)) : 0;
const range = (col) =>
    `${HOURS[col]}.00–${String(col * 2 + 2).padStart(2, "0")}.00`;
const describe = (r, c) =>
    `${DAYS[r]}, ${range(c)}: ${formatNumber(props.matrix[r][c])} ${props.unit}`;

function onKey(event) {
    const [r, c] = active.value ?? [0, 0];
    const moves = {
        ArrowRight: [r, Math.min(11, c + 1)],
        ArrowLeft: [r, Math.max(0, c - 1)],
        ArrowDown: [Math.min(6, r + 1), c],
        ArrowUp: [Math.max(0, r - 1), c],
    };
    if (moves[event.key]) {
        event.preventDefault();
        active.value = active.value ? moves[event.key] : [0, 0];
    } else if (event.key === "Escape") {
        active.value = null;
    }
}
</script>

<template>
    <figure class="viz heatmap">
        <p v-if="empty" class="viz-empty">
            Belum ada aktivitas dalam 90 hari terakhir.
        </p>
        <template v-else>
            <div
                class="grid"
                tabindex="0"
                role="group"
                :aria-label="`${title}. Gunakan tombol panah untuk menjelajah.`"
                @keydown="onKey"
                @pointerleave="active = null"
                @blur="active = null"
            >
                <span class="corner" aria-hidden="true"></span>
                <span
                    v-for="h in HOURS"
                    :key="'h' + h"
                    class="col-label"
                    aria-hidden="true"
                    >{{ h }}</span
                >
                <template v-for="(row, r) in matrix" :key="'r' + r">
                    <span class="row-label" aria-hidden="true">{{
                        DAYS[r].slice(0, 3)
                    }}</span>
                    <span
                        v-for="(value, c) in row"
                        :key="c"
                        class="cell"
                        :class="{
                            'cell-active':
                                active && active[0] === r && active[1] === c,
                        }"
                        :style="{
                            background: `var(--viz-seq-${step(value)})`,
                            '--d': r * 12 + c,
                        }"
                        @pointerenter="active = [r, c]"
                    ></span>
                </template>
                <div
                    v-if="active"
                    class="viz-tooltip"
                    :style="{
                        left: `calc(40px + ${((active[1] + 0.5) / 12) * 100}% - ${((active[1] + 0.5) / 12) * 40}px)`,
                        top: `${((active[0] + 1) / 8) * 100}%`,
                    }"
                >
                    <strong
                        >{{ formatNumber(matrix[active[0]][active[1]]) }}
                        {{ unit }}</strong
                    ><span>{{ DAYS[active[0]] }}, {{ range(active[1]) }}</span>
                </div>
            </div>
            <div class="scale" aria-hidden="true">
                <span>Sepi</span>
                <i
                    v-for="s in STEPS + 1"
                    :key="s"
                    :style="{ background: `var(--viz-seq-${s - 1})` }"
                ></i>
                <span>Sibuk</span>
            </div>
            <p class="visually-hidden" aria-live="polite">
                {{ active ? describe(active[0], active[1]) : "" }}
            </p>
            <table class="visually-hidden">
                <caption>
                    {{
                        title
                    }}
                </caption>
                <tr>
                    <th>Hari</th>
                    <th v-for="(h, c) in HOURS" :key="h">{{ range(c) }}</th>
                </tr>
                <tr v-for="(row, r) in matrix" :key="r">
                    <th scope="row">{{ DAYS[r] }}</th>
                    <td v-for="(value, c) in row" :key="c">{{ value }}</td>
                </tr>
            </table>
        </template>
    </figure>
</template>

<style scoped>
.grid {
    position: relative;
    display: grid;
    grid-template-columns: 40px repeat(12, minmax(0, 1fr));
    gap: 3px;
    margin-top: 8px;
}
.col-label,
.row-label {
    font-size: 10.5px;
    color: var(--viz-text-3);
}
.col-label {
    text-align: center;
    font-variant-numeric: tabular-nums;
}
.row-label {
    align-self: center;
}
.cell {
    height: 26px;
    border-radius: 4px;
    animation: cell-in 420ms cubic-bezier(0.16, 1, 0.3, 1) both;
    animation-delay: calc(var(--d) * 6ms);
    transition: box-shadow 140ms ease;
}
.cell-active {
    box-shadow:
        0 0 0 2px var(--viz-surface),
        0 0 0 4px var(--viz-emphasis);
}
.scale {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 4px;
    margin-top: 12px;
    font-size: 11px;
    color: var(--viz-text-3);
}
.scale i {
    width: 18px;
    height: 10px;
    border-radius: 2px;
}
.scale span:first-child {
    margin-right: 4px;
}
.scale span:last-child {
    margin-left: 4px;
}
@keyframes cell-in {
    from {
        opacity: 0;
        transform: scale(0.6);
    }
    to {
        opacity: 1;
        transform: none;
    }
}
</style>
