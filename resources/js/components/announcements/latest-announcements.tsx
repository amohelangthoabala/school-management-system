import { Link } from '@inertiajs/react';
import { ArrowRight, Megaphone } from 'lucide-react';
import AnnouncementCard from '@/components/announcements/announcement-card';
import type { Announcement } from '@/components/announcements/announcement-card';
import { index } from '@/routes/announcements';

/** The newest announcements, on a parent's dashboard and child's page. */
export default function LatestAnnouncements({
    announcements,
    title = 'From the school',
}: {
    announcements: Announcement[];
    title?: string;
}) {
    if (announcements.length === 0) {
        return null;
    }

    return (
        <section className="grid gap-3">
            <div className="flex items-center justify-between gap-3">
                <h2 className="flex items-center gap-2 font-display text-2xl font-semibold">
                    <Megaphone className="size-5 text-coral" />
                    {title}
                </h2>
                <Link
                    href={index()}
                    className="inline-flex items-center gap-1 text-sm font-medium text-primary"
                >
                    All announcements <ArrowRight className="size-4" />
                </Link>
            </div>
            <div className="grid gap-3 lg:grid-cols-2">
                {announcements.map((a) => (
                    <AnnouncementCard key={a.id} announcement={a} compact />
                ))}
            </div>
        </section>
    );
}
