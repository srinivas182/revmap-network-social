import { useState } from 'react';
import { Problem } from '@/lib/api';
import type { Form } from '@/lib/types';
import { Field, Tick } from './parts';

export type Person = { name: string; email: string; phone: string; agree: boolean };

/** Name, phone, email and the words they agree to. The box starts empty, as on the website. */
export function usePerson(form: Pick<Form, 'name' | 'email' | 'phone'> | undefined) {
    const [typed, setTyped] = useState<Partial<Person>>({});
    const person: Person = { name: typed.name ?? form?.name ?? '', email: typed.email ?? form?.email ?? '', phone: typed.phone ?? form?.phone ?? '', agree: typed.agree ?? false };
    return { person, set: (next: Partial<Person>) => setTyped((now) => ({ ...now, ...next })), body: { name: person.name.trim(), email: person.email.trim() || null, phone: person.phone.trim() || null, agree: person.agree } };
}

export const errorsOf = (problem: unknown): Record<string, string> => (problem instanceof Problem ? problem.errors : {});

export function PersonFields({ person, set, errors, agreement }: { person: Person; set: (next: Partial<Person>) => void; errors: Record<string, string>; agreement: string }) {
    return (
        <>
            <Field label="Name" value={person.name} onChangeText={(name) => set({ name })} autoComplete="name" textContentType="name" maxLength={80} error={errors.name} />
            <Field label="Phone" value={person.phone} onChangeText={(phone) => set({ phone })} inputMode="tel" autoComplete="tel" textContentType="telephoneNumber" error={errors.phone} />
            <Field label="Email" value={person.email} onChangeText={(email) => set({ email })} inputMode="email" autoCapitalize="none" autoComplete="email" textContentType="emailAddress" error={errors.email} />
            <Tick on={person.agree} onChange={(agree) => set({ agree })} error={errors.agree ?? errors.agreement}>{agreement}</Tick>
        </>
    );
}
