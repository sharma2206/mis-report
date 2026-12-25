import { useState } from 'react';
import { useQueries } from '@tanstack/react-query';
import { ChevronDown, GitCompare } from 'lucide-react';
import { analyticsApi } from '../../services/api';
import { YearOverYearComparison } from './YearOverYearComparison';

const patientMetrics = [
    { key: 'op_visits', label: 'OP visits' },
    { key: 'ip_admissions', label: 'IP admissions' },
    { key: 'ip_discharges', label: 'IP discharges' },
    { key: 'er_visits', label: 'ER visits' },
];
const orderMetrics = [
    { key: 'orders', label: 'Orders' },
    { key: 'completed', label: 'Completed orders' },
];
const modules = {
    surgery: ['Surgery', [
        { key: 'surgeries', label: 'Surgeries' },
        { key: 'completed', label: 'Completed surgeries' },
        { key: 'cancelled', label: 'Cancelled surgeries' },
        { key: 'major', label: 'Major surgeries' },
    ]],
    doctors: ['Doctor', [
        { key: 'revenue', label: 'Doctor revenue', money: true },
        { key: 'doctors', label: 'Billing doctors' },
    ]],
    departments: ['Department', [
        { key: 'revenue', label: 'Net revenue', money: true },
        { key: 'ip_admissions', label: 'IP admissions' },
    ]],
    pharmacy: ['Pharmacy', [
        { key: 'revenue', label: 'Pharmacy revenue', money: true },
        { key: 'transactions', label: 'Billing items' },
    ]],
    lab: ['Laboratory', orderMetrics],
    radiology: ['Radiology', orderMetrics],
    patients: ['Patient', patientMetrics],
    encounters: ['Encounter', patientMetrics],
    registration: ['Registration', [{ key: 'registrations', label: 'Registrations' }]],
    payments: ['Payment', [
        { key: 'collections', label: 'Collections', money: true },
        { key: 'collection_transactions', label: 'Collection transactions' },
    ]],
};

export function PageComparison({ module, branch, to, filters, disabled = false }) {
    const [open, setOpen] = useState(false);
    const [years, setYears] = useState(null);
    const year = years?.year ?? Number(to?.slice(0, 4));
    const previousYear = years?.previousYear ?? year - 1;
    const [label, metrics] = modules[module];
    const [current, previous] = useQueries({
        queries: [year, previousYear].map(value => ({
            queryKey: ['page-comparison', module, branch, value, filters],
            queryFn: async () => {
                const { data } = await analyticsApi.pageComparison(module, { branch, ...filters, year: value });
                return data.data;
            },
            enabled: open && !disabled && !!branch?.length && !!value,
        })),
    });

    return (
        <div className="space-y-3">
            <button type="button" className="workspace-control" disabled={disabled || !branch?.length}
                aria-expanded={open && !disabled} onClick={() => setOpen(!open)}>
                <GitCompare className="size-4" aria-hidden="true" />
                {label} comparison
                <ChevronDown className={open ? 'size-4 rotate-180' : 'size-4'} aria-hidden="true" />
            </button>
            {open && !disabled && (
                <YearOverYearComparison title={`${label} year-over-year comparison`} metrics={metrics}
                    year={year} previousYear={previousYear} onYearsChange={setYears}
                    data={{ current: current.data, previous: previous.data }}
                    isLoading={current.isLoading || previous.isLoading}
                    error={current.isError || previous.isError}
                    onRetry={() => Promise.all([current.refetch(), previous.refetch()])} />
            )}
        </div>
    );
}
