import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import DataTable from '../components/ui/DataTable';

const columns = [{ accessorKey: 'name', header: 'Name' }];
const data = [{ name: 'Alpha' }, { name: 'Beta' }, { name: 'Gamma' }];

it('shows the visible record range and resets pagination when searching', async () => {
    render(<DataTable data={data} columns={columns} pageSize={2} />);

    expect(screen.getByText('Showing 1–2 of 3')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Next page' }));
    expect(screen.getByText('Showing 3–3 of 3')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Next page' })).toBeDisabled();

    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'Alpha' } });
    expect(await screen.findByText('Showing 1–1 of 1')).toBeInTheDocument();
});

it('requests one-based server pages and calculates the range from the supplied page', () => {
    const onPageChange = vi.fn();
    const onPageSizeChange = vi.fn();
    render(
        <DataTable
            data={Array.from({ length: 25 }, (_, index) => ({ name: `Record ${index + 26}` }))}
            columns={columns}
            pageSize={25}
            searchable={false}
            server={{ page: 2, pageCount: 3, total: 53, onPageChange, onPageSizeChange }}
        />,
    );

    expect(screen.getByText('Page 2 of 3')).toBeInTheDocument();
    expect(screen.getByText('Showing 26–50 of 53')).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: 'Previous page' }));
    fireEvent.click(screen.getByRole('button', { name: 'Next page' }));
    expect(onPageChange.mock.calls).toEqual([[1], [3]]);
    fireEvent.change(screen.getByLabelText('Rows per page'), { target: { value: '50' } });
    expect(onPageSizeChange).toHaveBeenCalledWith(50);
});

it('updates the visible row count and returns to page one when the page size changes', () => {
    render(
        <DataTable
            data={Array.from({ length: 30 }, (_, index) => ({ name: `Record ${index + 1}` }))}
            columns={columns}
            pageSize={10}
        />,
    );

    fireEvent.click(screen.getByRole('button', { name: 'Next page' }));
    expect(screen.getByText('Showing 11–20 of 30')).toBeInTheDocument();
    fireEvent.change(screen.getByLabelText('Rows per page'), { target: { value: '20' } });
    expect(screen.getByText('Showing 1–20 of 30')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Previous page' })).toBeDisabled();
});
