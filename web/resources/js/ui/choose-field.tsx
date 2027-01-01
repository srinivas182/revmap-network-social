import { useId, useState } from "react";
import { createPortal } from "react-dom";
import { Dialog } from "./dialog";
import { Must, useShownError } from "./field";
import { Check, ChevronDown, House, Search } from "./icons";

/** One thing to choose: a short name in bold, what tells it apart below, and a photo when there is one. */
export type Choice = {
    value: string;
    title: string;
    note?: string | null;
    photo?: string | null;
};

/** The street is the name of a home. The suburb and what is said of it stand below, so a long address is easy to read. */
export function homeChoice(
    value: string | number,
    address: string,
    more?: string | null,
    photo?: string | null,
): Choice {
    const at = address.indexOf(", ");
    const note = [at < 0 ? "" : address.slice(at + 2), more ?? ""]
        .filter(Boolean)
        .join(" · ");
    return {
        value: String(value),
        title: at < 0 ? address : address.slice(0, at),
        note,
        photo,
    };
}

/** Instead of the list of the phone, which shows long lines badly. It opens as a sheet, with a search box for many. */
export function ChooseField({
    label,
    choices,
    value,
    onChange,
    none,
    help,
    error: said,
    required = false,
    disabled = false,
}: {
    label: string;
    choices: Choice[];
    value: string;
    onChange: (value: string) => void;
    /** The words when nothing is chosen. With `required` they cannot be chosen again. */
    none?: string;
    help?: string;
    error?: string;
    required?: boolean;
    disabled?: boolean;
}) {
    const id = useId();
    const [open, setOpen] = useState(false);
    const [find, setFind] = useState("");
    const [error, edited] = useShownError(said);
    const chosen = choices.find((one) => one.value === value && value !== "");
    const words = find.trim().toLowerCase().split(/\s+/).filter(Boolean);
    const shown = choices.filter((one) =>
        words.every((word) =>
            `${one.title} ${one.note ?? ""}`.toLowerCase().includes(word),
        ),
    );
    const pick = (next: string) => {
        setOpen(false);
        setFind("");
        if (next !== value) {
            edited();
            onChange(next);
        }
    };
    const row = (one: Choice) => {
        const on = one.value === value;
        return (
            <li key={one.value}>
                <button
                    type="button"
                    aria-pressed={on}
                    onClick={() => pick(one.value)}
                    className={`flex min-h-16 w-full items-center gap-3.5 rounded-2xl px-3 py-2.5 text-left ${on ? "bg-action-soft" : "hover:bg-canvas"}`}
                >
                    {one.photo ? (
                        <img
                            src={one.photo}
                            alt=""
                            loading="lazy"
                            className="h-13 w-18 shrink-0 rounded-xl object-cover"
                        />
                    ) : (
                        one.value !== "" && (
                            <span
                                aria-hidden
                                className="grid size-11 shrink-0 place-items-center rounded-xl bg-canvas text-ink-soft"
                            >
                                <House size={20} />
                            </span>
                        )
                    )}
                    <span className="min-w-0 flex-1">
                        <strong className="block font-semibold">
                            {one.title}
                        </strong>
                        {one.note && (
                            <span className="block text-ink-soft">
                                {one.note}
                            </span>
                        )}
                    </span>
                    {on && (
                        <Check
                            size={22}
                            aria-hidden
                            className="shrink-0 text-action"
                        />
                    )}
                </button>
            </li>
        );
    };
    return (
        <div>
            <span id={`${id}-label`} className="font-medium">
                {label}
                {required && <Must />}
            </span>
            <button
                id={id}
                type="button"
                disabled={disabled}
                aria-haspopup="dialog"
                aria-labelledby={`${id}-label ${id}`}
                aria-describedby={error || help ? `${id}-note` : undefined}
                onClick={() => setOpen(true)}
                className={`mt-1.5 flex min-h-12 w-full items-center justify-between gap-3 rounded-control border bg-surface px-3.5 py-2 text-left disabled:bg-canvas ${error ? "border-bad" : "border-line-strong"}`}
            >
                <span className="min-w-0">
                    {chosen ? (
                        <>
                            <span className="block">{chosen.title}</span>
                            {chosen.note && (
                                <span className="block text-sm text-ink-soft">
                                    {chosen.note}
                                </span>
                            )}
                        </>
                    ) : (
                        <span className="text-ink-soft">
                            {none ?? "Choose one"}
                        </span>
                    )}
                </span>
                <ChevronDown
                    size={18}
                    aria-hidden
                    className="shrink-0 text-ink-soft"
                />
            </button>
            {error ? (
                <p
                    id={`${id}-note`}
                    role="alert"
                    className="mt-1.5 text-sm font-medium text-bad"
                >
                    {error}
                </p>
            ) : (
                help && (
                    <p
                        id={`${id}-note`}
                        className="mt-1.5 text-sm text-ink-soft"
                    >
                        {help}
                    </p>
                )
            )}
            {/* Beside the page and not inside the form, so Enter in the search box sends nothing. */}
            {open &&
                createPortal(
                    <Dialog
                        title={label}
                        open
                        onClose={() => {
                            setOpen(false);
                            setFind("");
                        }}
                    >
                        {choices.length > 6 && (
                            <label className="relative mb-3 block">
                                <span className="sr-only">
                                    Find in the list
                                </span>
                                <Search
                                    size={20}
                                    aria-hidden
                                    className="absolute top-3.5 left-3.5 text-ink-soft"
                                />
                                <input
                                    value={find}
                                    onChange={(event) =>
                                        setFind(event.target.value)
                                    }
                                    onKeyDown={(event) => {
                                        const first = shown[0];
                                        if (
                                            event.key === "Enter" &&
                                            first &&
                                            words.length > 0
                                        ) {
                                            event.preventDefault();
                                            pick(first.value);
                                        }
                                    }}
                                    placeholder="Find in the list"
                                    className="min-h-12 w-full rounded-control border border-line-strong bg-surface pr-3 pl-11"
                                />
                            </label>
                        )}
                        <ul className="-mx-2 grid gap-1">
                            {none &&
                                !required &&
                                words.length === 0 &&
                                row({ value: "", title: none })}
                            {shown.map(row)}
                        </ul>
                        {shown.length === 0 && (
                            <p className="py-6 text-center text-ink-soft">
                                {words.length > 0
                                    ? "Nothing found. Try part of the name."
                                    : "There is nothing to choose yet."}
                            </p>
                        )}
                    </Dialog>,
                    document.body,
                )}
        </div>
    );
}
