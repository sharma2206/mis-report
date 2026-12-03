import { useDispatch, useSelector } from 'react-redux';
import { useBranches } from '../../hooks/useBranches';
import { selectBranch, setBranch } from '../../store/reportSlice';
import { DateRangeFilter } from './DateRangeFilter';
import { MultiSelectDropdown } from './MultiSelectDropdown';

export function ReportGlobalFilters({ showBranch = true }) {
    const dispatch = useDispatch();
    const branch = useSelector(selectBranch);
    const { branches } = useBranches();
    const options = branches.map(({ label, key }) => ({ label, value: key }));

    return (
        <section aria-label="Global report filters" className="no-print flex flex-wrap items-center gap-3 border-b border-slate-200 bg-white px-5 py-2">
            <span className="text-xs font-semibold text-slate-600">Global filters</span>
            {showBranch && (
                <MultiSelectDropdown
                    options={options}
                    selected={branch.filter((key) => options.some(({ value }) => value === key))}
                    onChange={(values) => dispatch(setBranch(values.length ? values : options.map(({ value }) => value)))}
                    defaultLabel="All branches"
                    className="w-44"
                />
            )}
            <DateRangeFilter />
        </section>
    );
}
