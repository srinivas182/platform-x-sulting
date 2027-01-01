import Guide, { type GuideText } from '@/components/guide';
import PortalLayout from '@/layouts/portal';

export default function PortalGuide({ guides }: { guides: GuideText[] }) {
    return <PortalLayout title="How this works" lead="A short guide to your pages."><Guide guides={guides} /></PortalLayout>;
}
