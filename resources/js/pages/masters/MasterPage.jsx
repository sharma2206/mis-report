import { useState } from "react";
import { setCredentials } from "../../store/authSlice";
import { useDispatch, useSelector } from "react-redux";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import DataTable from "../../components/ui/DataTable";
import { TablePagination } from "../../components/ui/TablePagination";
import { useForm } from "react-hook-form";
import { z } from "zod";
import toast from "react-hot-toast";
import { ArrowDown, ArrowDownUp, ArrowUp, Building2, Eye, Pencil, Plus, Power, Search, Trash2 } from "lucide-react";
import api from "../../services/api";
import { AppLayout } from "../../components/layout/AppLayout";
import { Button } from "../../components/ui/Button";
import { Dialog } from "../../components/ui/Dialog";
import { PageHeader } from "../../components/ui/PageHeader";
import { usePermissions } from "../../hooks/usePermissions";
import { triggerDownload } from "../../utils/download";
import { access, masters } from "./catalog";

const input = "w-full rounded-md border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm";
const actions = ["view", "create", "edit", "delete", "export", "import"];
const active = value => value ? "Active" : "Inactive";
const errorText = error => Object.values(error.response?.data?.errors || {}).flat()[0] || error.response?.data?.message || error.message;
const endpoint = kind => "/api/admin/" + kind;
const request = (url, config = {}) => api.request({ url, baseURL: "/", ...config }).then(response => response.data);

function Grants({ options, selected, setSelected, can }) {
    const groups = new Map();
    for (const permission of options) {
        if (!groups.has(permission.module)) groups.set(permission.module, []);
        groups.get(permission.module).push(permission);
    }
    const allowed = p => p.is_active && (can("system.admin") || can(p.slug));
    return <div className="rounded-md border border-[var(--color-border)] p-3">
        <div className="mb-3 flex gap-4 text-xs text-blue-600">
            <button type="button" onClick={() => setSelected(options.filter(allowed).map(p => p.id))}>Select all</button>
            <button type="button" onClick={() => setSelected([])}>Deselect all</button>
        </div>
        <div className="max-h-52 space-y-3 overflow-auto">{Array.from(groups, ([module, permissions]) =>
            <fieldset key={module}><legend className="text-xs font-semibold">{module}</legend>
                {permissions.map(p => <label key={p.id} className="flex items-center gap-2 py-1 text-sm">
                    <input type="checkbox" checked={selected.includes(p.id)} disabled={!allowed(p) && !selected.includes(p.id)}
                        onChange={e => setSelected(e.target.checked ? [...selected, p.id] : selected.filter(id => id !== p.id))}/>
                    {p.name}
                </label>)}
            </fieldset>)}</div>
    </div>;
}

