// Ikon per klasifikasi dipilih dari kata kunci nama, sehingga klasifikasi baru
// buatan admin tetap mendapat ikon yang sesuai; sisanya memakai map.
// Dicocokkan sebagai kata utuh: "publikasi" tidak boleh terbaca "kas".
const rules = [
    [/\b(sekretariat|administrasi|surat|persuratan)\b/, "mails"],
    [/\b(kepegawaian|pegawai|sdm|personalia)\b/, "id-card"],
    [/\b(perencanaan|rencana|program|evaluasi)\b/, "chart-gantt"],
    [/\b(keuangan|anggaran|kas)\b/, "wallet"],
    [/\b(aset|barang|inventaris|bmd)\b/, "boxes"],
    [/\b(dokumentasi|publikasi|media|humas)\b/, "camera"],
    [/\b(hukum|regulasi|peraturan)\b/, "landmark"],
];

export function categoryIcon(name = "") {
    const lower = name.toLowerCase();

    return rules.find(([pattern]) => pattern.test(lower))?.[1] || "folder";
}
