import { Head } from '@inertiajs/react';
import { Search } from '@/ui/icons';
import { useState } from 'react';
import tokens from '../../../../../shared/brand/tokens.json';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { ColumnChart, LineChart, RankBars, SegmentBar } from '@/ui/charts';
import { DataTable } from '@/ui/data-table';
import { Dialog } from '@/ui/dialog';
import { SecretField, SelectField, TextField, Toggle } from '@/ui/field';
import { KpiGrid } from '@/ui/kpi';
import { PropertyCard, type Property } from '@/ui/public/property-card';
import { SiteFooter } from '@/ui/public/site-footer';
import { SiteHeader } from '@/ui/public/site-header';

const weeks = ['2 Nov', '9 Nov', '16 Nov', '23 Nov', '30 Nov', '7 Dec', '14 Dec', '21 Dec'];
const property: Property = {
    href: '#property', agency: { name: 'Sample Agency' }, agent: { name: 'Sample Agent' }, bonus: '$738', price: '$865,000',
    address: '12 Sample Street, Geelong VIC 3220', beds: 4, baths: 2, cars: 2, land: '612 m²', kind: 'House',
};
const months = ['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

export default function DesignGuide() {
    const [on, setOn] = useState(true);
    const [open, setOpen] = useState(false);
    return (
        <>
            <Head title="Design guide" />
            <PageTitle title="Design guide">For designers and developers: the approved colours, letters and buttons of Social Real Estate. Every screen is built from these. Nothing here changes the website, and the figures are samples.</PageTitle>
            <KpiGrid items={[
                { label: 'Views this week', value: '242', note: '+18% on last week', tone: 'good', trend: [96, 118, 131, 149, 162, 181, 205, 242] },
                { label: 'Enquiries', value: '17', note: '4 this week', tone: 'plain' },
                { label: 'Late replies', value: '3', note: 'Over 3 hours', tone: 'warn' },
                { label: 'Feeds stopped', value: '1', note: 'Needs a look', tone: 'bad' },
            ]} />
            <div className="grid gap-4 lg:grid-cols-2 lg:gap-5">
                <Card title="Line chart"><LineChart title="Leads by month" labels={months} series={[{ name: 'Buyers', values: [61, 64, 70, 66, 77, 86] }, { name: 'Sellers', values: [21, 24, 25, 25, 28, 32] }]} /></Card>
                <Card title="Column chart"><ColumnChart title="Enquiries by week" name="Enquiries" labels={weeks} values={[14, 18, 16, 21, 19, 24, 22, 27]} /></Card>
                <Card title="Ranked bars"><RankBars items={[{ label: 'Search', value: 668 }, { label: 'Shared links', value: 398 }, { label: 'Agent', value: 218 }]} /></Card>
                <Card title="Parts of a whole"><SegmentBar items={[{ label: 'Active', value: 41 }, { label: 'Under offer', value: 14 }, { label: 'Off market', value: 9 }]} /></Card>
                <Card title="Property card"><div className="mx-auto max-w-sm"><PropertyCard property={property} /></div></Card>
                <Card title="Forms">
                    <div className="space-y-4">
                        <TextField label="Suburb" placeholder="Such as Geelong" help="Start typing and choose from the list." />
                        <TextField label="Price" defaultValue="abc" error="Enter a number, such as 850000." />
                        <SecretField label="Password" autoComplete="off" />
                        <SelectField label="Property type" options={[{ value: 'house', label: 'House' }, { value: 'unit', label: 'Unit' }]} />
                        <div className="flex items-center justify-between"><span className="font-medium">Send me alerts</span><Toggle on={on} label="Send me alerts" onChange={setOn} /></div>
                    </div>
                </Card>
                <Card title="Table" className="lg:col-span-2">
                    <DataTable caption="Sample team" rowKey={(row) => row.name} empty="" rows={[{ name: 'Agent one', homes: 12, leads: 31, state: 'good' as const }, { name: 'Agent two', homes: 9, leads: 11, state: 'warn' as const }]}
                        columns={[{ key: 'name', label: 'Agent', cell: (row) => row.name }, { key: 'homes', label: 'Homes', right: true, cell: (row) => row.homes }, { key: 'leads', label: 'Leads', right: true, cell: (row) => row.leads }, { key: 'state', label: 'Replies', cell: (row) => <Badge tone={row.state}>{row.state === 'good' ? 'On time' : 'Slow'}</Badge> }]} />
                </Card>
                <Card title="Buttons"><div className="flex flex-wrap gap-3"><Button>Main action</Button><Button look="line">Other action</Button><Button look="search"><Search size={18} aria-hidden />Search</Button><Button look="danger">Delete</Button><Button busy>Save</Button><Button look="line" onClick={() => setOpen(true)}>Open a dialog</Button></div></Card>
                <Card title="Messages"><div className="space-y-2.5"><Notice tone="good">Saved.</Notice><Notice tone="warn">One photo could not be added.</Notice><Notice tone="bad">The feed stopped 3 hours ago.</Notice><Notice>Prices include GST.</Notice></div></Card>
                <Card title="Website header and footer" note="links work as each page is built" className="lg:col-span-2"><div inert className="overflow-hidden rounded-control border border-line"><SiteHeader /><SiteFooter /></div></Card>
                <Card title="Colours" className="lg:col-span-2"><ul className="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-6">{Object.entries(tokens.color).map(([name, value]) => <li key={name}><span className="block h-12 rounded-control border border-line" style={{ background: value }} /><span className="mt-1 block font-medium">{name}</span><span className="text-sm text-ink-soft">{value}</span></li>)}</ul></Card>
            </div>
            <Dialog title="A dialog" open={open} onClose={() => setOpen(false)}><p>On a phone it opens from the bottom, close to your thumb.</p><Button className="mt-5 w-full" onClick={() => setOpen(false)}>Got it</Button></Dialog>
        </>
    );
}
