import HqLayout from '@/layouts/hq';
import { Link } from '@inertiajs/react';

/** The text comes from our own file, never from a person. */
export default function OutsideGuide({ html }: { html: string }) {
    return <HqLayout title="Guide for developers" lead={<><Link className="link" href="/hq/outside">Outside systems</Link>. Send this to the people who run the other system.</>}><article className="panel guide max-w-4xl p-5 sm:p-8" dangerouslySetInnerHTML={{ __html: html }} /></HqLayout>;
}
