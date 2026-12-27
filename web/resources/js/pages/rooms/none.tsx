import { Head } from '@inertiajs/react';
import { Card, Empty, PageTitle } from '@/ui/card';
import { MessagesSquare } from '@/ui/icons';

export default function NoRoom() {
    return <><Head title="Group chat" /><PageTitle title="Group chat">Talk with the people of your community group.</PageTitle><Card><Empty title="You are in no group yet" icon={MessagesSquare} action={{ label: 'See the groups', href: '/groups' }}>Choose a club, school or charity that you want to help. Then its room opens for you.</Empty></Card></>;
}
