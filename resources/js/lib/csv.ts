export type CsvValue = string | number | null | undefined;

function cell(value: CsvValue) {
    const text = String(value ?? '');
    const safe = typeof value === 'string' && /^[=+\-@\t\r]/.test(text) ? `'${text}` : text;

    return `"${safe.replaceAll('"', '""')}"`;
}

export function downloadCsv(filename: string, headers: string[], rows: CsvValue[][]) {
    const csv = [headers, ...rows].map((row) => row.map(cell).join(',')).join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob(['\uFEFF', csv], { type: 'text/csv;charset=utf-8' }));
    link.download = `${filename}.csv`;
    link.click();
    URL.revokeObjectURL(link.href);
}
