import { useState } from 'react';
import { useSelector } from 'react-redux';
import { selectBranch } from '../store/reportSlice';
import { useBranches } from './useBranches';

export function usePageBranch() {
    const selected = useSelector(selectBranch);
    const { branches } = useBranches();
    const [pageBranch, setBranch] = useState('');
    const available = (key) => branches.some((branch) => branch.key === key);
    const branch = (available(pageBranch) ? pageBranch : selected.find(available)) || branches[0]?.key || '';
    return { branch, branches, setBranch };
}
