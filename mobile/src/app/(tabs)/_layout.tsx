import { useQuery } from '@tanstack/react-query';
import { usePathname, useRouter } from 'expo-router';
import { Tabs } from 'expo-router/js-tabs';
import { CalendarDays, Heart, House, Inbox, Menu, MessageCircle, Search, type LucideIcon } from 'lucide-react-native';
import { ChatMark } from '@/ui/chat-mark';
import { useEffect, useRef } from 'react';
import { Pressable } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { color } from '@/brand';
import { call } from '@/lib/api';
import { useSession } from '@/lib/session';
import { face } from '@/ui/text';
import { MomentSheet } from '@/ui/moment';
import { ThanksSheet } from '@/ui/thanks';

const icon = (Icon: LucideIcon) => {
    const Drawn = ({ focused }: { focused: boolean }) => <Icon size={23} color={focused ? color.actionDark : color.inkSoft} />;
    return Drawn;
};

/** Agents work with leads all day, and buyers with visits. Everyone has five tabs at most. */
export default function TabsLayout() {
    const { signedIn, me, start } = useSession();
    const count = useQuery({ queryKey: ['count'], queryFn: () => call<{ alerts: number; chats: number }>('/alerts/count'), enabled: signedIn && me !== null && !me.mustProtect, refetchInterval: 45_000 });
    // One pop-up at a time: a thank-you first, then other good news.
    const thanked = useQuery<{ thanks: unknown }>({ queryKey: ['thanked'], enabled: false });
    const isFree = start?.on.ideas !== true || (thanked.data !== undefined && thanked.data.thanks === null);
    const space = useSafeAreaInsets();
    const works = me?.mayLeads ?? false;
    /* Agents start their day at Today. A link that opened another screen stays. */
    const router = useRouter();
    const path = usePathname();
    const first = useRef(true);
    useEffect(() => { if (!me || !first.current) return; first.current = false; if (works && path === '/') router.replace('/today'); }, [me, works, path, router]);
    const hidden = { href: null };
    return (
        <>
        <MomentSheet on={signedIn && me !== null && !me.mustProtect && start?.on.moments === true && isFree} />
        <ThanksSheet on={signedIn && me !== null && !me.mustProtect && start?.on.ideas === true} />
        <Tabs screenOptions={{ headerShown: false, tabBarActiveTintColor: color.actionDark, tabBarInactiveTintColor: color.inkSoft, tabBarLabelStyle: { ...face(500), fontSize: 13 }, tabBarStyle: { height: 62 + space.bottom, paddingTop: 5, backgroundColor: color.surface, borderTopColor: color.line }, tabBarBadgeStyle: { backgroundColor: color.search, color: '#ffffff' } }}>
            <Tabs.Screen name="today" options={{ title: 'Today', tabBarIcon: icon(House), ...(works ? {} : hidden) }} />
            <Tabs.Screen name="index" options={{ title: 'Search', tabBarIcon: icon(Search) }} />
            <Tabs.Screen name="saved" options={{ title: 'Saved', tabBarIcon: icon(Heart), ...(works ? hidden : {}) }} />
            <Tabs.Screen name="visits" options={{ title: 'Visits', tabBarIcon: icon(CalendarDays), ...(works || start?.on.visits === false ? hidden : {}) }} />
            <Tabs.Screen name="leads" options={{ title: 'Leads', tabBarIcon: icon(Inbox), ...(works ? {} : hidden) }} />
            <Tabs.Screen name="messages" options={{ title: 'Messages', tabBarIcon: icon(MessageCircle), tabBarBadge: count.data?.chats ? count.data.chats : undefined, ...(start?.on.messages === false ? hidden : {}) }} />
            <Tabs.Screen name="more" options={{ title: 'More', tabBarIcon: icon(Menu), tabBarBadge: count.data && count.data.alerts > count.data.chats ? count.data.alerts - count.data.chats : undefined }} />
        </Tabs>
        {start?.on.assistant === true && path !== '/messages' && (
            <Pressable accessibilityRole="button" accessibilityLabel="Ask SRE" onPress={() => router.push('/assistant')} style={({ pressed }) => ({ position: 'absolute', right: 16, bottom: 78 + space.bottom, width: 56, height: 56, borderRadius: 28, alignItems: 'center', justifyContent: 'center', borderWidth: 2, borderColor: '#ffffff', backgroundColor: pressed ? color.actionDark : color.action, boxShadow: '0 6px 18px rgba(15, 23, 42, 0.28)' })}><ChatMark size={30} /></Pressable>
        )}
        </>
    );
}
