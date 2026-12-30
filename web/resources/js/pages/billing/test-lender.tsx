import { Head } from '@inertiajs/react';
import { formatMoney } from '@/lib/format';
import { ButtonLink } from '@/ui/button';
import { Card, Notice, PageTitle } from '@/ui/card';

type Props = { name: string; bill: number; words: string; total: number; status: string };
const said: Record<string, string> = { asked: 'Your order waits for the answer.', yes: 'The lender said yes. The package is paid.', no: 'The lender said no. Nothing was paid.' };

/** Only on a test server: what stands in the place of the lender until the real one is connected. */
export default function TestLender({ name, bill, words, total, status }: Props) {
    return (
        <div className="mx-auto max-w-2xl">
            <Head title="Test lender" />
            <PageTitle title="Apply to the lender">{name}. This is a made-up lender for tests.</PageTitle>
            <Card>
                <Notice tone="warn">On the live site the page of the real lender opens here. They ask about your home and your income. SRE never sees that.</Notice>
                <dl className="mt-4">{[['Order', `SRE-${bill}`], ['For', words], ['The lender pays now', formatMoney(total)]].map(([label, value]) => <div key={label} className="flex justify-between gap-4 border-t border-line py-3 first:border-0"><dt className="text-ink-soft">{label}</dt><dd className="text-right font-semibold wrap-anywhere">{value}</dd></div>)}</dl>
                <h2 className="mt-4 text-lg font-semibold">How to test it</h2>
                <ol className="mt-2 list-decimal space-y-1.5 pl-5"><li>There is nothing to fill in here. Your order counts as sent.</li><li>As SRE open Money, and find the order under Pay at settlement. Say yes or no.</li><li>Come back to your order, and see the answer.</li></ol>
                <p role="status" className="mt-4 font-medium">{said[status] ?? said.asked}</p>
                <ButtonLink href={`/billing/${bill}`} className="mt-4 w-full">Back to my order</ButtonLink>
            </Card>
        </div>
    );
}
