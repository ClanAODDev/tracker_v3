import { Download } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { downloadCsv, type CsvValue } from '@/lib/csv';

interface CsvButtonProps {
    filename: string;
    headers: string[];
    rows: () => CsvValue[][];
    disabled?: boolean;
    label?: string;
}

export function CsvButton({ filename, headers, rows, disabled, label = 'CSV' }: CsvButtonProps) {
    return (
        <Button type="button" size="sm" variant="outline" disabled={disabled} onClick={() => downloadCsv(filename, headers, rows())}>
            <Download /> {label}
        </Button>
    );
}
