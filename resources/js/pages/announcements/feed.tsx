import { Head } from '@inertiajs/react';
import AnnouncementCard from '@/components/announcements/announcement-card';
import type { Announcement } from '@/components/announcements/announcement-card';
import EmptyState from '@/components/empty-state';
import PageHeader, { PageBody } from '@/components/page-header';
import { index } from '@/routes/announcements';

/** A parent's announcements: the whole school's and their children's classes'. */
export default function AnnouncementFeed({
    announcements,
}: {
    announcements: Announcement[];
}) {
    return (
        <>
            <Head title="Announcements" />
            <PageBody>
                <PageHeader
                    title="Announcements"
                    description="News from the school, for the whole school and your children’s classes."
                />
                {announcements.length === 0 ? (
                    <EmptyState
                        title="Nothing yet"
                        description="When the school posts news, you’ll see it here."
                    />
                ) : (
                    <div className="grid max-w-3xl gap-4">
                        {announcements.map((a) => (
                            <AnnouncementCard key={a.id} announcement={a} />
                        ))}
                    </div>
                )}
            </PageBody>
        </>
    );
}

AnnouncementFeed.layout = {
    breadcrumbs: [{ title: 'Announcements', href: index() }],
};
