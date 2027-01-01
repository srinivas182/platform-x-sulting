export type Q = { id: string; type: 'choice' | 'number' | 'slider' | 'money'; text: string; help: string; required: boolean; options: { id: string; label: string }[]; min: number; max: number; unit: string; sectors: string[]; showIf: { question: string; options: string[] } };
export type Answers = Record<string, string | number | null>;

/** Same rule as the server: a question shows only for its sectors and earlier answers. */
export function visible<T extends Q>(questions: T[], answers: Answers, sector: string): T[] {
    const shown: T[] = [];
    for (const q of questions) {
        if (q.sectors.length && !q.sectors.includes(sector)) continue;
        if (q.showIf.question && (!shown.some((s) => s.id === q.showIf.question) || !q.showIf.options.includes(String(answers[q.showIf.question] ?? '')))) continue;
        shown.push(q);
    }
    return shown;
}

export type Result = {
    score: number;
    band: { label: string; text: string; tone: 'low' | 'middle' | 'good' };
    areas: { id: string; label: string; score: number | null }[];
    gap: { id: string; label: string; text: string; action: string } | null;
    value: { low: number; high: number; title: string; text: string; assumptions: string[] } | null;
    noValue: string | null;
};
