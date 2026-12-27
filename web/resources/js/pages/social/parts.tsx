import { FacebookSign, Instagram, LinkedInSign, type LucideIcon } from '@/ui/icons';

export type Place = 'facebook' | 'instagram' | 'linkedin';
export type Account = { id: number; place: Place; name: string; isBroken: boolean; endsAt?: string | null };
export type Sent = { id: number; place: Place; name: string; title: string; state: 'waiting' | 'sending' | 'done' | 'failed'; why: string | null; address: string | null; at: string };
export const signs: Record<Place, { label: string; icon: LucideIcon; colour: string }> = { facebook: { label: 'Facebook Page', icon: FacebookSign, colour: '#0866ff' }, instagram: { label: 'Instagram', icon: Instagram, colour: '#c13584' }, linkedin: { label: 'LinkedIn', icon: LinkedInSign, colour: '#0a66c2' } };

export function PlaceSign({ place, size = 40 }: { place: Place; size?: number }) {
    const Icon = signs[place].icon;
    return <span aria-hidden className="grid shrink-0 place-items-center rounded-xl text-white" style={{ background: signs[place].colour, width: size, height: size }}><Icon size={size / 2} /></span>;
}
