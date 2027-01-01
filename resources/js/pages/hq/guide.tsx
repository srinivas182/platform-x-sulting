import Guide, { type GuideText } from '@/components/guide';
import HqLayout from '@/layouts/hq';

export default function HqGuide({ guides }: { guides: GuideText[] }) {
    return <HqLayout title="Guide" lead="The tasks you do most, step by step."><Guide guides={guides} /></HqLayout>;
}
