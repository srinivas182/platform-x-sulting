<?php

$id = 0;
$b = function (string $type, string $title, string $text = '', array $more = []) use (&$id): array {
    return ['id' => 'start-'.(++$id), 'type' => $type, 'title' => $title, 'text' => $text, ...$more];
};
$i = fn (array ...$items): array => ['items' => array_map(fn (array $x): array => ['title' => $x[0], 'text' => $x[1] ?? ''], $items)];
$go = ['button' => 'Talk to us', 'link' => '/contact'];

return [
    ['home', 'Home', 'Where is your profit leaking?', 'We help South African business owners protect profit, fix projects, cut costs and get ready for funding.', [
        $b('hero', 'Where is your profit leaking?', 'Most owners look at sales first. Price is often the faster answer. Move the sliders and see what 1% would do for you.', ['button' => 'Take a free check', 'link' => '/checks', 'note' => 'No sign-up. Your numbers stay on this page.', 'tool' => 'margin']),
        $b('problems', 'Pick the problem that sounds like yours', 'You do not need to know which service you need.'),
        $b('checks', 'A few minutes now could save you months', 'Answer a few questions and see your score straight away.'),
        $b('sample', 'You leave with an answer, even if you never call us', 'Every check shows your result before it asks for your details.', $i(['A score across price, risk, value, cost and scale'], ['The one gap to look at first'], ['A possible rand value, with the assumptions shown'])),
        $b('steps', 'One team, from first question to proven result', 'Senior people stay on your work, and you confirm the value before we count it.', $i(['Diagnose', 'Find the real cause, using your numbers.'], ['Disrupt', 'Question old habits and compare options.'], ['Design', 'Agree the plan, cost and measures.'], ['Deploy', 'Make the change with your team.'], ['Drive', 'Track the rand value until it holds.'])),
        $b('sectors', 'Good ideas travel between industries', 'We borrow what works in one sector and fit it to yours.'),
        $b('library', 'Worth your time'),
        $b('action', 'Bring us the problem you keep coming back to', '', $go),
    ]],
    ['how-we-work', 'How we work', 'How we work', 'Five clear steps, from finding the real cause to proving the value in rand.', [
        $b('hero', 'You will always know what happens next', 'Every piece of work follows the same five steps. You see the cost before we start and confirm the result at the end.', [...$go, 'note' => '', 'tool' => 'none']),
        $b('steps', 'The five steps', '', $i(['Diagnose', 'We study your numbers and speak to your people. We look for the cause, not the symptom.'], ['Disrupt', 'We question habits and compare options, including ones from other industries.'], ['Design', 'We agree the plan, the cost, who does what and how to measure success.'], ['Deploy', 'We make the change with your team, one step at a time.'], ['Drive', 'We track the result until it holds without us.'])),
        $b('points', 'How we measure value', 'Five questions we ask about every decision.', $i(['Price', 'Are you paid fairly for what you provide?'], ['Risk', 'What could go wrong, and what would it cost?'], ['Value', 'What does the customer really gain?'], ['Cost', 'What does it take, including the hidden parts?'], ['Scale', 'Will it still work when you grow?'])),
        $b('questions', 'What people ask first', '', $i(['Do you give fixed prices?', 'Yes, for the first step of each service. You see the price before you agree.'], ['Who will do my work?', 'You will know the name of the person leading it before you sign. If a partner does it, we say so.'], ['What if it does not work?', 'We tell you early and change course. Value counts only when you confirm it.'])),
        $b('action', 'Start with one question', '', $go),
    ]],
    ['about', 'About us', 'About us', 'Who we are, what we believe and how we work with South African businesses.', [
        $b('hero', 'Your problem becomes our problem', 'We are a South African consultancy for owners who want clear answers and people who stay to see them through.', [...$go, 'note' => '', 'tool' => 'none']),
        $b('points', 'What you can hold us to', '', $i(['Plain words', 'If you need a dictionary to read our report, we have failed.'], ['Senior people', 'The person you meet is the person who works on it.'], ['Honest limits', 'We say when we are not the right choice.'], ['Proof in rand', 'You confirm the result before we call it one.'])),
        $b('action', 'Meet us', '', $go),
    ]],
    ['partners', 'Partners and alliances', 'Partners and alliances', 'The qualified specialists we work with, and how we choose them.', [
        $b('hero', 'Specialists where it matters', 'Law, disputes and some technical work need qualified people. We bring in the right ones and tell you who they are.', ['button' => '', 'link' => '', 'note' => '', 'tool' => 'none']),
        $b('partners', 'Who we work with', 'We name a partner only after we both sign an agreement and they agree to be named.'),
        $b('points', 'What every partner agrees to', '', $i(['Proof of skill', 'We check qualifications, registration and experience.'], ['Your information stays private', 'Partners see only the work assigned to them.'], ['No hidden payments', 'You see who does the work and what it costs.'], ['One contact for you', 'You deal with one lead, whoever is involved.'])),
        $b('enquiry', 'Work with us', 'Tell us what you do and where you have done it.'),
    ]],
    ['governance', 'Governance and independence', 'Governance and independence', 'How we protect your information, avoid conflicts and keep our advice independent.', [
        $b('hero', 'Advice you can trust, and check', 'Good advice is worth little if someone else is paying for it. These are the rules we work by.', ['button' => '', 'link' => '', 'note' => '', 'tool' => 'none']),
        $b('points', 'How we stay independent', '', $i(['We never take money from your suppliers', 'If we suggest a supplier, we gain nothing from it.'], ['We declare conflicts first', 'If we have a link to someone involved, you hear it before we start.'], ['No referral rewards on claims or legal work', 'The person who sent you gains nothing from the outcome.'], ['No rewards linked to government work', 'We do not pay anyone for introducing public-sector work.'])),
        $b('points', 'How we protect you', '', $i(['Your information', 'Only the people on your work can see it. Every important action is recorded.'], ['Your results', 'We never use your name or numbers in public without your written approval.'], ['Money', 'One person prepares a payout and a different person approves it.'], ['Artificial intelligence', 'It can help us draft and summarise. People make the decisions.'])),
        $b('enquiry', 'Raise a concern', 'If something does not feel right, tell us. A senior person will read it.'),
    ]],
    ['refer', 'Share and Earn', 'Share and Earn', 'Know a business that needs help? How our referral programme works.', [
        $b('hero', 'Know someone who needs this?', 'If a business you introduce becomes a paying client, we may thank you with a share of the fee. Our clients are invited first.', ['button' => 'Get my sharing page', 'link' => '/refer/join', 'note' => 'Earning opens once the terms are final.', 'tool' => 'none']),
        $b('steps', 'How it will work', '', $i(['You share', 'Send a card or link from your own phone or email.'], ['They decide', 'They use a free check and choose for themselves.'], ['They pay', 'You earn only after a client has paid us.'], ['You are paid', 'We check it, approve it and pay you in cash.'])),
        $b('points', 'What keeps it fair', '', $i(['You never earn for sign-ups', 'Clicks, meetings and introductions do not earn.'], ['One level only', 'Nobody earns from people you bring in.'], ['Their details stay private', 'You see progress, never their results or fees.'], ['Some work is excluded', 'Claims, legal and government work never earn.'])),
    ]],
    ['privacy', 'Privacy', 'Privacy', 'What we collect on this website, why, and how to ask us to delete it.', [
        $b('words', 'Your privacy', "This is a working draft. A South African lawyer must approve it before it is published.\n\nWhen you send us an enquiry, we keep your name, contact details and message so that we can reply. We also note which page you used and how you reached us.\n\nWe send tips and news only if you tick the box. You can stop them at any time.\n\nThis website uses only the cookies it needs to work. It has no advertising or tracking cookies.\n\nYou may ask to see, correct or delete what we hold about you."),
    ]],
    ['terms', 'Terms', 'Terms', 'The terms for using this website.', [
        $b('words', 'Website terms', "This is a working draft. A South African lawyer must approve it before it is published.\n\nThe tools on this website give estimates from the numbers you enter. They are a guide and not a promise or professional advice."),
    ]],
];
