// Skala sumbu dengan ruang kosong paling sedikit: langkah 1–2–2,5–5 × 10ⁿ,
// 3–6 interval, batas atas selalu di atas nilai tertinggi, dan tick selalu
// bilangan bulat (yang dihitung adalah jumlah arsip/aktivitas).
export function niceScale(value) {
    if (!value || value <= 0) return { max: 4, step: 1, intervals: 4 };
    let best = null;
    for (let intervals = 3; intervals <= 6; intervals++) {
        const raw = value / intervals;
        const power = 10 ** Math.floor(Math.log10(raw));
        for (const m of [1, 2, 2.5, 5, 10]) {
            const step = Math.round(m * power * 1000) / 1000;
            if (step < 1 || !Number.isInteger(step)) continue;
            const max = step * intervals;
            if (max <= value) continue;
            if (!best || max < best.max) best = { max, step, intervals };
            break;
        }
    }

    return best;
}

const number = new Intl.NumberFormat("id-ID");
const compact = new Intl.NumberFormat("id-ID", {
    notation: "compact",
    maximumFractionDigits: 1,
});

export const formatNumber = (value) => number.format(value ?? 0);
export const formatCompact = (value) =>
    Math.abs(value) >= 10000 ? compact.format(value) : number.format(value);

export function formatBytes(bytes = 0) {
    const units = ["B", "KB", "MB", "GB", "TB"];
    let value = bytes;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }

    return `${value.toLocaleString("id-ID", { maximumFractionDigits: value < 10 && unit ? 1 : 0 })} ${units[unit]}`;
}

export const percent = (part, whole) =>
    whole ? `${Math.round((part / whole) * 100)}%` : "0%";
