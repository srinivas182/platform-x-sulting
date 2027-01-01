<?php

/* Short lessons every agent finishes before they get access. Plain words, two questions each. */
$q = fn (string $ask, array $options, int $answer, string $why): array => compact('ask', 'options', 'answer', 'why');

return [
    ['id' => 'help', 'title' => 'How we help', 'text' => [
        'We help business owners protect profit, fix projects, cut costs and get ready for funding. Every service starts with one small, fixed first step.',
        'Start with the problem and not with the service. Ask what worries the owner most. Then offer the free check that fits.',
        'You do not need to know every answer. Your job is to open the door. Our specialists do the work.',
    ], 'questions' => [
        $q('What do you talk about first?', ['The owner’s problem', 'Our list of services', 'The price'], 0, 'People buy help with a problem. The service comes later.'),
        $q('An owner asks a hard technical question. What do you do?', ['Guess', 'Say a specialist will answer, and write the question down', 'Change the subject'], 1, 'A wrong answer costs trust. A specialist’s answer builds it.'),
    ]],
    ['id' => 'honest', 'title' => 'Say only what is true', 'text' => [
        'Never promise a result, a saving or a funding approval. An estimate is an estimate, and we always show how we made it.',
        'Never give a price that is not approved. Never say a partner, funder or client works with us unless our website says so.',
        'Never give legal, tax or claims advice. Say that a qualified person will help.',
    ], 'questions' => [
        $q('The owner asks, “How much will you save me?”', ['“At least 20%.”', '“I cannot promise a number. The free check gives a first estimate.”', '“More than anyone else.”'], 1, 'Only an estimate with its reasons is honest.'),
        $q('Who may give legal advice?', ['You, if you are sure', 'Only a qualified person', 'Anyone in our team'], 1, 'Wrong legal advice can hurt the client and us.'),
    ]],
    ['id' => 'permission', 'title' => 'Ask before you add someone', 'text' => [
        'Add a person only when they know you are doing it. Say who we are and why we will contact them.',
        'Write down how you got permission. We follow the Protection of Personal Information Act.',
        'Never buy or copy lists. Never add someone who said no. If someone asks us to stop, tell us the same day.',
    ], 'questions' => [
        $q('You have a list of 200 numbers from a friend. What do you do?', ['Add them all', 'Add the best ten', 'Do not add them'], 2, 'Those people never agreed to be contacted.'),
        $q('When do you add a lead?', ['After they agree that we may contact them', 'After you find their number', 'After they pay'], 0, 'Permission comes first.'),
    ]],
    ['id' => 'earn', 'title' => 'How you earn', 'text' => [
        'You earn only after a client has paid us. A lead, a meeting or a signed proposal does not earn anything yet.',
        'You earn a share of what the client paid, without VAT, refunds or costs we pass on. If a client gets money back, the same share comes back from you.',
        'There is one level only. You cannot earn from people you bring in as agents. Work for government, claims, law and funding does not earn. Nor does a company you work for or own.',
    ], 'questions' => [
        $q('A client signs a proposal today. When do you earn?', ['Today', 'When the client has paid', 'At the end of the year'], 1, 'No payment, no commission.'),
        $q('Your brother’s company becomes a client. What do you do?', ['Keep quiet', 'Tell us before anything else', 'Ask a friend to add it'], 1, 'Connected companies cannot earn. Telling us early keeps your name clean.'),
    ]],
    ['id' => 'daily', 'title' => 'Your day in the platform', 'text' => [
        'Write a short note after every talk, and always plan the next step. Your page shows what is late.',
        'If we already know a company, the platform tells you and our team decides who continues. Please do not contact them while you wait.',
        'Ask for a proposal when the owner knows the problem, the budget and who decides. We write it. You stay with the client.',
    ], 'questions' => [
        $q('What do you do after each call?', ['Nothing', 'Write a note and plan the next step', 'Send a price'], 1, 'The next step is what moves a lead forward.'),
        $q('The platform says we may already know this company. What now?', ['Call them quickly', 'Wait for our team to decide', 'Add them under another name'], 1, 'Two people calling the same owner looks careless.'),
    ]],
];
