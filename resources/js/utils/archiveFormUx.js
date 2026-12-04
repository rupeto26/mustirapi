export function archiveFormPayload(form, fields) {
    const payload = { archive_type_id: form.archive_type_id, metadata: form.metadata };
    if (fields.some((field) => field.active && field.key === "judul_arsip")) payload.title = form.title;
    if (fields.some((field) => field.active && field.key === "kata_kunci")) payload.keywords = form.keywords;
    return payload;
}

// Keep these checks aligned with ArchiveController and ArchiveStorage. File
// contents, permissions, and the remaining storage quota are checked by PHP.
const FILE_EXTENSIONS = new Set([
    "pdf",
    "jpg",
    "jpeg",
    "png",
    "webp",
    "mp4",
    "docx",
    "xlsx",
    "pptx",
]);
const hasValue = (value) =>
    value != null &&
    (Array.isArray(value)
        ? value.length > 0
        : typeof value === "string"
          ? value.trim().length > 0
          : true);
const textFits = (value, max) =>
    typeof value === "string" && hasValue(value) && [...value].length <= max;
const validYear = (value) =>
    hasValue(value) &&
    /^(?:\d{4})$/.test(String(value)) &&
    Number(value) >= 1900 &&
    Number(value) <= 2200;

function validDate(value) {
    if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(value))
        return false;
    const [year, month, day] = value.split("-").map(Number);
    const date = new Date(0);
    date.setUTCFullYear(year, month - 1, day);
    return (
        year > 0 &&
        date.getUTCFullYear() === year &&
        date.getUTCMonth() === month - 1 &&
        date.getUTCDate() === day
    );
}

export function fileSelectionErrors(files = [], limits = {}) {
    const chosen = Array.from(files || []);
    const maxFiles = Number.isFinite(Number(limits.max_files))
        ? Number(limits.max_files)
        : 5;
    const maxKb = Number.isFinite(Number(limits.max_file_kb))
        ? Number(limits.max_file_kb)
        : 10240;
    const errors = [];
    if (chosen.length > maxFiles) {
        errors.push(`Pilih maksimal ${maxFiles} file utama.`);
    }
    for (const file of chosen) {
        const name = String(file?.name || "File");
        const extension = name.includes(".")
            ? name.split(".").at(-1).toLowerCase()
            : "";
        if (!FILE_EXTENSIONS.has(extension)) {
            errors.push(
                `${name}: format tidak didukung. Gunakan PDF, JPG, PNG, WEBP, MP4, DOCX, XLSX, atau PPTX.`,
            );
        }
        if (
            !Number.isFinite(file?.size) ||
            file.size < 0 ||
            file.size > maxKb * 1024
        ) {
            errors.push(
                `${name}: ukuran file harus maksimal ${new Intl.NumberFormat("id-ID").format(maxKb / 1024)} MB.`,
            );
        }
    }
    return errors;
}

export function metadataFieldComplete(
    field,
    value,
    file,
    { editing = false, limits = {} } = {},
) {
    if (field.type === "file") {
        return (
            editing ||
            Boolean(
                file &&
                !fileSelectionErrors([file], { ...limits, max_files: 1 })
                    .length,
            )
        );
    }
    if (!hasValue(value)) return false;
    switch (field.type) {
        case "text":
        case "textarea":
            return textFits(value, 10000);
        case "number":
            return (
                ["string", "number"].includes(typeof value) &&
                /^[+-]?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?$/i.test(
                    String(value).trim(),
                ) &&
                Number.isFinite(Number(value))
            );
        case "date":
            return validDate(value);
        case "datetime": {
            const match =
                typeof value === "string" &&
                value.match(
                    /^(\d{4}-\d{2}-\d{2})[T ](\d{2}):(\d{2})(?::(\d{2})(?:\.\d+)?)?(Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)?$/,
                );
            return Boolean(
                match &&
                validDate(match[1]) &&
                Number(match[2]) < 24 &&
                Number(match[3]) < 60 &&
                Number(match[4] || 0) < 60 &&
                (!match[5] || Number.isFinite(Date.parse(value))),
            );
        }
        case "url":
            if (!textFits(value, 2000)) return false;
            try {
                const url = new URL(value);
                return (
                    ["http:", "https:"].includes(url.protocol) &&
                    Boolean(url.hostname)
                );
            } catch {
                return false;
            }
        case "select":
        case "radio":
            return (
                typeof value === "string" &&
                (field.options || []).includes(value)
            );
        case "checkbox":
            return (
                Array.isArray(value) &&
                value.every(
                    (choice) =>
                        typeof choice === "string" &&
                        (field.options || []).includes(choice),
                )
            );
        default:
            return false;
    }
}

