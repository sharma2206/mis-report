import { act, renderHook, waitFor } from '@testing-library/react';
import { expect, it } from 'vitest';
import { useBatchState } from '../pages/ImportCenter';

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