export function MasterForm({ kind, fields, record, options, onSave, onClose }) {
    const { can } = usePermissions();
    const defaults = Object.fromEntries(fields.map(([key,, type]) => [key,
        key === "permission_ids" ? record?.permissions?.map(p => p.id) || [] :
        record?.[key] ?? (type === "number" ? 0 : options[type]?.length === 1 ? options[type][0].id : "")]));
    const { register, watch, setValue, handleSubmit, setError, formState: { errors, isSubmitting } } =
        useForm({ defaultValues: { ...defaults, is_active: record ? String(Number(record.is_active)) : "1" } });
    async function submit(data) {
        const shape = Object.fromEntries(fields.map(([key,, type]) => {
            if (type === "permissions") return [key, z.array(z.number())];
            if (type === "email") return [key, z.union([z.email(), z.literal("")])];
            if (type === "number") return [key, z.number().int().min(0).max(2147483647)];
            if (key === "currency") return [key, z.union([z.string().trim().toUpperCase().regex(/^[A-Z]{3}$/, "Enter a three-letter currency code."), z.literal("")])];
            let rule = z.coerce.string().trim().max(255);
            if (["name","key","slug","code","module","action","department_id","hospital_id"].includes(key)) rule = rule.min(1, "This field is required.");
            return [key, rule];
        }));
        const parsed = z.object({ ...shape, is_active: z.enum(["0","1"]) }).safeParse(data);
        if (!parsed.success) {
            parsed.error.issues.forEach(issue => setError(issue.path[0], { message: issue.message }));
            return;
        }
        try {
            await onSave(parsed.data);
        } catch (error) {
            Object.entries(error.response?.data?.errors || {}).forEach(([key, messages]) => setError(key, { message: messages[0] }));
        }
    }
    return <form onSubmit={handleSubmit(submit)} noValidate>
        <div className="grid gap-4 sm:grid-cols-2">
            {fields.map(([key, label, type]) => {
                const props = { id: "master-" + key, className: input, ...register(key, { valueAsNumber: type === "number" }) };
                const locked = record && (key === "key" || (record.is_system && ["slug","name"].includes(key)) || (kind === "permissions" && !record.created_by && ["slug","module","action"].includes(key)));
                return <div key={key} className={["textarea","permissions"].includes(type) ? "sm:col-span-2" : ""}>
                    <label htmlFor={props.id} className="mb-1 block text-sm font-medium">{label}</label>
                    {type === "permissions" ? <Grants options={options.permissions || []} selected={watch(key)} setSelected={v => setValue(key, v)} can={can}/> :
                     type === "textarea" ? <textarea rows={2} {...props}/> :
                     type === "actions" ? <select {...props} aria-readonly={locked} onChange={locked ? () => {} : props.onChange} value={watch(key)}>
                         <option value="">Choose action</option>{[...new Set([...actions, record?.action].filter(Boolean))].map(v => <option key={v}>{v}</option>)}</select> :
                     ["departments","hospitals"].includes(type) ? <select {...props}><option value="">Choose {label.toLowerCase()}</option>{(options[type] || []).map(o => <option key={o.id} value={o.id}>{o.name}</option>)}</select> :
                     <input {...props} type={type || "text"} readOnly={locked} placeholder={key === "timezone" ? "e.g. Asia/Kolkata" : key === "currency" ? "e.g. INR" : undefined}/>}
                    {errors[key] && <p className="mt-1 text-xs text-red-600" role="alert">{errors[key].message}</p>}
                </div>;
            })}
            <label className="text-sm font-medium">Status<select className={input} {...register("is_active")}><option disabled={record?.is_system && !record.is_active} value="1">Active</option><option disabled={record?.is_system && record.is_active} value="0">Inactive</option></select></label>
        </div>
        <div className="mt-6 flex justify-end gap-2"><Button type="button" onClick={onClose}>Cancel</Button><Button variant="primary" loading={isSubmitting} type="submit">Save</Button></div>
    </form>;
}

function ImportForm({ url, fields, onDone }) {
    const [file, setFile] = useState(null);
    const [preview, setPreview] = useState(null);
    const mutation = useMutation({
        mutationFn: commit => {
            const body = new FormData();
            body.append("file", file);
            return request(url + (commit ? "/import" : "/import/preview"), { method: "post", data: body });
        },
        onSuccess: (data, commit) => commit ? onDone(data.imported + " records imported") : setPreview(data),
        onError: err => { if (err.response?.data?.rows) setPreview(err.response.data); toast.error(errorText(err)); },
    });
    return <div className="space-y-4 text-sm">
        <p>Upload one CSV or XLSX sheet with up to 1,000 new records. Use these column headers.</p>
        <code className="block break-words text-xs">{[...fields.map(([key]) => key), "is_active"].join(", ")}</code>
        <p className="text-xs">Use 1 for active and 0 for inactive. Reference related records by ID. Separate permission IDs with a vertical bar.</p>
        <input type="file" aria-label="Import file" accept=".csv,.xlsx" disabled={mutation.isPending} onChange={e => {setFile(e.target.files[0]); setPreview(null);}}/>
        {preview && <div className="space-y-2">
            <p>{preview.invalid} invalid</p>
            <DataTable
                data={preview.rows}
                searchable={false}
                pageSize={10}
                columns={[
                    { accessorKey: "row", header: "Row" },
                    { id: "values", header: "Values", accessorFn: row => Object.values(row.data).join(" · ") },
                    { id: "validation", header: "Validation", accessorFn: row => row.errors.join(" ") || "Ready" },
                ]}
            />
        </div>}
        <Button variant="primary" loading={mutation.isPending} disabled={!file || !!preview?.invalid} onClick={() => mutation.mutate(!!preview)}>{preview ? "Confirm import" : "Preview file"}</Button>
    </div>;
}

