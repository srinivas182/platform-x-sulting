<?php

/* Starting words for proposals. A South African lawyer must check the terms before they are used without approval. */
return [
    'general' => [
        'summary' => 'You told us what is worrying you. This is how we suggest we help.',
        'scope' => ['A clear answer to the question we agreed', 'A short report in plain words', 'A meeting to decide what to do next'],
        'exclusions' => ['Legal, tax or audit advice'],
        'assumptions' => ['You give us the information we need within five working days.', 'One person on your side can make decisions.', 'Work can be done remotely unless we agree otherwise.'],
        'timeline' => [['title' => 'Start', 'text' => 'We agree what we need and who does what.'], ['title' => 'Work', 'text' => 'We study the facts and check them with your team.'], ['title' => 'Decide', 'text' => 'We show you what we found and agree the next step.']],
    ],
    'terms' => <<<'T'
1. What we do. We do the work described in this proposal with care and skill. Anything else is agreed in writing first, with its price.
2. Payment. You pay each invoice by its due date. We may pause work while an invoice is overdue.
3. Your information. We keep it private and use it only for this work. We follow the Protection of Personal Information Act.
4. Estimates. Estimates show their assumptions. They are not promises.
5. The results are yours. Once you have paid, you may use the reports we write for you. We keep the methods we brought with us.
6. Ending early. Either of us may end this with 14 days’ written notice. You pay for the work done up to that day.
7. If something goes wrong. Tell us and we will put it right. What we could owe you is limited to the fee you paid for this work, except where the law does not allow a limit.
8. Disagreements. We talk first. If that does not work, we try mediation before going to court. South African law applies.
T,
];
