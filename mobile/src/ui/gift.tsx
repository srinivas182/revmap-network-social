import { useQuery } from '@tanstack/react-query';
import { useRouter } from 'expo-router';
import { call } from '@/lib/api';
import { formatNumber } from '@/lib/format';
import type { HomeGift } from '@/lib/types';
import { Button, Card } from './parts';
import { Text } from './text';

/** Round sums, without the cents when there are none. */
export const whole = (sum: number) => `$${sum % 100 === 0 ? formatNumber(sum / 100) : (sum / 100).toFixed(2)}`;
/** The same words as on the page of the home. */
export const helps = (name: string, raised: number | null) => `This home helps ${name}.${raised !== null && raised > 0 ? ` ${whole(raised)} raised so far.` : ''}`;
export const ways = [['total', 'Name and live total'], ['name', 'Only the name'], ['private', 'Nobody sees it']] as const;

export function GiftCard({ id }: { id: string }) {
    const router = useRouter();
    const all = useQuery({ queryKey: ['gift', id], queryFn: () => call<HomeGift>(`/sell/homes/${id}/gift`) });
    if (!all.data || (all.data.gift === null && !all.data.open)) return null;
    const { gift, cents: sum, open } = all.data;
    const pick = () => router.push(`/gift/${id}`);
    return (
        <Card style={{ gap: 10 }}>
            <Text kind="heading">Your home can help</Text>
            {gift === null ? <><Text>Pick a charity or your own club. When your home is sold, SRE gives it {whole(sum)}. You pay nothing.</Text><Button label="Pick who it helps" onPress={pick} /></>
                : <><Text weight={600}>{gift.name}</Text><Text>{gift.status === 'given' ? `Your home gave ${whole(gift.given)}. Thank you.` : gift.status === 'pending' ? `Your home is sold. ${whole(sum)} is on its way.` : gift.status === 'none' ? 'No money came in for this home, so nothing was given.' : `Gets ${whole(sum)} from SRE when your home is sold.`}</Text>{gift.status === 'chosen' && open && <Button look="line" label="Change" onPress={pick} />}</>}
        </Card>
    );
}