export function summarizeArchiveProgress({
    categoryId,
    type,
    form = {},
    fields = type?.fields || [],
    files = [],
    metaFiles = {},
    editing = false,
    limits = {},
    serverErrors = {},
} = {}) {
    const activeFields = fields.filter((field) => field.active !== false);
    const metadataFields = activeFields.filter(
        (field) => !["judul_arsip", "kata_kunci"].includes(field.key),
    );
    const sections = [
        {
            id: "archive-classification",
            label: "Kategori",
            icon: "folder",
            tasks: [
                {
                    key: "category",
                    complete:
                        Number.isInteger(Number(categoryId)) &&
                        Number(categoryId) > 0,
                },
                {
                    key: "archive_type_id",
                    complete: Boolean(
                        type?.id &&
                        String(type.id) === String(form.archive_type_id) &&
                        (type.archive_category_id == null ||
                            String(type.archive_category_id) ===
                                String(categoryId)) &&
                        (editing || type.active !== false),
                    ),
                },
            ],
        },
    ];
    const titleField = activeFields.find((field) => field.key === "judul_arsip");
    const keywordField = activeFields.find((field) => field.key === "kata_kunci");
    if (type && titleField) {
        const tasks = [{
            key: "title",
            complete:
                !titleField.required && !hasValue(form.title)
                    ? true
                    : textFits(form.title, 255),
        }];
        if (keywordField?.required || hasValue(form.keywords)) {
            tasks.push({
                key: "keywords",
                complete: textFits(form.keywords, 2000),
            });
        }
        sections.push({
            id: "archive-information",
            label: titleField.label,
            icon: "document",
            tasks,
        });
    }
    if (metadataFields.length) {
        const tasks = [];
        for (const field of metadataFields) {
            // The update endpoint prohibits metadata files and retains the stored files.
            if (editing && field.type === "file") continue;
            const value = form.metadata?.[field.id];
            const file = metaFiles[field.id];
            const complete = metadataFieldComplete(field, value, file, {
                editing,
                limits,
            });
            const provided =
                field.type === "file" ? Boolean(file) : hasValue(value);
            if (field.required || (provided && !complete)) {
                tasks.push({
                    key: `${field.type === "file" ? "metadata_files" : "metadata"}.${field.id}`,
                    complete,
                });
            }
        }
        sections.push({
            id: "archive-metadata",
            label: "Rincian arsip",
            icon: "settings",
            tasks,
        });
    }

    // A failed server check is a real outstanding correction, including a check
    // on an optional field. Never show 100% while such errors remain unresolved.
    for (const [key, messages] of Object.entries(serverErrors || {})) {
        if (!hasValue(messages)) continue;
        const matches = sections
            .flatMap((section) => section.tasks)
            .filter(
                (task) =>
                    key === task.key ||
                    key.startsWith(`${task.key}.`) ||
                    task.key.startsWith(`${key}.`),
            );
        if (matches.length) {
            matches.forEach((task) => {
                task.complete = false;
            });
            continue;
        }
        const target = key.startsWith("metadata")
            ? "archive-metadata"
            : ["category", "archive_type_id"].includes(key)
                ? "archive-classification"
                : "archive-information";
        (
            sections.find((section) => section.id === target) || sections[0]
        ).tasks.push({ key, complete: false });
    }

    const summary = sections.map(({ tasks, ...section }) => {
        const done = tasks.filter((task) => task.complete).length;
        return {
            ...section,
            done,
            total: tasks.length,
            complete: done === tasks.length,
        };
    });
    const done = summary.reduce((sum, section) => sum + section.done, 0);
    const total = summary.reduce((sum, section) => sum + section.total, 0);
    const invalidKeys = [
        ...new Set(
            sections.flatMap((section) =>
                section.tasks
                    .filter((task) => !task.complete)
                    .map((task) => task.key),
            ),
        ),
    ];
    return {
        done,
        total,
        percent: total ? Math.floor((done / total) * 100) : 0,
        remaining: total - done,
        sections: summary,
        ready: done === total,
        invalidKeys,
        nextSection: summary.find((section) => !section.complete)?.id || null,
    };
}
