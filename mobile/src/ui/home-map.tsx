import { Camera, Map, Marker, type CameraRef, type ViewStateChangeEvent } from '@maplibre/maplibre-react-native';
import { useQuery } from '@tanstack/react-query';
import { useEffect, useMemo, useRef, useState, type ComponentProps } from 'react';
import { Pressable, ScrollView, View, type NativeSyntheticEvent } from 'react-native';
import { color, radius } from '@/brand';
import { call, toQuery } from '@/lib/api';
import { formatNumber } from '@/lib/format';
import type { Card, Filters, Pin } from '@/lib/types';
import { MiniHome } from './home-card';
import { Text } from './text';

type Box = [number, number, number, number];
type Style = ComponentProps<typeof Map>['mapStyle'];

/** The server puts close homes together, so even an old phone draws about a hundred marks at most. */
export function HomeMap({ map, filters }: { map: { style: string | object }; filters: Filters }) {
    const camera = useRef<CameraRef>(null);
    const [box, setBox] = useState<Box | null>(null);
    const [open, setOpen] = useState<Card[]>([]);
    const query = toQuery(filters);
    const edges = useQuery({ queryKey: ['edges', query], queryFn: () => call<Box | []>(`/homes/edges?${query}`) });
    const near = useMemo(() => box?.map((one) => one.toFixed(4)).join(','), [box]);
    const pins = useQuery({ queryKey: ['pins', query, near], queryFn: () => call<Pin[]>(`/homes/pins?${query}&box=${near}`), enabled: near !== undefined, placeholderData: (old) => old });
    useEffect(() => { const all = edges.data; if (all && all.length === 4) camera.current?.fitBounds(all as Box, { padding: { top: 60, right: 60, bottom: 60, left: 60 }, duration: 500 }); }, [edges.data]);
    const press = async (pin: Pin) => {
        if (pin.count > 1) { camera.current?.easeTo({ center: [pin.lng, pin.lat], zoom: Math.min(17, (zoom.current ?? 10) + 2), duration: 350 }); return; }
        const found = await call<{ homes: Card[] }>(`/homes/near?id=${pin.id}&box=0,0,0,0`).catch(() => ({ homes: [] }));
        setOpen(found.homes);
    };
    const zoom = useRef<number | null>(null);
    const moved = (event: NativeSyntheticEvent<ViewStateChangeEvent>) => { zoom.current = event.nativeEvent.zoom; setBox(event.nativeEvent.bounds as Box); };
    return (
        <View style={{ flex: 1, marginTop: 10 }}>
            <Map style={{ flex: 1 }} mapStyle={map.style as Style} touchPitch={false} touchRotate={false} logo={false} attribution attributionPosition={{ top: 8, right: 8 }} onRegionDidChange={moved} onPress={() => setOpen([])}>
                <Camera ref={camera} initialViewState={{ center: [144.6, -38], zoom: 7 }} maxZoom={18} />
                {(pins.data ?? []).map((pin) => (
                    <Marker key={`${pin.id}-${pin.lng.toFixed(4)}-${pin.count}`} id={`${pin.id}-${pin.count}`} lngLat={[pin.lng, pin.lat]}>
                        <Pressable accessibilityRole="button" accessibilityLabel={pin.count > 1 ? `${pin.count} homes` : pin.price} onPress={() => void press(pin)} hitSlop={8} style={{ minWidth: 40, height: 34, paddingHorizontal: 10, borderRadius: radius.pill, backgroundColor: pin.count > 1 ? color.ink : color.action, borderWidth: 2, borderColor: '#ffffff', alignItems: 'center', justifyContent: 'center' }}><Text kind="small" weight={700} tone="white" maxFontSizeMultiplier={1.2}>{pin.count > 1 ? formatNumber(pin.count) : pin.price}</Text></Pressable>
                    </Marker>
                ))}
            </Map>
            {open.length > 0 && <ScrollView style={{ position: 'absolute', left: 12, right: 12, bottom: 12, maxHeight: 210 }} contentContainerStyle={{ gap: 8 }}>{open.map((home) => <MiniHome key={home.id} home={home} photo={home.photos[0] ?? null} />)}</ScrollView>}
        </View>
    );
}
