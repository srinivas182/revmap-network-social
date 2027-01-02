import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/react';
import { ArrowLeft, Clock, Wallet } from '@/ui/icons';
import { useState, type FormEvent } from 'react';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/ui/button';
import { Badge, Card, Notice, PageTitle } from '@/ui/card';
import { SecretField, SelectField, TextField, Toggle } from '@/ui/field';
import { SettingsCard, type Setting } from './settings';
import { GuideCard, NextCard, type Guide } from './guide';
import { state, type Service } from './service';
import { StoreCard } from './store';

type Field = { key: string; label: string; help: string; secret: boolean; options: string[]; value: string; hint: string | null };

export default function Integration({ service }: { service: Service & { guide: Guide | null; fields: Field[]; settings: Setting[] } }) {
    const form = useForm<Record<string, string>>(Object.fromEntries(service.fields.map((field) => [field.key, field.value || (field.options[0] ?? '')])));
    const [testing, setTesting] = useState(false);
    const errors = usePage().props.errors as Record<string, string>;
    const [tone, word] = state(service);
    const base = `/admin/integrations/${service.key}`;
    const save = (event: FormEvent) => {
        event.preventDefault();
        form.put(base, { preserveScroll: true, onSuccess: () => form.setData(Object.fromEntries(service.fields.map((field) => [field.key, field.secret ? '' : (form.data[field.key] ?? '')]))) });
    };
    usePoll(service.note?.startsWith('Loading') ? 5000 : 60000);
    const test = () => router.post(`${base}/test`, {}, { preserveScroll: true, onStart: () => setTesting(true), onFinish: () => setTesting(false) });

    return (
        <>
            <Head title={service.name} />
            <Link href="/admin/integrations" className="mb-2 inline-flex min-h-11 items-center gap-2 font-medium text-action-dark hover:underline"><ArrowLeft size={18} aria-hidden />All integrations</Link>
            <PageTitle title={service.name}>{service.purpose}</PageTitle>
            {service.guide && <ul className="mb-4 flex flex-col gap-x-6 gap-y-1.5 text-ink-soft sm:flex-row sm:flex-wrap lg:mb-5"><li className="flex gap-2"><Clock size={18} aria-hidden className="mt-0.5 shrink-0" />About {service.guide.minutes} {service.guide.minutes === 1 ? 'minute' : 'minutes'}</li><li className="flex gap-2"><Wallet size={18} aria-hidden className="mt-0.5 shrink-0" />{service.guide.cost}</li></ul>}
            <div className="grid gap-4 lg:grid-cols-[1.35fr_1fr] lg:gap-5">
                <div className="grid content-start gap-4 lg:gap-5">{service.guide && <GuideCard guide={service.guide} />}</div>
                <div className="grid content-start gap-4 lg:gap-5">
                    {service.keyless ? !service.saved && <Card title="Nothing to enter"><Button onClick={() => router.put(base, {}, { preserveScroll: true })} className="w-full">Add {service.name}</Button></Card> : <Card title="Details">
                        <form onSubmit={save} className="space-y-4" autoComplete="off">
                            {service.fields.map((field) => {
                                const shared = { label: field.label, help: field.hint ?? field.help, error: form.errors[field.key], value: form.data[field.key] ?? '', onChange: (event: { target: { value: string } }) => form.setData(field.key, event.target.value) };
                                return field.options.length > 0 ? <SelectField key={field.key} {...shared} options={field.options.map((option) => ({ value: option, label: option }))} />
                                    : field.secret ? <SecretField key={field.key} {...shared} placeholder={field.hint ? 'Leave empty to keep it' : ''} autoComplete="new-password" />
                                        : <TextField key={field.key} {...shared} spellCheck={false} />;
                            })}
                            <Button type="submit" busy={form.processing} className="w-full">Save</Button>
                        </form>
                    </Card>}
                    {service.settings.length > 0 && <SettingsCard base={base} settings={service.settings} />}
                    <Card title="Status">
                        <div className="flex items-center justify-between gap-3">
                            <div><Badge tone={tone}>{word}</Badge>{service.testedAt && <p className="mt-2 text-ink-soft">Tested {formatDateTime(service.testedAt)}</p>}</div>
                            <Toggle on={service.on} label={`Use ${service.name}`} disabled={!service.saved} onChange={(on) => router.put(`${base}/switch`, { on }, { preserveScroll: true })} />
                        </div>
                        {service.onlyOne && <p className="mt-2 text-ink-soft">One at a time: switching this on switches the others in {service.group} off.</p>}
                        {service.note && <div className="mt-3"><Notice tone={service.note.startsWith('It did not load') || service.note.startsWith('Something reaches') ? 'bad' : service.note.startsWith('Loading') ? 'info' : 'good'}>{service.note}</Notice></div>}
                        {service.guide?.listens && service.on && !service.note && <div className="mt-3"><Notice tone="warn">{service.name} has not sent us news yet. After the first payment this must change. If it does not, look at the webhook steps.</Notice></div>}
                        {errors.on && <p role="alert" className="mt-2 font-medium text-bad">{errors.on}</p>}
                        {service.testMessage && <div className="mt-3"><Notice tone={service.testOk ? 'good' : 'bad'}>{service.testMessage}</Notice></div>}
                        <Button look="line" onClick={test} busy={testing} busyText="Testing" disabled={!service.saved} className="mt-4 w-full">Test</Button>
                    </Card>
                    {service.key === 'do-spaces' && service.saved && <StoreCard isOn={service.on} />}
                    {service.guide && <NextCard guide={service.guide} />}
                </div>
            </div>
        </>
    );
}
