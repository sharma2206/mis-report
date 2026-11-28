import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {cleanup, fireEvent, render, screen, waitFor, within} from '@testing-library/react';
import {MemoryRouter, Route, Routes} from 'react-router-dom';
import {QueryClient, QueryClientProvider} from '@tanstack/react-query';
import BusinessReview from '../pages/BusinessReview';
import client, {branchesApi} from '../services/api';

const permissions = vi.hoisted(()=>new Set());
vi.mock('react-redux',()=>({useSelector:()=>({id:7,tenant_id:1})}));
vi.mock('../hooks/usePermissions',()=>({usePermissions:()=>({can:key=>permissions.has(key)})}));
vi.mock('../components/layout/AppLayout',()=>({AppLayout:({children})=><div>{children}</div>}));
vi.mock('../services/api',()=>({default:{get:vi.fn(),post:vi.fn()},branchesApi:{list:vi.fn()}}));
vi.mock('../components/ui/EChart',()=>({default:({option,onEvents})=><button onClick={()=>onEvents.click({dataIndex:0})}>{option.series.map(x=>x.name).join(' / ')} chart</button>}));

const report={metrics:{net_revenue:120},monthly:[{period:'2026-09',net_revenue:120,previous_net_revenue:100}],
    groups:[{dimension:'branch',name:'Pilot',net_revenue:120}],inputs:{net_revenue:120}};
function open(section='overview'){
    const queryClient=new QueryClient({defaultOptions:{queries:{retry:false}}});
    return render(<QueryClientProvider client={queryClient}><MemoryRouter initialEntries={['/business-review/'+section+'?from=2026-09-01&to=2026-09-30']}>
        <Routes><Route path="/business-review/:section" element={<BusinessReview/>}/></Routes></MemoryRouter></QueryClientProvider>);
}
beforeEach(()=>{vi.resetAllMocks();permissions.clear();branchesApi.list.mockResolvedValue({data:{data:[{key:'pilot',name:'Pilot'}]}});});
afterEach(cleanup);
describe('Business Review',()=>{
    it('loads API values, drills into a month and applies branch filters',async()=>{
        let finish;
        client.get.mockImplementationOnce(()=>new Promise(resolve=>{finish=resolve;})).mockResolvedValue({data:{data:report}});
        open();
        expect(screen.getByRole('status')).toHaveTextContent('Loading');
        await waitFor(()=>expect(finish).toBeTypeOf('function'));finish({data:{data:report}});
        fireEvent.click((await screen.findAllByText('Net revenue chart'))[0]);
        expect(within(screen.getByLabelText('Selected detail')).getByText('2026-09')).toBeInTheDocument();
        fireEvent.change(screen.getByLabelText('Branch'),{target:{value:'pilot'}});
        await waitFor(()=>expect(client.get).toHaveBeenCalledWith('/business-review/overview',{params:expect.objectContaining({branch:'pilot'})}));
        expect(screen.queryByText('Export Excel')).toBeNull();
    });
    it('reports API errors and retries',async()=>{
        permissions.add('brm_report.export');
        client.get.mockRejectedValueOnce(new Error('Source request failed')).mockResolvedValue({data:{data:report}});
        open();expect(await screen.findByRole('alert')).toHaveTextContent('Source request failed');
        fireEvent.click(screen.getByText('Retry'));expect(await screen.findByText('Monthly detail')).toBeInTheDocument();
        expect(screen.getByText('Export PDF')).toBeInTheDocument();
    });
    it('submits an authorized meeting and keeps action mutations hidden from viewers',async()=>{
        const body={rows:{data:[],last_page:1},branches:{1:'Pilot'},meetings:[{id:2,title:'Synthetic pilot'}],statuses:['Pending']};
        client.get.mockResolvedValue({data:body});client.post.mockResolvedValue({data:{id:2}});
        const first=open('brm-actions');await screen.findByText('Meeting actions');expect(screen.queryByText('Create action')).toBeNull();first.unmount();
        permissions.add('brm_report.manage_actions');open('brm-actions');
        const form=(await screen.findByText('Create meeting')).closest('form');
        fireEvent.change(within(form).getByLabelText('Branch id'),{target:{value:'1'}});
        fireEvent.change(within(form).getByLabelText('Title'),{target:{value:'Synthetic meeting'}});
        fireEvent.change(within(form).getByLabelText('Meeting date'),{target:{value:'2026-09-01'}});
        fireEvent.submit(form);
        await waitFor(()=>expect(client.post).toHaveBeenCalledWith('/business-review/meetings',expect.any(FormData),expect.any(Object)));
        const action=screen.getByText('Create action').closest('form');
        fireEvent.change(within(action).getByLabelText('Meeting id'),{target:{value:'2'}});
        fireEvent.change(within(action).getByLabelText('Title'),{target:{value:'Verify closing schedule'}});
        fireEvent.change(within(action).getByLabelText('Owner id'),{target:{value:'7'}});
        fireEvent.change(within(action).getByLabelText('Due date'),{target:{value:'2026-09-30'}});
        fireEvent.change(within(action).getByLabelText('Status'),{target:{value:'Pending'}});
        fireEvent.submit(action);
        await waitFor(()=>expect(client.post).toHaveBeenCalledWith('/business-review/brm-actions',expect.any(FormData),expect.any(Object)));
        expect(client.post.mock.lastCall[1].get('title')).toBe('Verify closing schedule');
    });
});
