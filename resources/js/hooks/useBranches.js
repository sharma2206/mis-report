import { useQuery } from '@tanstack/react-query';
import { useSelector } from 'react-redux';
import { branchesApi } from '../services/api';
import { selectUser } from '../store/authSlice';
import { BRANCHES } from '../constants';
import { hasPermission } from '../utils/authorization';

const ALL_BRANCHES = Object.entries(BRANCHES).map(([key, { label, beds }]) => ({ key, label, beds }));

export const useBranches = () => {
    const user = useSelector(selectUser);

    const { data, isLoading } = useQuery({
        queryKey: ['branches'],
        queryFn:  () => branchesApi.list().then(r => r.data),
        staleTime: 1000 * 60 * 60,
        retry: 1,
    });

    if (data?.success && Array.isArray(data.data)) {
        const branches = data.data.map(b => ({
            key:   b.key  || b.slug || b.code,
            label: b.name || b.label,
            beds:  b.beds ?? b.total_beds ?? 0,
        }));
        return { branches, isLoading };
    }

    const branches = hasPermission(user, 'branch.global_access')
        ? ALL_BRANCHES
        : ALL_BRANCHES.filter((branch) => user?.assigned_branches?.includes(branch.key));

    return { branches, isLoading };
};
