import { useDispatch, useSelector } from 'react-redux';
import { useBranches } from '../../hooks/useBranches';
import { selectBranch, setBranch } from '../../store/reportSlice';
import { DateRangeFilter } from './DateRangeFilter';
import { BranchPicker } from './BranchPicker';

export function ReportBranchFilter() {
    const dispatch = useDispatch();
    const branch = useSelector(selectBranch);
    const { branches } = useBranches();
    const options = branches.map(({ label, key }) => ({ label, value: key }));

    return (
        <BranchPicker
            options={options}
            selected={branch}
            onChange={(values) => dispatch(setBranch(values))}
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
