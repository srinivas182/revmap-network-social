/** The sign of Ask SRE, everywhere: a full speech bubble with three dots. The dots take the colour behind the sign. */
export function ChatMark({ size = 24, className = '' }: { size?: number | string; className?: string }) {
    return (
        <svg width={size} height={size} viewBox="0 0 24 24" fill="currentColor" aria-hidden className={className}>
            <path fillRule="evenodd" d="M12 2.75c-5.52 0-10 3.86-10 8.63 0 2.52 1.25 4.78 3.25 6.36.18.14.27.37.24.6l-.33 2.3c-.09.64.58 1.12 1.15.82l2.77-1.45c.17-.09.37-.12.56-.08.76.14 1.55.21 2.36.21 5.52 0 10-3.93 10-8.76s-4.48-8.63-10-8.63ZM7.6 12.85a1.35 1.35 0 1 0 0-2.7 1.35 1.35 0 0 0 0 2.7Zm5.75-1.35a1.35 1.35 0 1 1-2.7 0 1.35 1.35 0 0 1 2.7 0Zm3.05 1.35a1.35 1.35 0 1 0 0-2.7 1.35 1.35 0 0 0 0 2.7Z" />
        </svg>
    );
}