export function MasterPage({ kind, fields, tableFields, Form }) {
    const url = endpoint(kind);
    const title = masters[kind] + " Master";
    const user = useSelector(s => s.auth.user);
    const { can } = usePermissions();
    const allowed = action => can(access(kind, action)) && (kind !== "permissions" || ["view","export"].includes(action) || can("system.admin"));
    const dispatch = useDispatch();
    const client = useQueryClient();
    const [filters, setFilters] = useState({ page: 1, per_page: 20, sort: "name", direction: "asc" });
    const [modal, setModal] = useState(null);
    const cache = ["admin-masters", user?.tenant_id, user?.id, kind];
    const list = useQuery({ queryKey: [...cache, filters], queryFn: () => request(url, { params: filters }) });
    const options = useQuery({ queryKey: [...cache, "options"], queryFn: () => request(url + "/options") });
    const detail = useQuery({ queryKey: [...cache, "detail", modal?.id], enabled: !!modal?.id,
        queryFn: () => request(url + "/" + modal.id) });
    const close = () => setModal(null);
    const done = message => {
        client.invalidateQueries({ queryKey: ["admin-masters"] });
        if (["branches", "hospitals"].includes(kind)) {
            for (const key of ["branches","branch-management"]) client.invalidateQueries({ queryKey: [key] });
        }
        if (["roles","permissions"].includes(kind)) {
            for (const key of ["rbac-roles","rbac-role","rbac-permissions"]) client.invalidateQueries({ queryKey: [key] });
            api.get("/auth/me").then(({data}) => dispatch(setCredentials({user: data.data}))).catch(() => toast.error("Refresh to reload your access permissions."));
        }
        toast.success(message);
        close();
    };
    const write = useMutation({
        mutationFn: ({ method, path, data }) => request(url + path, { method, data }),
        onSuccess: () => done("Changes saved"), onError: err => toast.error(errorText(err)),
    });
    const filter = (key, value) => setFilters(last => ({ ...last, page: 1, [key]: value || undefined }));
    const hasFilters = ["search", "is_active", "created_from", "created_to", "hospital_id", "department_id", "module"].some(key => filters[key]);
    const clearFilters = () => setFilters(({ per_page, sort, direction }) => ({ page: 1, per_page, sort, direction }));
    const code = fields[0][0];
    const sort = key => setFilters(last => ({ ...last, page: 1, sort: key, direction: last.sort === key && last.direction === "asc" ? "desc" : "asc" }));
    const columns = tableFields ?? [fields[0],fields[1], ...fields.filter(([k]) => ["city","module","department_id","description"].includes(k)).slice(0,1)];
    const values = options.data || {};
    const display = (row, key, type) => {
        if (key === "permission_ids") return row.permissions.map(p => p.name).join(", ") || "—";
        if (key === "department_id") return row.department?.name || row.department_id;
        if (key === "is_active") return active(row.is_active);
        if (type === "hospitals") return row.hospital?.name ?? values.hospitals?.find(h => h.id === row[key])?.name ?? row[key] ?? "—";
        return row[key] === "" ? "—" : row[key] ?? "—";
    };
    const related = fields.find(([, , type]) => ["departments","hospitals"].includes(type));
    const download = format => triggerDownload(() => api.get(url + "/export", { baseURL: "/", params: { ...filters, format }, responseType: "blob" }),
        kind + "." + format, undefined, undefined, () => toast.error("Export failed"));
    const record = detail.data;
    return <AppLayout><PageHeader title={title} eyebrow="Master data" icon={Building2} actions={<>
        {allowed("export") && ["csv","xlsx"].map(f => <Button size="sm" key={f} onClick={() => download(f)}>Export {f.toUpperCase()}</Button>)}
        {allowed("import") && allowed("create") && <Button size="sm" onClick={() => setModal({ type: "import" })}>Import</Button>}
        {allowed("create") && <Button size="sm" variant="primary" icon={Plus} onClick={() => setModal({ type: "create" })}>Add new</Button>}
    </>}/>
    <section className="m-4 rounded-xl border border-[var(--color-border)] bg-[var(--color-surface)] text-[var(--color-text)]">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--color-border)] px-4 py-3">
            <h2 className="text-sm font-semibold">{list.data ? `${list.data.total} ${hasFilters ? "matching" : "total"} records` : "Records"}</h2>
            {list.isFetching && !list.isPending && <span role="status" className="text-xs text-[var(--color-text-secondary)]">Updating…</span>}
        </div>
        <div className="flex flex-wrap items-center gap-2 p-4">
            <label className="relative grow sm:max-w-sm"><Search className="absolute left-3 top-2.5 h-4 w-4 text-slate-400"/><input aria-label="Search records" type="search" className={input + " pl-9"} placeholder="Search name or code" value={filters.search ?? ""} onChange={e => filter("search", e.target.value)}/></label>
            <select className={input + " !w-auto"} aria-label="Filter status" value={filters.is_active ?? ""} onChange={e => filter("is_active", e.target.value)}><option value="">All statuses</option><option value="1">Active</option><option value="0">Inactive</option></select>
            {related && <select aria-label={"Filter " + related[1]} className={input + " !w-auto"} value={filters[related[0]] ?? ""} onChange={e => filter(related[0], e.target.value)}><option value="">All {related[2]}</option>{values[related[2]]?.map(o => <option key={o.id} value={o.id}>{o.name}</option>)}</select>}
            {kind === "permissions" && <select aria-label="Filter module" className={input + " !w-auto"} value={filters.module ?? ""} onChange={e => filter("module", e.target.value)}><option value="">All modules</option>{values.modules?.map(m => <option key={m}>{m}</option>)}</select>}
            <details className="text-sm"><summary className="cursor-pointer rounded-md border border-[var(--color-border)] px-3 py-2">Date filters</summary><div className="flex flex-wrap gap-2 py-2">{[["created_from","Created from"],["created_to","Created through"]].map(([key,label]) => <label key={key}>{label}<input className={input} type="date" value={filters[key] ?? ""} onChange={e => filter(key, e.target.value)}/></label>)}</div></details>
            {hasFilters && <Button size="sm" onClick={clearFilters}>Clear filters</Button>}
        </div>
        <div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead className="border-y border-[var(--color-border)] text-xs"><tr>
            {[...columns, ["is_active","Status"]].map(([key,label]) => {
                const SortIcon = filters.sort !== key ? ArrowDownUp : filters.direction === "asc" ? ArrowUp : ArrowDown;
                return <th key={key} aria-sort={filters.sort === key ? filters.direction === "asc" ? "ascending" : "descending" : "none"} className="bg-[var(--color-surface-secondary)] px-4 py-3"><button className="inline-flex items-center gap-1" onClick={() => sort(key)}>{label}<SortIcon size={12}/></button></th>;
            })}<th className="bg-[var(--color-surface-secondary)] px-4">Actions</th>
        </tr></thead><tbody>{list.data?.data.map(row => {
            const locked = kind === "roles" && ((row.is_system && row.slug === "system_administrator") || (!row.tenant_id && !can("system.admin")));
            const rowAction = (label, type, icon, variant = "secondary") => (
                <Button type="button" size="icon" variant={variant} icon={icon}
                    className="focus-visible:ring-2 focus-visible:ring-[var(--color-primary)]"
                    title={label} aria-label={`${label} ${row.name}`}
                    onClick={() => setModal({ type, id: row.id })} />
            );
            return <tr key={row.id} className="border-b border-[var(--color-border)] hover:bg-[var(--color-surface-secondary)]">{columns.map(([key,,type,render]) => <td key={key} className="px-4 py-3">{render ? render(row) : display(row,key,type)}</td>)}
                <td className="px-4"><span className={"rounded-full px-2 py-1 text-xs " + (row.is_active ? "bg-emerald-100 text-emerald-800" : "bg-slate-100 text-slate-600")}>{active(row.is_active)}</span></td>
                <td className="px-4"><div className="flex gap-1.5">
                    {rowAction("View", "view", Eye)}
                    {!locked && allowed("edit") && rowAction("Edit", "edit", Pencil)}
                    {!locked && !row.is_system && allowed("edit") && rowAction(row.is_active ? "Deactivate" : "Activate", "status", Power, row.is_active ? "secondary" : "success")}
                    {!locked && !row.is_system && allowed("delete") && (kind !== "permissions" || row.created_by) && rowAction("Delete", "delete", Trash2, "danger")}
                </div></td></tr>;
        })}</tbody></table></div>
        {list.isPending || list.isError || !list.data?.data.length ? <div className="space-y-3 p-8 text-center text-sm">
            <p role={list.isError ? "alert" : "status"}>{list.isPending ? "Loading records…" : list.isError ? errorText(list.error) : "No matching records"}</p>
            {list.isError && <Button size="sm" onClick={() => list.refetch()}>Retry</Button>}
            {!list.isPending && !list.isError && hasFilters && <Button size="sm" onClick={clearFilters}>Reset search</Button>}
        </div> : null}
        <div className="p-4">
            <TablePagination
                page={list.data?.current_page ?? filters.page}
                pageCount={list.data?.last_page ?? 1}
                pageSize={filters.per_page}
                total={list.data?.total}
                rowCount={list.data?.data.length ?? 0}
                updating={list.isPending}
                onPageChange={page => setFilters(current => ({ ...current, page }))}
                onPageSizeChange={per_page => setFilters(current => ({ ...current, per_page, page: 1 }))}
            />
        </div>
    </section>
    {modal && <Dialog title={({create:"Add",edit:"Edit",delete:"Delete",status:record?.is_active ? "Deactivate" : "Activate",view:"View",import:"Import"})[modal.type] + " " + masters[kind].toLowerCase()} onClose={close}>
        {modal.type === "import" ? <ImportForm url={url} fields={fields} onDone={done}/> :
        (modal.id && !record) || options.isPending || options.isError ? <p>{detail.error || options.error ? errorText(detail.error || options.error) : "Loading…"}</p> :
        ["create","edit"].includes(modal.type) ? <Form kind={kind} record={modal.id ? record : null} options={values} onClose={close}
            onSave={data => write.mutateAsync({ method: modal.id ? "put" : "post", path: modal.id ? "/" + modal.id : "", data })}/> :
        modal.type === "view" ? <dl className="grid grid-cols-2 gap-4">{[...fields,...(kind === "hospitals" ? [["branches_count", "Branches"]] : []),["is_active","Status"]].map(([key,label,type]) => <div key={key}><dt className="text-xs text-[var(--color-text-secondary)]">{label}</dt><dd className="mt-1 break-words text-sm font-medium">{display(record,key,type)}</dd></div>)}</dl> :
        <div><p className="mb-5">Confirm {modal.type === "delete" ? "deletion of" : "status change for"} <strong>{record.name}</strong> ({record[code]})?</p>
            {modal.type === "delete" && kind === "hospitals" && record.branches_count > 0 && <p role="alert" className="mb-5 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">This hospital has {record.branches_count} assigned branches. Reassign or remove them before deleting the hospital.</p>}
            <div className="flex justify-end gap-2"><Button onClick={close}>Cancel</Button><Button variant={modal.type === "delete" ? "danger" : "primary"} loading={write.isPending} disabled={modal.type === "delete" && kind === "hospitals" && record.branches_count > 0}
            onClick={() => write.mutate({ method: modal.type === "delete" ? "delete" : "patch", path: "/" + record.id + (modal.type === "status" ? "/status" : ""), data: {is_active: !record.is_active} })}>Confirm</Button></div></div>}
    </Dialog>}</AppLayout>;
}
