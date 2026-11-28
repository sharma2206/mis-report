import {useState} from 'react';
import {Link,useParams,useSearchParams,Navigate} from 'react-router-dom';
import {useQuery,useQueryClient} from '@tanstack/react-query';
import {useSelector} from 'react-redux';
import {AppLayout} from '../components/layout/AppLayout';
import client,{branchesApi} from '../services/api';
import {usePermissions} from '../hooks/usePermissions';
import ReviewFilters,{monthRange} from '../components/business-review/ReviewFilters';
import {ReviewReports} from '../components/business-review/ReviewReports';
import ReviewWorkflows from '../components/business-review/ReviewWorkflows';

const modules={overview:'Executive overview',revenue:'Group revenue',targets:'Target vs achievement',branches:'Branch performance',specialities:'Speciality performance',
    ip:'IP analytics',op:'OP analytics',er:'ER analytics','operational-kpis':'Operational KPIs',mri:'MRI analytics',collections:'Collections and outstanding',
    'brm-actions':'Minutes and actions',reconciliation:'Data reconciliation'};
const base='/business-review/';
export default function BusinessReview() {
    const {section='overview'}=useParams(),[params,setParams]=useSearchParams();
    const now=new Date(),month=now.getFullYear()+'-'+String(now.getMonth()+1).padStart(2,'0');
    const filters={...monthRange(month),...Object.fromEntries(params)};
    const [page,setPage]=useState(1),[exporting,setExporting]=useState(''),[error,setError]=useState('');
    const {can}=usePermissions(),user=useSelector(state=>state.auth.user),cache=useQueryClient();
    const identity=[user?.tenant_id,user?.id,user?.branches,user?.departments,user?.permissions];
    const workflow=['brm-actions','reconciliation'].includes(section);
    const branches=useQuery({queryKey:['brm-branches',identity],queryFn:()=>branchesApi.list().then(r=>r.data.data)});
    const report=useQuery({queryKey:['business-review',identity,section,filters,page],enabled:!!modules[section],
        staleTime:0,queryFn:()=>client.get(base+section,{params:{...filters,page}}).then(r=>r.data.data||r.data)});
    const refresh=()=>cache.invalidateQueries({queryKey:['business-review']});
    function change(next) {
        const updated={...filters,...next};Object.keys(updated).forEach(k=>{if(!updated[k])delete updated[k];});
        setParams(updated,{replace:true});setPage(1);
    }
    async function download(format) {
        setExporting(format);setError('');
        try {
            const {data}=await client.post(base+'exports/'+section,{format},{params:filters});
            for(let attempt=0;attempt<180;attempt++){
                const res=await client.get(base+'exports/'+data.ticket,{params:filters,responseType:'blob'});
                if(res.status===202){await new Promise(resolve=>setTimeout(resolve,1500));continue;}
                const a=document.createElement('a'),url=URL.createObjectURL(res.data);a.href=url;a.download=section+'-'+filters.to+'.'+format;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);return;
            }
            throw new Error('Export is still queued. Check the reporting queue worker.');
        } catch(e){setError(e.message);}finally{setExporting('');}
    }
    if(!modules[section])return <Navigate to="/business-review" replace/>;
    return <AppLayout><main className="mx-auto max-w-screen-2xl space-y-5 p-4 md:p-6">
        <header className="rounded-xl bg-slate-900 p-5 text-white"><h1 className="text-2xl font-semibold">Business Review</h1>
            <p className="mt-1 text-sm text-slate-300">{modules[section]} · {filters.from} – {filters.to}</p></header>
        <nav aria-label="Business review reports" className="flex flex-wrap gap-2">{Object.entries(modules).map(([key,name])=>
            <Link key={key} onClick={()=>setPage(1)} to={{pathname:base+key,search:params.toString()}} aria-current={key===section?'page':undefined}
                className={'rounded-md px-3 py-1.5 text-sm '+(key===section?'bg-blue-900 text-white':'border border-slate-200 bg-white text-slate-700')}>{name}</Link>)}</nav>
        <ReviewFilters filters={filters} branches={branches.data||[]} workflow={workflow} onChange={change}/>
        {can('brm_report.export')&&<div className="flex gap-4">{['xlsx','pdf'].map(x=><button key={x} disabled={!!exporting} className="text-sm font-semibold text-blue-800" onClick={()=>download(x)}>
            {exporting===x?'Preparing export…':'Export '+(x==='xlsx'?'Excel':'PDF')}</button>)}</div>}
        {error&&<p role="alert">{error}</p>}
        {report.isPending?<div role="status" className="animate-pulse rounded-lg bg-slate-100 p-6">Loading report…</div>:report.isError?
            <div role="alert">{report.error.response?.data?.message||report.error.message} <button onClick={()=>report.refetch()}>Retry</button></div>:
            <>{report.data.period_note&&<p className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm">{report.data.period_note}</p>}
            {section==='targets'&&<label>Target metric <select value={filters.target_metric||'net_revenue'} onChange={e=>change({target_metric:e.target.value})}>
                {report.data.target_metrics.map(metric=><option key={metric} value={metric}>{metric.replaceAll('_',' ')}</option>)}</select></label>}
            {!workflow&&<ReviewReports key={section+params} report={report.data} section={section} identity={identity} filters={filters}/>}
            {(workflow||section==='targets')&&<ReviewWorkflows key={section+params} section={section} body={report.data} filters={filters} can={can} refresh={refresh} page={page} setPage={setPage} identity={identity}/>}</>}
    </main></AppLayout>;
}
