/**
 * Download rows as a CSV file that spreadsheets open with the right characters.
 *
 * @param {string} fileName
 * @param {Array<Array>} rows The first one has the column names
 */
export function downloadCsv(fileName, rows) {
  const url = URL.createObjectURL(
    new Blob(["﻿" + rows.map((row) => row.map(toCell).join(",")).join("\r\n")], {
      type: "text/csv;charset=utf-8",
    }),
  );
  const link = document.createElement("a");
  link.href = url;
  link.download = fileName;
  link.click();
  URL.revokeObjectURL(url);
}

/**
 * A value as a quoted CSV cell, empty when there is none.
 *
 * Titles come from authors: an apostrophe goes before text that a spreadsheet would
 * run as a formula.
 */
function toCell(value) {
  const text = typeof value === "string" ? value.replace(/^(?=\s*[=+\-@])/, "'") : String(value ?? "");

  return `"${text.replaceAll('"', '""')}"`;
}
