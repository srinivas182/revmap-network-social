import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/ui/button';
import { SecretField, TextField } from '@/ui/field';

export default function SignIn() {
    const form = useForm({ email: '', password: '', remember: false });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/admin/sign-in', { onError: () => form.reset('password') });
    };
    return (
        <div className="min-h-dvh bg-surface lg:grid lg:grid-cols-[1.1fr_1fr]">
            <Head title="Staff sign-in"><meta name="robots" content="noindex" /></Head>
            <div className="relative overflow-hidden bg-[#252b30] bg-[url(/brand/hero.webp)] bg-cover bg-left px-6 py-9 text-white lg:grid lg:content-end lg:p-14">
                <div className="absolute inset-0 bg-linear-to-t from-black/85 to-black/30" />
                <div className="relative">
                    <p className="text-2xl leading-tight font-bold sm:text-3xl lg:text-5xl">The future of real estate is Social</p>
                    <p className="mt-3 hidden max-w-md text-lg lg:block">See what needs you, keep listings moving and help local communities earn.</p>
                </div>
            </div>
            <main className="grid place-items-center px-5 py-9 sm:px-10">
                <form onSubmit={submit} className="w-full max-w-md space-y-5">
                    <img src="/brand/logo.webp" alt="Social Real Estate" width="480" height="133" className="h-12 w-auto" />
                    <div><h1 className="text-3xl font-bold">Staff sign-in</h1><p className="mt-1 text-ink-soft">For the Social Real Estate team.</p></div>
                    <TextField label="Email" type="email" name="email" autoComplete="username" required value={form.data.email} onChange={(event) => form.setData('email', event.target.value)} error={form.errors.email} />
                    <SecretField label="Password" name="password" autoComplete="current-password" required value={form.data.password} onChange={(event) => form.setData('password', event.target.value)} error={form.errors.password} />
                    <label className="flex min-h-11 items-center gap-3"><input type="checkbox" checked={form.data.remember} onChange={(event) => form.setData('remember', event.target.checked)} className="size-5 accent-action" />Keep me signed in on this device</label>
                    <Button type="submit" busy={form.processing} busyText="Signing in" className="w-full text-lg">Sign in</Button>
                </form>
            </main>
        </div>
    );
}
