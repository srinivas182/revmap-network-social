import { useState } from 'react';
import { Button } from '@/ui/button';

/** The words of the website about the bonus. The photo comes with the look of the site, and is left out when it is not there. */
export function SnbWindow({ onClose }: { onClose: () => void }) {
    const [hasPhoto, setHasPhoto] = useState(true);
    return (
        <div>
            {hasPhoto && <img src="/brand/home/community.webp" alt="" onError={() => setHasPhoto(false)} className="mb-4 aspect-[16/9] w-full rounded-card object-cover" />}
            <h3 className="text-lg font-bold">What’s the Social Network Bonus (SNB)?</h3>
            <p className="mt-2">“OMG you HAVE to see this house.” We’ve all sent that text. People have always shared what they love, and property has always moved by word of mouth.</p>
            <p className="mt-3 font-bold">Now your word of mouth pays.</p>
            <p className="mt-3">By sharing listings, you and others can qualify to share the SNB based on your verified engagement. It’s paid when the campaign wraps up, sold or withdrawn by the seller.</p>
            <p className="mt-3 italic">‘Property, powered by people’</p>
            <div className="mt-5 text-center"><Button onClick={onClose} className="px-9">OK</Button></div>
        </div>
    );
}
