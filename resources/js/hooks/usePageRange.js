import { useState } from 'react';
import { useSelector } from 'react-redux';
import { selectGlobalFrom, selectGlobalTo } from '../store/reportSlice';

export function usePageRange() {
    const globalFrom = useSelector(selectGlobalFrom);
    const globalTo = useSelector(selectGlobalTo);
    const [pageRange, setPageRange] = useState(null);

    return {
        from: pageRange?.from ?? globalFrom,
        to: pageRange?.to ?? globalTo,
        setPageRange,
        resetPageRange: () => setPageRange(null),
        hasPageRange: pageRange !== null,
    };
}
