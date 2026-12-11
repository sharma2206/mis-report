import {useState} from 'react';
import {useQuery} from '@tanstack/react-query';
import client from '../../services/api';
import {ReviewTable,label} from './ReviewReports';
import {fieldStyle} from './ReviewFilters';

const base='/business-review/';
function Form({title,fields,save}) {
    const [error,setError]=useState(''),[busy,setBusy]=useState(false);
    async function submit(e) {
        e.preventDefault();const node=e.currentTarget,data=new FormData(node);
        for(const [k,v] of [...data.entries()])if(v==='' || (v instanceof File && !v.size))data.delete(k);
        setBusy(true);setError('');
        try {await save(data);node.reset();}catch(e){setError(e.response?.data?.message||e.message);}finally{setBusy(false);}
    }
    return <form onSubmit={submit} className="space-y-3 rounded-xl border bg-white p-4"><h3 className="font-semibold">{title}</h3>
        <div className="grid gap-3 sm:grid-cols-3">{fields.map(([name,type,options,required=true])=><label key={name} className="grid gap-1 text-xs">{label(name)}
            {type==='select'?<select name={name} className={fieldStyle} required={required}><option value="">Choose</option>{options.map(([k,v])=><option key={k} value={k}>{v}</option>)}</select>:
            <input required={required} name={name} type={type} step={type==='number'?'any':undefined} className={fieldStyle}/>}</label>)}</div>
        {error&&<p role="alert">{error}</p>}<button disabled={busy} className="rounded-md bg-blue-900 px-4 py-2 text-sm text-white">{busy?'Saving…':'Save'}</button></form>;
}
const choices=xs=>xs.map(x=>[x,x]);

function useReviewPagination() {
    const [page, setPage] = useState(1);
    const [pageSize, setPageSize] = useState(50);
    return {
        params: { page, per_page: pageSize },
        reset: () => setPage(1),
        tableProps: (pager) => ({
            pageSize: pager?.per_page ?? pageSize,
            server: {
                page: pager?.current_page ?? page,
                pageCount: pager?.last_page ?? 1,
                total: pager?.total ?? 0,
                onPageChange: setPage,
                onPageSizeChange: size => { setPageSize(size); setPage(1); },
            },
        }),
    };
}

