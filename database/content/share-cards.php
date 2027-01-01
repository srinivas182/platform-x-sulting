<?php

/*
| Starting share cards. They are drafts until HQ approves them. Each one asks a
| question and promises nothing. {link} becomes the sharer's own link.
*/
$free = 'A free check. You see your score before we ask who you are.';
$c = fn (string $code, string $name, string $headline, string $line, string $look, string $social, string $friend): array => [
    'code' => $code, 'name' => $name, 'headline' => $headline, 'line' => $line, 'look' => $look,
    'texts' => [
        'social' => "{$social} This free check takes a few minutes.",
        'whatsapp' => "Hi. {$friend} This free check takes a few minutes, and you see your score straight away: {link}",
        'subject' => $headline,
        'email' => "Hi,\n\n{$friend}\n\nThis free check takes a few minutes. You see your score and the first thing to look at, before they ask who you are:\n{link}\n\nI hope it helps.",
    ],
];

return [
    $c('S01', 'Profit: where is it leaking?', 'Where is your profit leaking?', $free, 'navy', 'Good sales and still not enough profit? The reason is often price, discounts or cost.', 'Sales can be fine while the money is not. I saw this and thought of you.'),
    $c('S01', 'Profit: who decides discounts?', 'Who in your business may give a discount?', 'If the answer is “everyone”, this free check is for you.', 'gold', 'Who in your business may give a discount? If the answer is “everyone”, look at this.', 'Do you know how much your team gives away in discounts? This may help you find out.'),
    $c('S02', 'Strategy: the right direction?', 'Are you growing in the right direction?', $free, 'light', 'Busy is not the same as growing. Is your business moving in the right direction?', 'It is hard to choose between good plans. I saw this and thought of you.'),
    $c('S02', 'Strategy: too many ideas', 'Ten good ideas. Which two come first?', 'A free check for leaders with more ideas than time.', 'navy', 'Ten good ideas and time for two. Which ones come first?', 'More ideas than time? This may help you choose.'),
    $c('S03', 'Product: worth building?', 'Is your product idea worth building?', 'Find out before you spend the money. A free check.', 'gold', 'Before you build it, ask who will pay for it.', 'Thinking about a new product or service? Try this before you spend money on it.'),
    $c('S03', 'Product: who will pay?', 'Who will pay for your new product?', $free, 'light', 'A good idea needs someone who will pay for it. Do you know who that is?', 'A good question to ask before building something new. I thought of you.'),
    $c('S04', 'Project: on budget?', 'Will your project finish on budget?', $free, 'navy', 'Will your project finish on budget? Most warning signs show early, if you know where to look.', 'Is a project worrying you? This may help you see where you stand.'),
    $c('S04', 'Project: the real date', 'What is the real finish date of your project?', 'A free check for owners and sponsors.', 'gold', 'Every project has a planned finish date and a real one. Do you know the real one?', 'Do you believe the finish date you were given? Try this.'),
    $c('S05', 'Claim: could you prove it?', 'Could you prove your claim today?', $free, 'light', 'A claim is only as strong as its records. Could you prove yours today?', 'Thinking about a claim? See how strong your records are first.'),
    $c('S05', 'Claim: the records', 'Would your records win your case?', 'A free check for contractors and project owners.', 'navy', 'Delay, extra cost or a disagreement? Your records matter most.', 'Delay or extra cost on a job? This checks if your records are ready.'),
    $c('S06', 'Suppliers: paying too much?', 'Are you paying your suppliers too much?', $free, 'gold', 'When did you last compare what you pay your ten biggest suppliers?', 'Supplier costs going up? This may show you where to start.'),
    $c('S06', 'Suppliers: the big ten', 'Ten suppliers take most of your money. Which ten?', 'A free check for owners and finance managers.', 'navy', 'A few suppliers usually take most of the money. Do you know which ones?', 'Do you know which suppliers take most of your money? This helps.'),
    $c('S07', 'Automation: three tasks', 'Which three tasks should you automate first?', $free, 'light', 'Everybody talks about AI. Which three tasks in your business should go first?', 'Not sure where to start with AI? This gives you a first answer.'),
    $c('S07', 'Automation: the same thing twice', 'How often does your team type the same thing twice?', 'A free check for teams that lose hours to repeat work.', 'gold', 'How often does your team type the same thing twice?', 'Is your team losing hours to repeat work? Have a look at this.'),
    $c('S08', 'Assets: what could stop you?', 'Which asset could stop your business?', $free, 'navy', 'One machine, one vehicle, one server. Which one could stop your business tomorrow?', 'Do you depend on one machine, vehicle or server? This may help.'),
    $c('S08', 'Assets: what would a day cost?', 'What would one day of standing still cost you?', 'A free check for businesses that depend on equipment.', 'light', 'What would one day of standing still cost you?', 'Do you know what one day without your main machine would cost?'),
    $c('S09', 'Funding: would they say yes?', 'Would a funder say yes today?', $free, 'gold', 'Would a funder say yes today? Get ready before you apply.', 'Before you apply for funding, see if you are ready.'),
    $c('S09', 'Funding: the first question', 'What is the first thing a funder will ask you?', 'A free check to do before you apply.', 'navy', 'Do you know the first thing a funder will ask you?', 'Looking for funding? Do this before you apply.'),
    $c('S10', 'People: a month away', 'Could your business run without you for a month?', $free, 'light', 'Could your business run without you for a month?', 'When did you last take a real holiday? I saw this and thought of you.'),
    $c('S10', 'People: every question comes to you', 'Does every question still come to you?', 'A free check for owners who carry too much.', 'navy', 'If every question still comes to you, the business depends on you.', 'Owners often carry too much. This shows what to hand over first.'),
    $c('S11', 'Contracts: what is hiding?', 'What is hiding in your contracts?', $free, 'gold', 'The costly parts of a contract are often the quiet ones. What is hiding in yours?', 'Before you sign that contract, try this.'),
    $c('S11', 'Contracts: before you sign', 'Do you know what you are about to sign?', 'A free check for long, large or cross-border contracts.', 'light', 'Do you know what you are about to sign?', 'Is a big contract coming up? Look at this before you sign.'),
    ...array_map(fn (array $x): array => [
        'sector' => $x[0], 'name' => $x[1], 'headline' => $x[2], 'line' => 'Choose a free check. You see your score before we ask who you are.', 'look' => $x[3],
        'texts' => ['social' => "{$x[4]} These free checks take a few minutes each.", 'whatsapp' => "Hi. {$x[4]} I saw these free checks and thought of you: {link}", 'subject' => $x[2], 'email' => "Hi,\n\n{$x[4]}\n\nI saw these free checks and thought of you. You see your score before they ask who you are:\n{link}"],
    ], [
        ['construction', 'Construction: busy or earning?', 'Busy on site. But is the job making money?', 'navy', 'In construction, a full order book does not always mean a full bank account.'],
        ['manufacturing', 'Manufacturing: the hidden cost', 'What does your factory lose that nobody counts?', 'light', 'Every factory loses time and material that nobody counts.'],
        ['trade', 'Trade and hospitality: what stays?', 'Good sales. How much of it stays with you?', 'gold', 'A busy shop or restaurant can still lose money.'],
    ]),
];
