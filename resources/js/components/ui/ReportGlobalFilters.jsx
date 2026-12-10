import { useDispatch, useSelector } from 'react-redux';
import { useBranches } from '../../hooks/useBranches';
import { selectBranch, setBranch } from '../../store/reportSlice';
import { DateRangeFilter } from './DateRangeFilter';
import { MultiSelectDropdown } from './MultiSelectDropdown';

export function ReportBranchFilter() {
    const dispatch = useDispatch();
    const branch = useSelector(selectBranch);
    const { branches } = useBranches();
    const options = branches.map(({ label, key }) => ({ label, value: key }));

    return (
        <MultiSelectDropdown
            label="Branches"
            options={options}
            selected={branch.filter((key) => options.some(({ value }) => value === key))}
            onChange={(values) => dispatch(setBranch(values.length ? values : options.map(({ value }) => value)))}
            defaultLabel="All branches"
            className="min-w-40"
            fitMenu
        />
    );
}

export function ReportGlobalFilters({ showBranch = true }) {
    return (
        <section aria-label="Report filters" className="no-print flex flex-wrap items-end gap-3 border-b border-[var(--color-border)] bg-[var(--color-surface)] px-4 py-3 sm:px-6">
            {showBranch && <ReportBranchFilter />}
            <DateRangeFilter />
        </section>
    );
}
