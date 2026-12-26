import { Notice } from '@/ui/card';

/** Shown where people sign in or join, on a test server only. */
export const TestServer = () => <div className="mb-5"><Notice tone="warn">This is a test server. Your code is always 123456. Please use no real details.</Notice></div>;
