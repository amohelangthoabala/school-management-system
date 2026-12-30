import { Head, Link, usePage } from '@inertiajs/react';
import { Eye, MessageCircle, Pencil, Plus } from 'lucide-react';
import AnnouncementCard from '@/components/announcements/announcement-card';
import type { Announcement } from '@/components/announcements/announcement-card';
import EmptyState from '@/components/empty-state';
import { DeleteButton } from '@/components/form-dialog';
import PageHeader, { PageBody } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { create, destroy, edit, index } from '@/routes/announcements';

type StaffAnnouncement = Announcement & {
    read_count: number;
    parent_count: number;
    can_edit: boolean;
    whatsapp_url: string;
};

type Props = {
    announcements: StaffAnnouncement[];
    canPost: boolean;
};

/**
 * The school's announcements, for staff: write a new one, see how many
 * parents have read each, copy one into the WhatsApp groups.
 */
export default function Announcements({ announcements, canPost }: Props) {
    const shareUrl = (usePage().flash as { shareUrl?: string })?.shareUrl;

    return (
        <>
            <Head title="Announcements" />
            <PageBody>
                <PageHeader
                    title="Announcements"
                    description="News for parents: the whole school or chosen classes. Parents see it on Leseli and by email."
                    actions={
                        canPost && (
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus /> New announcement
                                </Link>
                            </Button>
                        )
                    }
                />

                {shareUrl && (
                    <div className="flex flex-col gap-3 rounded-2xl border border-primary/40 bg-card p-4 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm">
                            Posted. Many parents read the school’s WhatsApp
                            groups: share it there too.
                        </p>
                        <Button asChild size="sm" className="shrink-0">
                            <a href={shareUrl} target="_blank" rel="noreferrer">
                                <MessageCircle /> Share on WhatsApp
                            </a>
                        </Button>
                    </div>
                )}

                {announcements.length === 0 ? (
                    <EmptyState
                        title="No announcements yet"
                        description="Term dates, a sports day, a reminder about fees: write it once and every parent it’s for sees it."
                        action={
                            canPost && (
                                <Button asChild>
                                    <Link href={create()}>
                                        <Plus /> New announcement
                                    </Link>
                                </Button>
                            )
                        }
                    />
                ) : (
                    <div className="grid max-w-3xl gap-4">
                        {announcements.map((a) => (
                            <AnnouncementCard
                                key={a.id}
                                announcement={a}
                                footer={
                                    <div className="flex flex-wrap items-center gap-2 border-t border-border pt-3">
                                        <span className="mr-auto inline-flex items-center gap-1.5 text-sm text-muted-foreground">
                                            <Eye className="size-4" />
                                            {a.parent_count > 0
                                                ? `Read by ${a.read_count} of ${a.parent_count} ${a.parent_count === 1 ? 'parent' : 'parents'}`
                                                : 'No parents in these classes yet'}
                                        </span>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            asChild
                                        >
                                            <a
                                                href={a.whatsapp_url}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <MessageCircle /> WhatsApp
                                            </a>
                                        </Button>
                                        {a.can_edit && (
                                            <>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link href={edit(a.id)}>
                                                        <Pencil /> Edit
                                                    </Link>
                                                </Button>
                                                <DeleteButton
                                                    form={destroy.form(a.id)}
                                                    confirm={`Delete “${a.title}”? Parents won’t see it any more.`}
                                                />
                                            </>
                                        )}
                                    </div>
                                }
                            />
                        ))}
                    </div>
                )}
            </PageBody>
        </>
    );
}

Announcements.layout = {
    breadcrumbs: [{ title: 'Announcements', href: index() }],
};
