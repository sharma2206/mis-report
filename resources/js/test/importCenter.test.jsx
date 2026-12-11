import { act, renderHook, waitFor } from '@testing-library/react';
import { expect, it } from 'vitest';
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
