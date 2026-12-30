import { Form, Head, Link } from '@inertiajs/react';
import { Paperclip } from 'lucide-react';
import { useState } from 'react';
import { textareaClass } from '@/components/admission-field';
import type { Announcement } from '@/components/announcements/announcement-card';
import CheckboxField from '@/components/checkbox-field';
import Field from '@/components/field';
import InputError from '@/components/input-error';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { create, index, store, update } from '@/routes/announcements';

type Grade = {
    id: number;
    name: string;
    classes: { id: number; name: string; learners: number }[];
};

type Props = {
    announcement: (Announcement & { classroom_ids: number[] }) | null;
    grades: Grade[];
    isAdmin: boolean;
};

/**
 * Write or change an announcement: who it's for, the message, a photo or
 * PDF if there is one.
 */
export default function AnnouncementForm({
    announcement: a,
    grades,
    isAdmin,
}: Props) {
    const [wholeSchool, setWholeSchool] = useState(
        isAdmin && (a ? a.whole_school : true),
    );
    const [picked, setPicked] = useState<number[]>(a?.classroom_ids ?? []);
    const [file, setFile] = useState<string | null>(null);
    const [removeFile, setRemoveFile] = useState(false);

    const toggle = (ids: number[], on: boolean) =>
        setPicked((now) =>
            on
                ? [...new Set([...now, ...ids])]
                : now.filter((id) => !ids.includes(id)),
        );

    const learners = grades
        .flatMap((g) => g.classes)
        .filter((c) => picked.includes(c.id))
        .reduce((sum, c) => sum + c.learners, 0);

    return (
        <>
            <Head title={a ? 'Edit announcement' : 'New announcement'} />
            <PageBody>
                <PageHeader
                    title={a ? 'Edit announcement' : 'New announcement'}
                    description={
                        isAdmin
                            ? 'Parents see it on Leseli as soon as you post it.'
                            : 'For the parents of the classes you teach.'
                    }
                />

                <Form
                    {...(a ? update.form(a.id) : store.form())}
                    className="grid max-w-3xl gap-5"
                >
                    {({ processing, errors }) => {
                        const e = errors as Record<string, string | undefined>;

                        return (
                            <>
                                <section className="grid gap-4 rounded-2xl border border-border bg-card p-5">
                                    <h2 className="font-display text-lg font-semibold">
                                        Who is it for?
                                    </h2>
                                    {isAdmin && (
                                        <div className="grid gap-2 sm:grid-cols-2">
                                            {[
                                                {
                                                    on: true,
                                                    label: 'The whole school',
                                                    hint: 'Every parent',
                                                },
                                                {
                                                    on: false,
                                                    label: 'Chosen classes',
                                                    hint: 'Only their parents',
                                                },
                                            ].map((o) => (
                                                <button
                                                    key={o.label}
                                                    type="button"
                                                    onClick={() =>
                                                        setWholeSchool(o.on)
                                                    }
                                                    aria-pressed={
                                                        wholeSchool === o.on
                                                    }
                                                    className={cn(
                                                        'rounded-xl border px-4 py-3 text-left transition',
                                                        wholeSchool === o.on
                                                            ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                                            : 'border-border hover:bg-muted',
                                                    )}
                                                >
                                                    <span className="block font-medium">
                                                        {o.label}
                                                    </span>
                                                    <span className="text-sm text-muted-foreground">
                                                        {o.hint}
                                                    </span>
                                                </button>
                                            ))}
                                        </div>
                                    )}
                                    <input
                                        type="hidden"
                                        name="whole_school"
                                        value={wholeSchool ? '1' : '0'}
                                    />

                                    {!wholeSchool && (
                                        <div className="grid gap-3">
                                            {grades.length === 0 && (
                                                <p className="text-sm text-muted-foreground">
                                                    {isAdmin
                                                        ? 'There are no classes this year yet.'
                                                        : 'You don’t teach any classes this year, so there’s no one to write to yet.'}
                                                </p>
                                            )}
                                            {grades.map((g) => {
                                                const ids = g.classes.map(
                                                    (c) => c.id,
                                                );
                                                const all = ids.every((id) =>
                                                    picked.includes(id),
                                                );

                                                return (
                                                    <fieldset
                                                        key={g.id}
                                                        className="grid gap-2 rounded-xl border border-border p-3"
                                                    >
                                                        <legend className="px-1 text-sm font-medium">
                                                            {g.name}
                                                        </legend>
                                                        <div className="flex flex-wrap gap-2">
                                                            {g.classes.length >
                                                                1 && (
                                                                <Chip
                                                                    on={all}
                                                                    onChange={(
                                                                        on,
                                                                    ) =>
                                                                        toggle(
                                                                            ids,
                                                                            on,
                                                                        )
                                                                    }
                                                                >
                                                                    All of{' '}
                                                                    {g.name}
                                                                </Chip>
                                                            )}
                                                            {g.classes.map(
                                                                (c) => (
                                                                    <Chip
                                                                        key={
                                                                            c.id
                                                                        }
                                                                        on={picked.includes(
                                                                            c.id,
                                                                        )}
                                                                        onChange={(
                                                                            on,
                                                                        ) =>
                                                                            toggle(
                                                                                [
                                                                                    c.id,
                                                                                ],
                                                                                on,
                                                                            )
                                                                        }
                                                                    >
                                                                        {c.name}
                                                                    </Chip>
                                                                ),
                                                            )}
                                                        </div>
                                                    </fieldset>
                                                );
                                            })}
                                            {picked.map((id) => (
                                                <input
                                                    key={id}
                                                    type="hidden"
                                                    name="classroom_ids[]"
                                                    value={id}
                                                />
                                            ))}
                                            {picked.length > 0 && (
                                                <p className="text-sm text-muted-foreground">
                                                    {picked.length}{' '}
                                                    {picked.length === 1
                                                        ? 'class'
                                                        : 'classes'}
                                                    , {learners}{' '}
                                                    {learners === 1
                                                        ? 'learner'
                                                        : 'learners'}
                                                </p>
                                            )}
                                        </div>
                                    )}
                                    <InputError message={e.classroom_ids} />
                                </section>

                                <section className="grid gap-4 rounded-2xl border border-border bg-card p-5">
                                    <Field
                                        label="Title"
                                        htmlFor="title"
                                        error={e.title}
                                    >
                                        <Input
                                            id="title"
                                            name="title"
                                            required
                                            maxLength={150}
                                            defaultValue={a?.title}
                                            placeholder="e.g. Sports day on Friday 14 March"
                                        />
                                    </Field>
                                    <Field
                                        label="Message"
                                        htmlFor="body"
                                        error={e.body}
                                    >
                                        <textarea
                                            id="body"
                                            name="body"
                                            required
                                            rows={8}
                                            maxLength={5000}
                                            defaultValue={a?.body}
                                            className={textareaClass}
                                            placeholder="What parents need to know, and what to do."
                                        />
                                    </Field>

                                    <div className="grid gap-2">
                                        <p className="text-sm font-medium">
                                            Photo or PDF{' '}
                                            <span className="font-normal text-muted-foreground">
                                                (optional)
                                            </span>
                                        </p>
                                        {a?.attachment && !file && (
                                            <div className="flex flex-wrap items-center gap-3 text-sm">
                                                <a
                                                    href={a.attachment.url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className={cn(
                                                        'inline-flex items-center gap-1.5 text-primary',
                                                        removeFile &&
                                                            'line-through opacity-60',
                                                    )}
                                                >
                                                    <Paperclip className="size-4" />
                                                    {a.attachment.name}
                                                </a>
                                                <label className="flex items-center gap-1.5 text-muted-foreground">
                                                    <input
                                                        type="checkbox"
                                                        name="remove_attachment"
                                                        value="1"
                                                        checked={removeFile}
                                                        onChange={(ev) =>
                                                            setRemoveFile(
                                                                ev.target
                                                                    .checked,
                                                            )
                                                        }
                                                        className="size-4"
                                                    />
                                                    Remove it
                                                </label>
                                            </div>
                                        )}
                                        <label className="inline-flex cursor-pointer items-center gap-2 justify-self-start rounded-lg border border-dashed border-border px-3 py-2 text-sm hover:bg-muted">
                                            <Paperclip className="size-4" />
                                            {file ??
                                                (a?.attachment
                                                    ? 'Replace with another file'
                                                    : 'Add a circular, letter or poster')}
                                            <input
                                                type="file"
                                                name="attachment"
                                                accept="image/*,application/pdf"
                                                className="sr-only"
                                                onChange={(ev) =>
                                                    setFile(
                                                        ev.target.files?.[0]
                                                            ?.name ?? null,
                                                    )
                                                }
                                            />
                                        </label>
                                        <InputError message={e.attachment} />
                                    </div>
                                </section>

                                <section className="grid gap-3 rounded-2xl border border-border bg-card p-5">
                                    {isAdmin && (
                                        <CheckboxField
                                            name="pinned"
                                            label="Pin it to the top (for term dates and other things parents look up)"
                                            defaultChecked={a?.pinned}
                                        />
                                    )}
                                    {!a && (
                                        <CheckboxField
                                            name="whatsapp_parents"
                                            label="Send it to the parents on WhatsApp"
                                            description="Each message is paid for, so keep this for news every parent needs."
                                            defaultChecked
                                        />
                                    )}
                                    {!a && (
                                        <CheckboxField
                                            name="email_parents"
                                            label="Also email the parents who gave an email address"
                                            defaultChecked
                                        />
                                    )}
                                </section>

                                <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                    <Button variant="ghost" asChild>
                                        <Link href={index()}>Cancel</Link>
                                    </Button>
                                    <Button
                                        type="submit"
                                        size="lg"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        {a ? 'Save' : 'Post it'}
                                    </Button>
                                </div>
                            </>
                        );
                    }}
                </Form>
            </PageBody>
        </>
    );
}

function Chip({
    on,
    onChange,
    children,
}: {
    on: boolean;
    onChange: (on: boolean) => void;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            aria-pressed={on}
            onClick={() => onChange(!on)}
            className={cn(
                'rounded-full border px-3 py-1.5 text-sm transition',
                on
                    ? 'border-primary bg-primary text-primary-foreground'
                    : 'border-border hover:bg-muted',
            )}
        >
            {children}
        </button>
    );
}

AnnouncementForm.layout = {
    breadcrumbs: [
        { title: 'Announcements', href: index() },
        { title: 'Write', href: create() },
    ],
};