export default function ReviewWorkflows({section,body,filters,can,refresh,pageSize,onPageChange,onPageSizeChange,identity}) {
    const [selected,select]=useState(null);
    const actions=section==='brm-actions',targets=section==='targets';
    const pager=targets?body.revisions:body.rows;
    const branches=Object.entries(body.scope?.branches||body.branches||{});
    const branch=['branch_id','select',branches],dept=['department','text',null,false];
    const put=(path,data)=>client.put(base+path,Object.fromEntries(data),{params:filters});
    async function save(method,path,data) {
        if(method==='put')await put(path,data);
        else await client.post(base+path,data,{params:filters});
        select(null);await refresh();
    }
    const historyPages = useReviewPagination();
    const mappingPages = useReviewPagination();
    const historyParams = { ...filters, ...historyPages.params };
    const history=useQuery({queryKey:['brm-action-history',identity,selected?.id,historyParams],enabled:actions && !!selected,
        queryFn:()=>client.get(base+'brm-actions/'+selected.id,{params:historyParams}).then(r=>r.data),staleTime:0});
    const [mappingType,setMappingType]=useState('entity');
    const mappingParams = { ...filters, ...mappingPages.params };
    const mappings=useQuery({queryKey:['brm-mappings',identity,mappingType,mappingParams],enabled:section==='reconciliation'&&can('brm_report.verify'),
        queryFn:()=>client.get(base+'mappings/'+mappingType,{params:mappingParams}).then(r=>r.data)});
    return <div className="space-y-4">
        <h3 className="font-semibold">{targets?'Target revisions':actions?'Meeting actions':'Presentation references and source evidence'}</h3>
        {body.live && <details open><summary>Live metric verification</summary><ReviewTable rows={body.live}/></details>}
        {body.published_differences?.length>0 && <section><h4>Differences between published PowerPoint controls</h4><ReviewTable rows={body.published_differences}/></section>}
        {actions && body.summary?.length>0 && <ReviewTable rows={body.summary}/>}
        <ReviewTable rows={pager?.data||[]} onSelect={row => { historyPages.reset(); select(row); }} empty={targets?'Pending target configuration':actions?'No actions for these meeting dates.':'No reference records in this scope.'}
            pageSize={pager?.per_page ?? pageSize}
            server={{ page: pager?.current_page ?? 1, pageCount: pager?.last_page ?? 1, total: pager?.total ?? 0, onPageChange, onPageSizeChange }}/>
        {selected && <aside className="space-y-3 rounded-lg border bg-slate-50 p-3"><button className="float-right" onClick={()=>select(null)}>Close</button>
            <h3>{selected.title||selected.metric}</h3>
            {actions && <><h4>Action history</h4><ReviewTable rows={history.data?.updates?.data||[]} updating={history.isPending} {...historyPages.tableProps(history.data?.updates)}/>
                {history.data?.attachments?.map(f=><a className="block text-blue-700" key={f.id} href={'/api/v1'+base+'attachments/'+f.id+'?'+new URLSearchParams(filters)}>{f.name}</a>)}
                {can('brm_report.manage_actions')&&<Form title="Update action" fields={[[ 'status','select',choices(body.statuses)],['comment','text',null,false],['attachment','file',null,false]]}
                    save={data=>{data.set('_method','PUT');return save('post','brm-actions/'+selected.id,data);}}/>}</>}
            {targets && selected.status==='Pending' && can('brm_report.approve_targets')&&<Form title="Review target revision" fields={[[ 'status','select',choices(['Approved','Rejected'])]]}
                save={data=>save('put','targets/'+selected.id,data)}/>}
            {!targets&&!actions&&can('brm_report.verify')&&<Form title="Review reconciliation evidence" fields={[[ 'status','select',choices(body.statuses)],['source_value','number',null,false],
                ['source_metric','select',(body.live||[]).map(r=>[r.metric,label(r.metric)]),false],['batch_reference','text',null,false],['explanation','text'],['approval_reference','text',null,false]]} save={data=>save('put','reconciliation/'+selected.id,data)}/>}
        </aside>}
        {actions&&can('brm_report.manage_actions')&&<>
            <Form title="Create meeting" fields={[branch,dept,['title','text'],['meeting_date','date']]} save={data=>save('post','meetings',data)}/>
            <Form title="Create action" fields={[[ 'meeting_id','select',body.meetings.map(m=>[m.id,m.title])],['title','text'],['owner_id','number'],['due_date','date'],
                ['status','select',choices(body.statuses)],['comment','text',null,false],['attachment','file',null,false]]} save={data=>save('post','brm-actions',data)}/>
        </>}
        {targets&&can('brm_report.manage_targets')&&<Form title="Submit target revision" fields={[branch,dept,['speciality','text',null,false],['month','month'],['metric','select',choices(body.target_metrics||[])],
            ['value','number'],['proration','select',choices(['calendar_days','full_month'])]]} save={data=>{data.set('month',data.get('month')+'-01');return save('post','targets',data);}}/>}
        {section==='reconciliation'&&can('brm_report.verify')&&<details><summary>Approved reporting mappings</summary>
            <label>Mapping type <select value={mappingType} onChange={e=>{mappingPages.reset();setMappingType(e.target.value);}}><option value="entity">Reporting entity</option><option value="speciality">Speciality</option></select></label>
            <ReviewTable rows={mappings.data?.data||[]} empty="No mappings returned." updating={mappings.isPending} {...mappingPages.tableProps(mappings.data)}/>
            <Form title="Approve effective-dated mapping" fields={[branch,['source','text'],['label','text'],['effective_from','date'],['effective_to','date',null,false]]}
                save={async data=>{await save('post','mappings/'+mappingType,data);await mappings.refetch();}}/></details>}
    </div>;
}
