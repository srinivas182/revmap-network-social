import { Head, Link, useForm } from "@inertiajs/react";
import type { FormEvent } from "react";
import { Button, ButtonLink } from "@/ui/button";
import { Badge, Card, PageTitle } from "@/ui/card";
import { TextField, Toggle } from "@/ui/field";
import { Plus } from "@/ui/icons";

type Plan = {
    id: number;
    name: string;
    summary: string | null;
    points: string;
    on: boolean;
    days: number;
    price: number | null;
    founding: number | null;
    foundingUntil: string | null;
};
type Section = {
    title: string;
    months: number;
    days: number;
    plan: Plan | null;
};
type Props = { today: string; sections: Section[]; all: number };

/** Monthly, quarterly, half-yearly and annual under each other. Each has its own fields and its own button. */
export default function EarlyPlans({ today, sections, all }: Props) {
    return (
        <>
            <Head title="Early Access plans" />
            <PageTitle
                title="Early Access plans"
                actions={
                    <>
                        <ButtonLink
                            look="line"
                            href="/admin/packages?show=early"
                        >
                            All plans ({all})
                        </ButtonLink>
                        <ButtonLink href="/admin/packages/plan/early/new">
                            <Plus size={19} aria-hidden />
                            Another plan
                        </ButtonLink>
                    </>
                }
            >
                Each plan has its own Save button. A change counts for people
                who pay from now on.
            </PageTitle>
            <div className="grid gap-4 *:min-w-0 lg:gap-5 xl:grid-cols-2 xl:items-start">
                {sections.map((one) => (
                    <PlanSection
                        key={`${one.days}-${one.plan?.id ?? 0}`}
                        section={one}
                        today={today}
                    />
                ))}
            </div>
        </>
    );
}

function PlanSection({
    section: { title, months, days, plan },
    today,
}: {
    section: Section;
    today: string;
}) {
    const form = useForm({
        name: plan?.name ?? `Early Access, ${title.toLowerCase()}`,
        summary: plan?.summary ?? "",
        points: plan?.points ?? "",
        days: String(days),
        price: plan?.price == null ? "" : String(plan.price),
        founding: plan?.founding == null ? "" : String(plan.founding),
        founding_until: plan?.foundingUntil ?? "",
        on: plan?.on ?? false,
        here: true,
    });
    const { data } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const text = (key: "name" | "price" | "founding" | "founding_until") => ({
        value: data[key],
        error: errors[key],
        onChange: (event: { target: { value: string } }) =>
            form.setData(key, event.target.value),
    });
    const send = (event: FormEvent) => {
        event.preventDefault();
        const clean = (value: string) => value.replace(/[,$\s]/g, "");
        form.transform(
            (now) =>
                ({
                    ...now,
                    price: clean(now.price),
                    founding: clean(now.founding) || null,
                    founding_until: now.founding_until || null,
                }) as unknown as typeof now,
        );
        const stay = { preserveScroll: true, preserveState: true };
        if (plan) form.put(`/admin/packages/plan/${plan.id}`, stay);
        else form.post("/admin/packages/plan/early", stay);
    };
    return (
        <Card>
            <div className="mb-4 flex items-start justify-between gap-3">
                <h2 className="text-lg font-semibold">{title} plan</h2>
                <Badge tone={plan?.on ? "good" : "plain"}>
                    {plan === null
                        ? "Not added yet"
                        : plan.on
                          ? "On sale"
                          : "Not on sale"}
                </Badge>
            </div>
            <form
                onSubmit={send}
                noValidate
                aria-label={`${title} plan`}
                className="grid gap-4 sm:grid-cols-2"
            >
                <TextField
                    label="Plan name"
                    required
                    maxLength={60}
                    {...text("name")}
                />
                <TextField
                    label="Duration (months)"
                    readOnly
                    value={String(months)}
                    help={`${days} days`}
                />
                <TextField
                    label="Standard price (AUD)"
                    required
                    inputMode="decimal"
                    help="GST inclusive"
                    {...text("price")}
                />
                <TextField
                    label="Founding price (AUD)"
                    inputMode="decimal"
                    help="If you want one. GST inclusive"
                    {...text("founding")}
                />
                <TextField
                    label="Founding price available until"
                    type="date"
                    min={today}
                    help="The day after, the standard price counts"
                    {...text("founding_until")}
                />
                <div className="flex min-h-12 items-center justify-between gap-3 sm:mt-7">
                    <span>
                        <strong className="block font-medium">
                            Plan availability
                        </strong>
                        <span className="text-sm text-ink-soft">
                            {data.on
                                ? "On sale. People can buy it"
                                : "Not on sale"}
                        </span>
                    </span>
                    <Toggle
                        on={data.on}
                        label={`${title} plan availability`}
                        onChange={(on) => form.setData("on", on)}
                    />
                </div>
                <div className="flex flex-wrap items-center gap-3 sm:col-span-2">
                    <Button
                        type="submit"
                        busy={form.processing}
                        className="min-w-44 max-sm:w-full"
                    >
                        Save {title.toLowerCase()} plan
                    </Button>
                    {plan && (
                        <Link
                            href={`/admin/packages/plan/${plan.id}`}
                            className="inline-flex min-h-11 items-center font-medium text-action-dark hover:underline"
                        >
                            Texts of this plan
                        </Link>
                    )}
                </div>
            </form>
        </Card>
    );
}
