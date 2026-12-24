import type { ButtonHTMLAttributes } from 'react';

export const TextButton = ({ className = '', ...rest }: ButtonHTMLAttributes<HTMLButtonElement>) => <button type="button" className={`inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline ${className}`} {...rest} />;
