import { FileText, Paperclip, Pin } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type Announcement = {
    id: number;
    title: string;
    body: string;
    pinned: boolean;
    whole_school: boolean;
    audience: string;
    author: string | null;
    posted_at: string;
    edited: boolean;
    attachment: { name: string; is_image: boolean; url: string } | null;
    is_new?: boolean;
};

export function postedOn(iso: string): string {
    const date = new Date(iso);
    const days = Math.floor((Date.now() - date.getTime()) / 86_400_000);

    if (days < 1 && new Date().toDateString() === date.toDateString()) {
        return `Today, ${date.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })}`;
    }

    return date.toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
        ...(days > 300 ? { year: 'numeric' } : {}),
    });
}

/**
 * One announcement as parents and staff read it. `footer` holds the staff
 * actions (read count, share, edit).
 */
export default function AnnouncementCard({
    announcement: a,
    footer,
    compact = false,
}: {
    announcement: Announcement;
    footer?: ReactNode;
    compact?: boolean;
}) {
    return (
        <article
            className={cn(
                'grid gap-3 rounded-2xl border bg-card p-5',
                a.is_new ? 'border-primary/50' : 'border-border',
            )}
        >
            <header className="grid gap-1">
                <p className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                    {a.pinned && (
                        <span className="inline-flex items-center gap-1 rounded-full bg-sun-soft px-2 py-0.5 font-medium text-foreground">
                            <Pin className="size-3" /> Pinned
                        </span>
                    )}
                    {a.is_new && (
                        <span className="rounded-full bg-primary px-2 py-0.5 font-medium text-primary-foreground">
                            New
                        </span>
                    )}
                    <span>
                        {postedOn(a.posted_at)}
                        {a.author ? ` · ${a.author}` : ''}
                        {` · ${a.audience}`}
                        {a.edited ? ' · edited' : ''}
                    </span>
                </p>
                <h2 className="font-display text-lg font-semibold">
                    {a.title}
                </h2>
            </header>
            <p
                className={cn(
                    'text-sm whitespace-pre-line',
                    compact && 'line-clamp-4',
                )}
            >
                {a.body}
            </p>
            {a.attachment &&
                (a.attachment.is_image && !compact ? (
                    <a
                        href={a.attachment.url}
                        target="_blank"
                        rel="noreferrer"
                        className="block overflow-hidden rounded-xl border border-border"
                    >
                        <img
                            src={a.attachment.url}
                            alt={a.attachment.name}
                            className="max-h-96 w-full object-contain"
                            loading="lazy"
                        />
                    </a>
                ) : (
                    <a
                        href={a.attachment.url}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-2 justify-self-start rounded-lg border border-border px-3 py-2 text-sm text-primary hover:bg-muted"
                    >
                        {a.attachment.is_image ? (
                            <Paperclip className="size-4" />
                        ) : (
                            <FileText className="size-4" />
                        )}
                        {a.attachment.name}
                    </a>
                ))}
            {footer}
        </article>
    );
}
