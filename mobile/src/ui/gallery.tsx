import { Image } from 'expo-image';
import { X } from 'lucide-react-native';
import { useState } from 'react';
import { FlatList, Modal, Pressable, ScrollView, useWindowDimensions, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { color } from '@/brand';
import { IconButton } from './parts';
import { Text } from './text';

type Photo = { small: string; large: string; caption: string | null };

/** Photos beside each other. Only those near the finger are loaded, so a home with 60 photos stays light. */
export function Gallery({ photos, name }: { photos: Photo[]; name: string }) {
    const { width, height } = useWindowDimensions();
    const space = useSafeAreaInsets();
    const [at, setAt] = useState(0);
    const [big, setBig] = useState<number | null>(null);
    const tall = Math.min(width * 0.75, height * 0.5);
    const strip = (large: boolean, start: number) => (
        <FlatList data={photos} horizontal pagingEnabled showsHorizontalScrollIndicator={false} initialScrollIndex={start} getItemLayout={(_, index) => ({ length: width, offset: width * index, index })} keyExtractor={(one) => one.small} initialNumToRender={1} maxToRenderPerBatch={2} windowSize={3}
            onMomentumScrollEnd={(event) => setAt(Math.round(event.nativeEvent.contentOffset.x / width))}
            renderItem={({ item, index }) => large ? <ScrollView maximumZoomScale={4} minimumZoomScale={1} centerContent contentContainerStyle={{ width, height, justifyContent: 'center' }}><Image source={{ uri: item.large }} placeholder={{ uri: item.small }} style={{ width, height: height * 0.8 }} contentFit="contain" accessibilityLabel={`${name}, photo ${index + 1}`} /></ScrollView>
                : <Pressable accessibilityRole="imagebutton" accessibilityLabel={`Photo ${index + 1} of ${photos.length}. Opens large`} onPress={() => setBig(index)}><Image source={{ uri: item.large }} placeholder={{ uri: item.small }} style={{ width, height: tall, backgroundColor: color.line }} contentFit="cover" priority={index === 0 ? 'high' : 'normal'} /></Pressable>} />
    );
    if (photos.length === 0) return <View style={{ height: 120 + space.top, backgroundColor: color.actionSoft }} />;
    return (
        <View>
            {strip(false, 0)}
            <View pointerEvents="none" style={{ position: 'absolute', right: 14, bottom: 14, backgroundColor: 'rgba(0,0,0,0.65)', borderRadius: 14, paddingHorizontal: 12, paddingVertical: 5 }}><Text kind="small" weight={600} tone="white">{at + 1} of {photos.length}</Text></View>
            <Modal visible={big !== null} animationType="fade" onRequestClose={() => setBig(null)} statusBarTranslucent>
                <View style={{ flex: 1, backgroundColor: '#000000' }}>{big !== null && strip(true, big)}<IconButton icon={X} says="Close" ink="#ffffff" onPress={() => setBig(null)} style={{ position: 'absolute', top: space.top + 6, right: 10, backgroundColor: 'rgba(0,0,0,0.5)' }} /></View>
            </Modal>
        </View>
    );
}
