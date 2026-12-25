import { useLocalSearchParams } from 'expo-router';
import { Gate } from '@/ui/gate';
import { PostKit } from '@/ui/post-kit';

export default function PostScreen() {
    const { id, why } = useLocalSearchParams<{ id: string; why?: string }>();
    return <Gate why="Then the link is yours, and you see who came."><PostKit src={`/share/${id}`} name={`home-${id}`} body={why ? { why } : {}} /></Gate>;
}
