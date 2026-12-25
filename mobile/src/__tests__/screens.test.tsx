import { fireEvent, render, screen } from '@testing-library/react-native';
import { HomeCard } from '@/ui/home-card';
import { FilterSheet } from '@/ui/filter-sheet';
import { PickTime } from '@/ui/pick-time';
import type { Card } from '@/lib/types';

const mockPush = jest.fn();
jest.mock('expo-router', () => ({ useRouter: () => ({ push: mockPush }) }));
jest.mock('@/lib/session', () => ({ useSession: () => ({ signedIn: false, me: null, start: null }) }));
jest.mock('@tanstack/react-query', () => ({ useQueryClient: () => ({}), useMutation: () => ({ mutate: jest.fn() }) }));
jest.mock('react-native-safe-area-context', () => ({ useSafeAreaInsets: () => ({ top: 0, bottom: 0, left: 0, right: 0 }) }));
jest.mock('@/ui/toast', () => ({ useToast: () => jest.fn() }));

const home = { id: 4, slug: 'x-4', address: '3 Sand Road, Perth WA 6000', suburb: 'Perth', price: '$650,000', status: 'active', statusLabel: 'Active', headline: null, beds: 3, baths: 2, cars: 1, land: 500, kind: 'House', agency: 'A', agent: null, bonus: null, photos: [], photoCount: 0, visit: '2027-03-06T02:00:00Z', mark: null, zone: 'Australia/Perth' } as Card;

it('gives an open home in the time of the home, not of the phone', async () => {
    await render(<HomeCard home={home} saved={false} />);
    expect(screen.getByText(/Sat, 6 Mar, 10:00/)).toBeTruthy();
});

it('says that someone paid for a place', async () => {
    await render(<HomeCard home={{ ...home, mark: 'Boosted' }} saved={false} />);
    expect(screen.getByText('Boosted')).toBeTruthy();
    expect(screen.getByLabelText(/^Boosted\. 3 Sand Road/)).toBeTruthy();
});

it('sends someone without an account to sign in when they press the heart', async () => {
    await render(<HomeCard home={home} saved={false} />);
    await fireEvent.press(screen.getByLabelText(/Save/));
    expect(mockPush).toHaveBeenCalledWith('/sign-in');
});

it('keeps the price when a room filter is added', async () => {
    const done = jest.fn();
    await render(<FilterSheet open onClose={jest.fn()} filters={{ market: 'buy', max: 900000 }} types={{ residential: ['House'] }} features={['Shed']} onDone={done} />);
    await fireEvent.press(screen.getAllByLabelText('3+')[0]!);
    await fireEvent.press(screen.getByLabelText('Shed'));
    await fireEvent.press(screen.getByLabelText('Show homes'));
    expect(done).toHaveBeenCalledWith({ market: 'buy', max: 900000, beds: 3, features: ['Shed'] });
});

it('tells an open home from a time that the agent must agree to', async () => {
    const pick = jest.fn();
    await render(<PickTime choices={{ zone: 'Australia/Melbourne', times: [{ id: 9, start: '2027-03-06T00:00:00Z', end: '2027-03-06T00:30:00Z' }], slots: ['2027-03-08T00:00:00Z'] } as never} pick={null} onPick={pick} />);
    await fireEvent.press(screen.getByLabelText(/Sat, 6 Mar/));
    expect(pick).toHaveBeenLastCalledWith({ visit: 9 });
    await fireEvent.press(screen.getByLabelText(/^11:00/));
    expect(pick).toHaveBeenLastCalledWith({ at: '2027-03-08T00:00:00Z' });
});
