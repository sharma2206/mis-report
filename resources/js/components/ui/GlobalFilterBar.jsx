import { useState, useRef, useEffect } from 'react';
import { DATE_PRESETS } from '../../constants';
import { useDispatch, useSelector } from 'react-redux';
import { motion, AnimatePresence } from 'framer-motion';
import {
    CalendarDays, ChevronDown,
    CheckCircle2, ListFilter
} from 'lucide-react';
import { cn } from '../../utils/cn';
import { today, resolvePresetRange } from '../../utils/dateHelpers';
import {
    selectGlobalFrom, selectGlobalTo,
    selectGfDepartments, selectGfDoctors, selectGfPatientTypes, selectGfGenders,
    selectGfAgeGroups, selectGfPaymentTypes, selectGfSpecialties,
    selectGfWards, selectGfCorporate, selectGfInsurance, selectGfPayers,
    selectGfServiceCategories, selectGfReferralSource,
    selectGfFiltersOpen, toggleGfFiltersOpen, resetAdvancedFilters,
    selectBranch, setDraftFilters, applyDraftFilters, selectDraftFilters
} from '../../store/reportSlice';
import { MultiSelectDropdown } from './MultiSelectDropdown';
import { useBranches } from '../../hooks/useBranches';
import { analyticsApi } from '../../services/api';
import { useQuery } from '@tanstack/react-query';

const PATIENT_TYPES  = ['OP', 'IP', 'Emergency', 'Day Care'];
const GENDERS        = ['Male', 'Female', 'Other'];
const AGE_GROUPS     = ['0-18', '19-40', '41-60', '61+'];
const PAYMENT_TYPES  = ['Cash', 'UPI', 'Card', 'Insurance', 'Corporate', 'TPA'];

const useFilterOptions = (branches) => {
    const branch = Array.isArray(branches) ? branches.join(',') : branches;
    const { data } = useQuery({
        queryKey: ['analytics-filter-options', branch],
        queryFn: () => analyticsApi.filterOptions({ branch }).then(r => r.data),
        enabled: !!branch,
        staleTime: 1000 * 60 * 15,
    });

    return data?.success ? data.data : {};
};

function fmtDisplay(from, to) {
    if (!from) return 'Select date';
    const opts = { day: '2-digit', month: 'short', year: 'numeric' };
    const f = new Date(from + 'T00:00:00').toLocaleDateString('en-IN', opts);
    const t = to ? new Date(to + 'T00:00:00').toLocaleDateString('en-IN', opts) : f;
    return from === to ? f : `${f} - ${t}`;
}

