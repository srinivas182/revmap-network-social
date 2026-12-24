import * as Calendar from 'expo-calendar/legacy';
import { Linking, Platform } from 'react-native';

type Entry = { title: string; place: string; start: string; end: string; link?: string };

/** Opens the phone's own calendar with everything filled in. The person presses Save there, so we need no right to read a calendar. */
export async function addToCalendar({ title, place, start, end, link }: Entry): Promise<void> {
    if (Platform.OS === 'web') {
        const at = (iso: string) => new Date(iso).toISOString().replace(/[-:]|\.\d{3}/g, '');
        await Linking.openURL(`https://calendar.google.com/calendar/render?action=TEMPLATE&text=${encodeURIComponent(title)}&location=${encodeURIComponent(place)}&dates=${at(start)}/${at(end)}`);
        return;
    }
    await Calendar.createEventInCalendarAsync({ title, location: place, startDate: new Date(start), endDate: new Date(end), notes: link });
}
