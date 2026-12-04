import test from "node:test";
import assert from "node:assert/strict";
import { archiveFormPayload, summarizeArchiveProgress } from "../../resources/js/utils/archiveFormUx.js";

test("archive payload excludes legacy fields loaded during edit and follows active fields", () => {
    const form = {
        archive_type_id: 4, title: "Judul baru", keywords: "cuti",
        year: 2025, document_number: "SK/1", document_date: "2025-10-01",
        unit: "Kepegawaian", description: "Catatan lama", metadata: { 12: "Rincian" },
    };
    const fields = [
        { key: "judul_arsip", active: true },
        { key: "kata_kunci", active: true },
    ];
    assert.deepEqual(archiveFormPayload(form, fields), {
        archive_type_id: 4, title: "Judul baru", keywords: "cuti", metadata: { 12: "Rincian" },
    });
    assert.deepEqual(archiveFormPayload(form, fields.map((field) => ({ ...field, active: false }))), {
        archive_type_id: 4, metadata: { 12: "Rincian" },
    });
    assert.equal(form.year, 2025);
});

test("only shows sections configured as active by Admin", () => {
    const base = {
        categoryId: 1,
        form: { archive_type_id: "", title: "", year: "" },
        limits: { max_file_kb: 10240, max_files: 5 },
    };

    assert.deepEqual(
        summarizeArchiveProgress(base).sections.map((section) => section.id),
        ["archive-classification"],
    );

    assert.deepEqual(
        summarizeArchiveProgress({
            ...base,
            form: { ...base.form, archive_type_id: "4" },
            type: {
                id: 4,
                archive_category_id: 1,
                active: true,
                fields: [
                    {
                        id: 99,
                        key: "judul_arsip",
                        type: "text",
                        required: true,
                    },
                ],
            },
        }).sections.map((section) => section.id),
        ["archive-classification", "archive-information"],
    );

    assert.equal(
        summarizeArchiveProgress({
            ...base,
            form: { ...base.form, archive_type_id: "4" },
            type: {
                id: 4,
                archive_category_id: 1,
                active: true,
                fields: [
                    {
                        id: 99,
                        key: "judul_arsip",
                        type: "text",
                        required: false,
                    },
                ],
            },
        }).ready,
        true,
    );
});
