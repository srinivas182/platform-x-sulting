import { Brackets, ButtonLink, Logo } from '@/components/ui';
import { Head } from '@inertiajs/react';

const text: Record<number, [string, string]> = {
    403: ['You do not have access to this page', 'Ask an administrator if you need it for your work.'],
    404: ['We cannot find that page', 'The address may be wrong, or the page may have moved.'],
    429: ['That was a lot of tries', 'Wait a minute, then try again.'],
    500: ['Something went wrong on our side', 'Your work is safe. Try again in a few minutes.'],
    503: ['We are making an improvement', 'We will be back in a few minutes.'],
};

export default function ErrorPage({ status }: { status: number }) {
    const [title, body] = text[status] ?? text[500];
    return (
        <main className="grid min-h-dvh place-items-center bg-navy px-4 py-10">
            <Head title={title} />
            <div className="w-full max-w-lg"><Logo className="mb-8 h-11" /><Brackets><div className="bg-white p-8"><h1 className="text-2xl">{title}</h1><p className="mt-2 mb-6 text-muted">{body}</p><ButtonLink href="/">Go to the home page</ButtonLink></div></Brackets></div>
        </main>
    );
}
