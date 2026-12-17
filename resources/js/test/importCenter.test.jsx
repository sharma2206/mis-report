import { act, fireEvent, render, renderHook, screen, waitFor } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import { File as FileIcon } from 'lucide-react';
import { ReportCard } from '../components/import/ReportCard';
import { misApi } from '../services/api';
import { useBatchState } from '../pages/ImportCenter';
import { scanCsvFile, tsToYMD } from '../utils/csvScanner';

it('scans surgery start dates with a scheduled date fallback, ignoring booking dates', async () => {
    const file = new File([
        'Surgery Booking Date and Time,Surgery Start Date and Time,Surgery Scheduled Date Time\n' +
        '2026-01-01,"02/01/2026, 08:00 am",\n' +
        '2026-01-01,,"03/01/2026, 10:00 am"',
    ], 'surgery.csv');

    const result = await scanCsvFile(file, 'surgery');
    expect(tsToYMD(result.min)).toBe('2026-01-02');
    expect(tsToYMD(result.max)).toBe('2026-01-03');
});

it('recognizes a selected bill report, scans its creation date and replaces a repeated selection', async () => {
    const { result } = renderHook(useBatchState);
    const csv = new File(['Bill Date,Remark,Bill / Refund Creation Date Time\r\n2026-11-01,"Quoted, with ""quotes""\nand a newline","27/11/2026, 09:00 am"'], 'Bill_Item.csv');
    act(() => result.current.addFiles([csv]));
    await waitFor(() => expect(result.current.items[0].status).toBe('ready'));
    expect(result.current.items[0].fieldName).toBe('bill_file');
    expect(result.current.perFilePeriods[0].to).toBe('2026-11-27');
    act(() => result.current.addFiles([csv]));
    await waitFor(() => expect(result.current.items[0].status).toBe('ready'));
    expect(result.current.items).toHaveLength(1);
});

it.each([
    ['bill_items', 'billRange', 'Bill No\nBILL-1'],
    ['package', 'packageRange', 'Bill No,Bill Date Time\nBILL-1,2026-11-27\nBILL-2,2026-11-28'],
])('previews %s and shows the added and skipped counts after confirmation', async (type, method, contents) => {
    const days = [{ date: '2026-11-27', incoming: 5, existing: 4, new: 2, duplicates: 3, replace: 0 }];
    const upload = vi.spyOn(misApi, method)
        .mockResolvedValueOnce({ data: { type, branch: 'chromepet', days, approval: 'preview-token' } })
        .mockResolvedValueOnce({ data: { success: true, days } });
    try {
        const { container } = render(<ReportCard typeKey={type} label={type} icon={FileIcon} branch="chromepet" />);
        const csv = new File([contents], `${type}.csv`, { type: 'text/csv' });
        fireEvent.change(container.querySelector('input[type=file]'), { target: { files: [csv] } });
        const confirm = await screen.findByRole('button', { name: 'Import new rows' });
        expect(screen.getByText('5 incoming · 2 new · 3 to skip', { exact: false })).toBeInTheDocument();
        expect(upload.mock.calls[0][1].has('confirm')).toBe(false);
        fireEvent.click(confirm);
        expect(await screen.findByText('2 added · 3 skipped')).toBeInTheDocument();
        expect(upload.mock.calls[1][1].get('approval')).toBe('preview-token');
    } finally {
        upload.mockRestore();
    }
});
