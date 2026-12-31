import { useEffect, useRef } from 'react';
import { postJson } from '@/lib/post-json';

export type SiteBanner = { id: number; title: string; picture: string; width: number; height: number };

/** A picture with a link that SRE put here itself. Counted only when half of it was on the screen for a second. */
export function Banner({ banner, square = false }: { banner: SiteBanner | undefined; square?: boolean }) {
    const ref = useRef<HTMLAnchorElement>(null);
    const id = banner?.id;
    useEffect(() => {
        const box = ref.current;
        if (!box || id === undefined) return;
        let timer: ReturnType<typeof setTimeout> | undefined;
        const watch = new IntersectionObserver(([entry]) => {
            clearTimeout(timer);
            if (entry?.isIntersecting) timer = setTimeout(() => { watch.disconnect(); void postJson('/banners/seen', { ids: [id] }); }, 1000);
        }, { threshold: 0.5 });
        watch.observe(box);
        return () => { clearTimeout(timer); watch.disconnect(); };
    }, [id]);
    if (!banner) return null;
    return (
        <div>
            <p className="mb-1.5 text-center text-sm text-ink-soft">Advertisement</p>
            <a ref={ref} href={`/banners/${banner.id}/go`} target="_blank" rel="sponsored nofollow noopener" className="block overflow-hidden rounded-card border border-line bg-canvas hover:border-action">
                <img src={banner.picture} alt={banner.title} width={banner.width} height={banner.height} loading="lazy" className={`mx-auto h-auto w-full object-contain ${square ? 'max-h-120' : 'max-h-80'}`} />
            </a>
        </div>
    );
}
