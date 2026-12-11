import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { useDispatch, useSelector } from 'react-redux';
import {
    setBranch, setGlobalRange,
    setGfDepartments, setGfDoctors, setGfPatientTypes,
    setGfGenders, setGfAgeGroups, setGfPaymentTypes,
    setGfSpecialties, setGfWards,
    setGfCorporate, setGfInsurance, setGfPayers, setGfServiceCategories, setGfReferralSource,
    selectBranch, selectGlobalFrom, selectGlobalTo,
    selectAdvancedFilterParams
} from '../store/reportSlice';

const advancedActions = {
    departments: setGfDepartments,
    doctors: setGfDoctors,
    patient_types: setGfPatientTypes,
    genders: setGfGenders,
    age_groups: setGfAgeGroups,
    payment_types: setGfPaymentTypes,
    specialties: setGfSpecialties,
    wards: setGfWards,
    corporate: setGfCorporate,
    insurance: setGfInsurance,
    payers: setGfPayers,
    service_categories: setGfServiceCategories,
    referral_source: setGfReferralSource,
};

export function useUrlFilters() {
    const [searchParams, setSearchParams] = useSearchParams();
    const dispatch = useDispatch();
    const [initialized, setInitialized] = useState(false);

    const branch = useSelector(selectBranch);
    const from = useSelector(selectGlobalFrom);
    const to = useSelector(selectGlobalTo);
    const advParams = useSelector(selectAdvancedFilterParams);

    // 1. On Mount: Read URL and update Redux
    useEffect(() => {
        if (initialized) return;

        const pBranch = searchParams.get('branch');
        if (pBranch) {
            dispatch(setBranch(pBranch.split(',')));
        }

        const pFrom = searchParams.get('from');
        const pTo = searchParams.get('to');
        if (/^\d{4}-\d{2}-\d{2}$/.test(pFrom ?? '') && /^\d{4}-\d{2}-\d{2}$/.test(pTo ?? '') && pFrom <= pTo && (pFrom !== from || pTo !== to)) {
            dispatch(setGlobalRange({ from: pFrom, to: pTo }));
        }

        for (const [key, action] of Object.entries(advancedActions)) {
            if (searchParams.has(key)) {
                dispatch(action(searchParams.getAll(key).flatMap(value => value.split(',')).filter(Boolean)));
            }
        }
        setInitialized(true);
    }, [dispatch, from, initialized, searchParams, to]);

    // 2. On State Change: Update URL
    useEffect(() => {
        if (!initialized) return;

        const newParams = new URLSearchParams(searchParams);
        for (const key of ['branch', 'from', 'to', ...Object.keys(advancedActions)]) {
            newParams.delete(key);
        }
        
        if (branch && branch.length > 0) {
            newParams.set('branch', Array.isArray(branch) ? branch.join(',') : branch);
        }
        if (from && to) {
            newParams.set('from', from);
            newParams.set('to', to);
        }

        // Loop over the advanced filter params mapping from Redux
        // advParams returns keys like 'departments[]' or 'doctors[]' but for URL we want 'departments'
        Object.entries(advParams).forEach(([key, val]) => {
            if (Array.isArray(val) && val.length > 0) {
                const cleanKey = key.replace('[]', '');
                newParams.set(cleanKey, val.join(','));
            }
        });

        // Don't update URL if it hasn't changed (prevents history spam)
        if (newParams.toString() !== searchParams.toString()) {
            setSearchParams(newParams, { replace: true });
        }
    }, [branch, from, to, advParams, initialized, searchParams, setSearchParams]);
}
