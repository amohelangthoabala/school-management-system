import { router } from '@inertiajs/react';
import { Camera, CheckCircle2, FileText, ImageIcon, X } from 'lucide-react';
import { useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { shrinkPhoto } from '@/lib/shrink-photo';
import { cn } from '@/lib/utils';

export type Upload = {
    id: number;
    document: string;
    name: string;
    size: number;
    is_image: boolean;
    url: string;
    added_at: string;
};

const PER_DOCUMENT = 3;

/**
 * The school's list of documents, each with the photos or PDFs the parent
 * has added. Used on the parent's application page.
 */
export default function DocumentUploads({
    title,
    note,
    documents,
    uploads,
    stillNeeded = [],
    storeUrl,
    destroyUrl,
    editable,
}: {
    title: string;
    note: string;
    documents: string[];
    uploads: Upload[];
    /** Documents the school is waiting for. */
    stillNeeded?: string[];
    storeUrl: string;
    destroyUrl: (id: number) => string;
    editable: boolean;
}) {
    const added = documents.filter((d) =>
        uploads.some((u) => u.document === d),
    ).length;

    return (
        <section className="rounded-2xl border border-border bg-card p-5">
            <h2 className="flex items-center gap-2 font-display text-lg font-semibold">
                <FileText className="size-5 text-primary" />
                {title}
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">{note}</p>
            <p className="mt-2 text-xs font-medium text-muted-foreground">
                {added} of {documents.length} added
            </p>
            <ul className="mt-3 grid gap-2">
                {documents.map((doc) => (
                    <DocumentRow
                        key={doc}
                        document={doc}
                        files={uploads.filter((u) => u.document === doc)}
                        needed={stillNeeded.includes(doc)}
                        storeUrl={storeUrl}
                        destroyUrl={destroyUrl}
                        editable={editable}
                    />
                ))}
            </ul>
        </section>
    );
}

function DocumentRow({
    document,
    files,
    needed,
    storeUrl,
    destroyUrl,
    editable,
}: {
    document: string;
    files: Upload[];
    needed: boolean;
    storeUrl: string;
    destroyUrl: (id: number) => string;
    editable: boolean;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const has = files.length > 0;

    const send = async (file: File) => {
        setError(null);
        setBusy(true);
        const small = await shrinkPhoto(file);

        router.post(
            storeUrl,
            { document, file: small },
            {
                forceFormData: true,
                preserveScroll: true,
                onError: (e) =>
                    setError(
                        e.file ?? e.document ?? 'That didn’t work. Try again.',
                    ),
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <li
            className={cn(
                'rounded-xl border px-3 py-2.5',
                has
                    ? 'border-border bg-background'
                    : 'border-dashed border-border',
            )}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="flex items-start gap-2 text-sm font-medium">
                    {has ? (
                        <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-leaf" />
                    ) : (
                        <span className="mt-1.5 size-2 shrink-0 rounded-full bg-muted-foreground/40" />
                    )}
                    <span>
                        {document}
                        {needed && !has && (
                            <span className="ml-2 rounded-full bg-sun-soft px-2 py-0.5 text-xs font-medium">
                                Still needed
                            </span>
                        )}
                    </span>
                </p>
                {editable && files.length < PER_DOCUMENT && (
                    <>
                        <input
                            ref={input}
                            type="file"
                            accept="image/*,application/pdf"
                            className="sr-only"
                            aria-label={`Add ${document}`}
                            onChange={(e) => {
                                const file = e.target.files?.[0];
                                e.target.value = '';

                                if (file) {
                                    void send(file);
                                }
                            }}
                        />
                        <Button
                            type="button"
                            size="sm"
                            variant={has ? 'ghost' : 'outline'}
                            disabled={busy}
                            onClick={() => input.current?.click()}
                        >
                            {busy ? <Spinner /> : <Camera />}
                            {busy
                                ? 'Sending…'
                                : has
                                  ? 'Add another page'
                                  : 'Add a photo or PDF'}
                        </Button>
                    </>
                )}
            </div>
            {files.length > 0 && (
                <ul className="mt-2 grid gap-1 pl-6">
                    {files.map((f) => (
                        <li
                            key={f.id}
                            className="flex items-center gap-2 text-sm text-muted-foreground"
                        >
                            {f.is_image ? (
                                <ImageIcon className="size-4 shrink-0" />
                            ) : (
                                <FileText className="size-4 shrink-0" />
                            )}
                            <a
                                href={f.url}
                                target="_blank"
                                rel="noreferrer"
                                className="min-w-0 truncate underline-offset-4 hover:underline"
                            >
                                {f.name}
                            </a>
                            <span className="shrink-0 text-xs">
                                {Math.max(1, Math.round(f.size / 1024))} KB
                            </span>
                            {editable && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="ml-auto size-7 shrink-0"
                                    aria-label={`Remove ${f.name}`}
                                    onClick={() =>
                                        router.delete(destroyUrl(f.id), {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    <X />
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <InputError message={error ?? undefined} className="mt-1" />
        </li>
    );
}
