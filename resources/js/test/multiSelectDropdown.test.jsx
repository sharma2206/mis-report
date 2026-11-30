import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { MultiSelectDropdown } from '../components/ui/MultiSelectDropdown';

afterEach(cleanup);

describe('MultiSelectDropdown', () => {
    it('searches options that use API name and key fields', () => {
        render(
            <MultiSelectDropdown
                label="Branch"
                options={[{ key: 'chromepet', name: 'Chromepet' }]}
                selected={[]}
                onChange={vi.fn()}
                searchable
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'All' }));
        fireEvent.change(screen.getByPlaceholderText('Search...'), {
            target: { value: 'chrome' },
        });

        expect(screen.getByRole('button', { name: 'Chromepet' })).toBeInTheDocument();
    });

    it('falls back to the value when an object has no label', () => {
        const onChange = vi.fn();
        render(
            <MultiSelectDropdown
                options={[{ value: 'Insurance' }]}
                selected={[]}
                onChange={onChange}
                searchable
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'All' }));
        fireEvent.change(screen.getByPlaceholderText('Search...'), {
            target: { value: 'insur' },
        });
        fireEvent.click(screen.getByRole('button', { name: 'Insurance' }));

        expect(onChange).toHaveBeenCalledWith(['Insurance']);
    });
});