export const GlobalFilterBar = () => {
    const dispatch = useDispatch();
    const { branches } = useBranches();
    const branchOptions = branches.map(b => ({ label: b.label, value: b.key }));

    // Active Redux State
    const activeState = {
        branch:         useSelector(selectBranch),
        dateRange:      { from: useSelector(selectGlobalFrom), to: useSelector(selectGlobalTo) },
        gfDepartments:  useSelector(selectGfDepartments),
        gfDoctors:      useSelector(selectGfDoctors),
        gfPatientTypes: useSelector(selectGfPatientTypes),
        gfGenders:      useSelector(selectGfGenders),
        gfAgeGroups:    useSelector(selectGfAgeGroups),
        gfPaymentTypes: useSelector(selectGfPaymentTypes),
        gfSpecialties:  useSelector(selectGfSpecialties),
        gfWards:        useSelector(selectGfWards),
        gfCorporate:    useSelector(selectGfCorporate),
        gfInsurance:    useSelector(selectGfInsurance),
        gfPayers:       useSelector(selectGfPayers),
        gfServiceCategories: useSelector(selectGfServiceCategories),
        gfReferralSource: useSelector(selectGfReferralSource),
    };
    const advOpen = useSelector(selectGfFiltersOpen);
    const draftFilters = useSelector(selectDraftFilters);

    // Current state (Draft if exists, else Active)
    const current = draftFilters || activeState;

    const setDraft = (key, val) => {
        dispatch(setDraftFilters({ ...current, [key]: val }));
    };

    const { from, to } = current.dateRange;
    const validRange = from && to && from <= to && to <= today();
    const handleApply = () => {
        if (!validRange) return;
        if (!current.branch.length) {
            dispatch(setDraftFilters({ ...current, branch: branchOptions.map(({ value }) => value) }));
        }
        dispatch(applyDraftFilters());
    };
    const handleClear = () => {
        dispatch(resetAdvancedFilters());
        dispatch(setDraftFilters(null));
    };

    const dynOptions = useFilterOptions(current.branch);

    // Date Picker state (Local to date dropdown)
    const [dateOpen, setDateOpen] = useState(false);
    const dateRef = useRef(null);

    useEffect(() => {
        if (!dateOpen) return;
        const h = (e) => { if (!dateRef.current?.contains(e.target)) setDateOpen(false); };
        document.addEventListener('mousedown', h);
        return () => document.removeEventListener('mousedown', h);
    }, [dateOpen]);

    const activeAdvCount = [
        ...current.gfDepartments, ...current.gfDoctors, ...current.gfPatientTypes, ...current.gfGenders,
        ...current.gfAgeGroups, ...current.gfPaymentTypes, ...current.gfSpecialties,
        ...current.gfWards, ...current.gfCorporate, ...current.gfInsurance,
        ...current.gfPayers, ...current.gfServiceCategories, ...current.gfReferralSource
    ].length;

    return (
        <section aria-label="Dashboard filters" className="@container relative z-20 mx-3 mb-4 rounded-xl border border-[var(--color-border)] bg-[var(--color-surface)] shadow-sm sm:mx-5">
            <div className="grid items-end gap-3 p-3 @lg:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)] @3xl:grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)_auto] @3xl:p-4">
                <MultiSelectDropdown
                    label="Branch"
                    options={branchOptions}
                    selected={current.branch}
                    onChange={v => setDraft('branch', v)}
                    defaultLabel="All Branches"
                    searchable
                    fitMenu
                />

                {/* Date Filter */}
                <div className="relative min-w-0" ref={dateRef}>
                    <div className="flex flex-col gap-1">
                        <span className="ml-0.5 text-xs font-semibold text-slate-600">Date range</span>
                        <button
                            type="button"
                            aria-expanded={dateOpen}
                            aria-label={`Date range, ${fmtDisplay(from, to)}`}
                            onClick={() => setDateOpen(!dateOpen)}
                            className={cn(
                                "flex min-h-10 w-full min-w-0 items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-left text-sm font-semibold transition-colors cursor-pointer",
                                dateOpen ? "border-blue-400 ring-2 ring-blue-500/15" : "hover:border-slate-300"
                            )}
                        >
                            <CalendarDays className="size-4 shrink-0 text-slate-400" />
                            <span className="min-w-0 flex-1 text-slate-700">{fmtDisplay(current.dateRange.from, current.dateRange.to)}</span>
                            <ChevronDown className={cn("size-4 shrink-0 text-slate-400 transition-transform", dateOpen && "rotate-180")} />
                        </button>
                    </div>

                    <AnimatePresence>
                        {dateOpen && (
                            <motion.div
                                initial={{ opacity: 0, y: -4 }} animate={{ opacity: 1, y: 0 }} exit={{ opacity: 0, y: -4 }} transition={{ duration: 0.15 }}
                                className="absolute right-0 top-full z-50 mt-2 w-full max-h-[65dvh] overflow-y-auto rounded-xl @lg:w-[max(100%,18rem)] border border-slate-200 bg-white p-3 shadow-xl"
                            >
                                <p className="text-[10px] font-700 uppercase tracking-wider text-slate-400 mb-2">Quick Select</p>
                                <div className="mb-3 grid grid-cols-2 gap-2 @lg:grid-cols-3">
                                    {DATE_PRESETS.map(p => (
                                        <button type="button" key={p.key}
                                            onClick={() => {
                                                const r = resolvePresetRange(p.key);
                                                setDraft('dateRange', { from: r.from, to: r.to });
                                                setDateOpen(false);
                                            }}
                                            className="px-2 py-1.5 rounded-lg text-[11px] font-600 bg-slate-50 text-slate-600 border border-slate-200 hover:border-blue-300 hover:text-blue-700 transition-colors"
                                        >
                                            {p.label}
                                        </button>
                                    ))}
                                </div>
                                <div className="border-t border-slate-100 pt-3">
                                    <p className="text-[10px] font-700 uppercase tracking-wider text-slate-400 mb-2">Custom Range</p>
                                    <div className="grid gap-2 @lg:grid-cols-2">
                                        <label className="grid min-w-0 gap-1 text-xs text-slate-600">
                                            From
                                            <input type="date" value={current.dateRange.from || ''} max={current.dateRange.to || today()}
                                                onChange={e => setDraft('dateRange', { ...current.dateRange, from: e.target.value })}
                                                className="min-w-0 w-full text-[12px] border border-slate-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500/30" />
                                        </label>
                                        <label className="grid min-w-0 gap-1 text-xs text-slate-600">
                                            To
                                            <input type="date" value={current.dateRange.to || ''} min={current.dateRange.from} max={today()}
                                                onChange={e => setDraft('dateRange', { ...current.dateRange, to: e.target.value })}
                                                className="w-full text-[12px] border border-slate-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500/30" />
                                        </label>
                                    </div>
                                    <button type="button" onClick={() => setDateOpen(false)} className="mt-3 w-full py-1.5 bg-slate-800 text-white rounded-lg text-[12px] font-600 hover:bg-slate-700">
                                        Done
                                    </button>
                                </div>
                            </motion.div>
                        )}
                    </AnimatePresence>
                </div>
                <div className="flex flex-wrap items-center justify-between gap-2 @lg:col-span-2 @3xl:col-span-1 @3xl:justify-end">
                    <button
                        type="button"
                        aria-expanded={advOpen}
                        aria-controls="dashboard-more-filters"
                        onClick={() => dispatch(toggleGfFiltersOpen())}
                        className={cn(
                            "inline-flex min-h-10 items-center gap-1.5 rounded-lg border px-3 text-sm font-semibold transition-colors",
                            advOpen || activeAdvCount > 0 ? "bg-white border-blue-200 text-blue-700" : "bg-white border-slate-200 text-slate-600 hover:border-slate-300"
                        )}
                    >
                        <ListFilter className="w-3.5 h-3.5" />
                        <span>More Filters</span>
                        {activeAdvCount > 0 && <span className="ml-1 px-1.5 py-0.5 rounded bg-blue-100 text-blue-700 text-[10px]">{activeAdvCount}</span>}
                        <ChevronDown className={cn("w-3 h-3 transition-transform ml-1", advOpen && "rotate-180")} />
                    </button>
                    <div className="flex items-center gap-2">
                        {draftFilters && (
                            <button type="button" onClick={handleClear} className="min-h-10 rounded-lg px-2 text-sm font-semibold text-slate-600 hover:bg-slate-100 transition-colors">
                                Reset
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={handleApply}
                            disabled={!draftFilters || !validRange}
                            className={cn(
                                "inline-flex min-h-10 items-center gap-1.5 rounded-lg px-3 text-sm font-semibold transition-colors",
                                draftFilters && validRange
                                    ? "bg-blue-600 text-white hover:bg-blue-700 shadow-sm"
                                    : "bg-slate-100 text-slate-400 cursor-not-allowed"
                            )}
                        >
                            <CheckCircle2 className="w-3.5 h-3.5" /> Apply Filters
                        </button>
                    </div>
                </div>
            </div>

            {/* COLLAPSIBLE - Advanced Filters */}
            <AnimatePresence>
                {advOpen && (
                    <motion.div
                        id="dashboard-more-filters"
                        initial={{ opacity: 0 }}
                        animate={{ opacity: 1 }}
                        exit={{ opacity: 0 }}
                        transition={{ duration: 0.2 }}
                        className="rounded-b-xl border-t border-[var(--color-border)] bg-[var(--color-surface-secondary)]"
                    >
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(min(100%,9rem),1fr))] gap-3 p-3 @3xl:p-4">
                            <MultiSelectDropdown
                                label="Department"
                                options={dynOptions.departments || []}
                                selected={current.gfDepartments}
                                onChange={v => setDraft('gfDepartments', v)}
                                defaultLabel="All Depts"
                                searchable
                                fitMenu
                            />

                            <MultiSelectDropdown
                                label="Specialty"
                                options={dynOptions.specialties || []}
                                selected={current.gfSpecialties}
                                onChange={v => setDraft('gfSpecialties', v)}
                                defaultLabel="All Specialties"
                                searchable
                                fitMenu
                            />

                            <MultiSelectDropdown
                                label="Doctor"
                                options={dynOptions.doctors || []}
                                selected={current.gfDoctors || []}
                                onChange={v => setDraft('gfDoctors', v)}
                                defaultLabel="All Doctors"
                                searchable
                                fitMenu
                            />

                            <MultiSelectDropdown
                                label="Patient Type"
                                options={PATIENT_TYPES}
                                selected={current.gfPatientTypes}
                                onChange={v => setDraft('gfPatientTypes', v)}
                                defaultLabel="All Types"
                                fitMenu
                            />
                            <MultiSelectDropdown label="Payment Type" options={PAYMENT_TYPES} selected={current.gfPaymentTypes} onChange={v => setDraft('gfPaymentTypes', v)} defaultLabel="All Payments" fitMenu />
                            <MultiSelectDropdown label="Payer" options={dynOptions.payers || []} selected={current.gfPayers} onChange={v => setDraft('gfPayers', v)} defaultLabel="All Payers" searchable fitMenu />
                            <MultiSelectDropdown label="Insurance" options={dynOptions.insurance || []} selected={current.gfInsurance} onChange={v => setDraft('gfInsurance', v)} defaultLabel="All Insurance" searchable fitMenu />
                            <MultiSelectDropdown label="Corporate" options={dynOptions.corporate || []} selected={current.gfCorporate} onChange={v => setDraft('gfCorporate', v)} defaultLabel="All Corporate" searchable fitMenu />
                            <MultiSelectDropdown label="Ward" options={dynOptions.wards || []} selected={current.gfWards} onChange={v => setDraft('gfWards', v)} defaultLabel="All Wards" searchable fitMenu />
                            <MultiSelectDropdown label="Service Category" options={dynOptions.service_categories || []} selected={current.gfServiceCategories} onChange={v => setDraft('gfServiceCategories', v)} defaultLabel="All Services" searchable fitMenu />
                            <MultiSelectDropdown label="Gender" options={GENDERS} selected={current.gfGenders} onChange={v => setDraft('gfGenders', v)} defaultLabel="All Genders" fitMenu />
                            <MultiSelectDropdown label="Age Group" options={AGE_GROUPS} selected={current.gfAgeGroups} onChange={v => setDraft('gfAgeGroups', v)} defaultLabel="All Ages" fitMenu />
                        </div>
                    </motion.div>
                )}
            </AnimatePresence>
        </section>
    );
};
