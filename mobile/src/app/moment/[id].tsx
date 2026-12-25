import { useLocalSearchParams } from 'expo-router';
import { Gate } from '@/ui/gate';
import { PostKit } from '@/ui/post-kit';

export default function MomentScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    return <Gate why="Then you see your good news."><PostKit src={`/moments/${id}/kit`} name={`moment-${id}`} reel={`/moments/${id}/reel`} /></Gate>;
}
