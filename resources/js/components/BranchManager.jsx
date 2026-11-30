import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import client from '../services/api';

const url = '/admin/branches';
const empty = { key: '', name: '', hospital_id: '', bed_count: 0, is_active: true };
const inputClass = 'w-full rounded border border-slate-300 px-2 py-1.5';

export default function BranchManager() {
    const [form, setForm] = useState(null);
    const [confirm, setConfirm] = useState(null);
    const cache = useQueryClient();
    const list = useQuery({ queryKey: ['branch-management'], queryFn: async () => (await client.get(url)).data });
    const mutation = useMutation({
        mutationFn: ({ action, id, data }) => {
            if (action === 'deactivate') return client.delete(`${url}/${id}`);
            if (id) return client.put(`${url}/${id}`, data);
            return client.post(url, data);
        },
        onSuccess: async () => {
            setForm(null);
            setConfirm(null);
            await Promise.all(['branch-management', 'branches'].map(key => cache.invalidateQueries({ queryKey: [key] })));
        },
    });
    const hospitals = list.data?.hospitals ?? [];
    const open = value => {
        mutation.reset();
        setConfirm(null);
        setForm(value);
    };
    const set = (field, value) => setForm(previous => ({ ...previous, [field]: value }));
    const save = event => {
        event.preventDefault();
        const { id, key, name, hospital_id, bed_count, is_active } = form;
        mutation.mutate({ id, data: { ...(id ? {} : { key }), name, hospital_id, bed_count, is_active } });
    };
    const error = mutation.error?.response?.data;

    return <div className="space-y-3 text-sm">
        <button type="button" className="rounded bg-blue-700 px-3 py-2 text-white" disabled={!hospitals.length || mutation.isPending}
            onClick={() => open({ ...empty, hospital_id: hospitals[0].id })}>Add branch</button>
        {list.isLoading && <p>Loading branches…</p>}
        {list.isError && <p role="alert">Could not load branches. <button type="button" onClick={() => list.refetch()}>Retry</button></p>}
        {list.data && !hospitals.length && <p>Create a hospital before adding a branch.</p>}
        {list.data && !list.data.data.length && <p>No branches configured.</p>}
        {list.data?.data.map(branch => <div key={branch.id} className="flex flex-wrap items-center gap-3 rounded border p-3">
            <div className="flex-1">
                <p className="font-semibold">{branch.name} <span className="font-normal text-slate-500">({branch.key})</span></p>
                <p className="text-slate-600">{hospitals.find(h => h.id === branch.hospital_id)?.name} · {branch.bed_count} beds · {branch.is_active ? 'Active' : 'Inactive'}</p>
            </div>
            <button type="button" disabled={mutation.isPending} className="underline" onClick={() => open(branch)}>Edit</button>
            {branch.is_active && <button type="button" disabled={mutation.isPending} className="text-red-700 underline"
                onClick={() => { open(null); setConfirm(branch); }}>Deactivate</button>}
        </div>)}
        {confirm && <div className="rounded border p-3">
            <p>Deactivate {confirm.name}? This keeps its historical records and removes it from active branch selection.</p>
            <button type="button" disabled={mutation.isPending} className="mr-4 text-red-700 underline"
                onClick={() => mutation.mutate({ action: 'deactivate', id: confirm.id })}>Confirm deactivation</button>
            <button type="button" disabled={mutation.isPending} onClick={() => setConfirm(null)}>Cancel</button>
        </div>}
        {form && <form onSubmit={save} className="grid gap-3 rounded border p-3 sm:grid-cols-2">
            <label>Branch name<input className={inputClass} value={form.name} maxLength={255} required onChange={e => set('name', e.target.value)} /></label>
            <label>Branch key<input className={inputClass} value={form.key} maxLength={50} required readOnly={!!form.id}
                pattern="[a-z0-9]+(?:(?:-|_)[a-z0-9]+)*" onChange={e => set('key', e.target.value)} /></label>
            <label>Hospital<select className={inputClass} value={form.hospital_id} required onChange={e => set('hospital_id', e.target.value)}>
                {hospitals.map(h => <option key={h.id} value={h.id}>{h.name}{h.is_active ? '' : ' (inactive)'}</option>)}
            </select></label>
            <label>Bed capacity<input className={inputClass} type="number" min={0} max={2147483647} step={1} value={form.bed_count} required
                onChange={e => set('bed_count', e.target.value)} /></label>
            <label className="flex items-center gap-2"><input type="checkbox" checked={form.is_active} onChange={e => set('is_active', e.target.checked)} /> Active</label>
            <div className="flex gap-3">
                <button disabled={mutation.isPending} className="rounded bg-blue-700 px-3 py-1.5 text-white">Save branch</button>
                <button type="button" disabled={mutation.isPending} onClick={() => open(null)}>Cancel</button>
            </div>
        </form>}
        {mutation.isError && <p role="alert" className="text-red-700">{Object.values(error?.errors ?? {}).flat().join(' ') || error?.message || 'Could not save the branch.'}</p>}
    </div>;
}
