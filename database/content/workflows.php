<?php

/* Starting points. Each one is a draft until someone tests it and an administrator switches it on. */
$task = fn (string $text, int $days): array => ['do' => 'task', 'text' => $text, 'days' => $days];
$wait = fn (int $n, string $unit = 'workdays'): array => ['do' => 'wait', 'n' => $n, 'unit' => $unit];
$only = fn (string $field, string $is, string $value): array => compact('field', 'is', 'value');
$mail = fn (string $subject, string $body, string $button = '', string $link = ''): array => ['do' => 'email', 'kind' => 'service', ...compact('subject', 'body', 'button', 'link')];

return [
    ['id' => 'new', 'name' => 'Welcome a new lead', 'line' => 'Gives the lead an owner and a first task, and answers the same day.', 'trigger' => 'lead', 'trigger_value' => null, 'conditions' => [], 'words' => ['new', 'lead', 'welcome', 'enquiry', 'writes', 'contact', 'arrives', 'owner'],
        'steps' => [['do' => 'assign', 'who' => 'turn'], $task('Phone {name} about {service}', 1), $mail('We have your message', "Hi {name},\n\nThank you for writing to us. {owner} will phone you within one working day.\n\nIf you would rather choose a time yourself, use the button below.\n\n{us}", 'Choose a time', '/book')]],
    ['id' => 'hot', 'name' => 'Act fast on a strong lead', 'line' => 'Tells the owner at once when a lead scores high.', 'trigger' => 'lead', 'trigger_value' => null, 'conditions' => [$only('score', 'min', '60')], 'words' => ['hot', 'strong', 'score', 'high', 'fast', 'urgent', 'alert'],
        'steps' => [['do' => 'assign', 'who' => 'turn'], ['do' => 'alert', 'text' => 'A strong lead just came in. Phone today.', 'who' => 'owner'], $task('Phone {name} today', 0)]],
    ['id' => 'check', 'name' => 'Follow up a free check', 'line' => 'Offers a call two days after someone finishes a check.', 'trigger' => 'check', 'trigger_value' => null, 'conditions' => [], 'words' => ['check', 'finishes', 'finished', 'result', 'report', 'score', 'quiz'],
        'steps' => [$wait(2), $mail('Any questions about your result?', "Hi {name},\n\nYou finished our check on {service}. A score is useful, but the reason behind it is worth more.\n\nIf you want, we go through it together in a free 30-minute call. If not, the result stays yours.\n\n{us}", 'Choose a time', '/book'), $wait(3), $task('Phone {name} about their result', 1)]],
    ['id' => 'missed', 'name' => 'Missed a call', 'line' => 'They already get an email to choose a new time. This adds a phone call if they do not.', 'trigger' => 'missed', 'trigger_value' => null, 'conditions' => [], 'words' => ['missed', 'misses', 'meeting', 'call', 'show', 'absent', 'noshow'],
        'steps' => [$wait(2), ['do' => 'only', ...$only('call', 'yes', '0')], $task('Phone {name}. They missed a call and did not choose a new time', 0)]],
    ['id' => 'quiet', 'name' => 'Wake a quiet lead', 'line' => 'Writes once, then asks a person to decide.', 'trigger' => 'quiet', 'trigger_value' => '14', 'conditions' => [], 'words' => ['quiet', 'silent', 'cold', 'stuck', 'days', 'nothing', 'forgotten', 'answer'],
        'steps' => [$mail('Is this still on your list?', "Hi {name},\n\nWe have not spoken for a while about {service}.\n\nDoes it still worry you? If yes, choose a time that suits you. If not, just tell us and we close it.\n\n{us}", 'Choose a time', '/book'), $wait(5), $task('Decide about {name}: one more call, or close the lead', 1)]],
    ['id' => 'signed', 'ends' => [], 'name' => 'A client signed', 'line' => 'Makes sure someone says thank you in person.', 'trigger' => 'signed', 'trigger_value' => null, 'conditions' => [], 'words' => ['sign', 'signs', 'signed', 'proposal', 'accept', 'accepted', 'won', 'start'],
        'steps' => [$task('Phone {name} to say thank you and agree the first meeting', 1), ['do' => 'alert', 'text' => 'A client signed. Check that the work has a lead.', 'who' => 'admins']]],
    ['id' => 'late', 'ends' => ['paid'], 'name' => 'An invoice is late', 'line' => 'The client already gets one reminder. This adds a friendly call, then tells HQ.', 'trigger' => 'late', 'trigger_value' => '5', 'conditions' => [], 'words' => ['invoice', 'unpaid', 'late', 'overdue', 'pay', 'paid', 'money', 'owes', 'bill'],
        'steps' => [$task('Phone {name} about the late invoice. Ask whether something is wrong', 1), $wait(5), ['do' => 'alert', 'text' => 'An invoice was late. Check whether it is paid now.', 'who' => 'admins']]],
    ['id' => 'closed', 'ends' => [], 'name' => 'After the work is finished', 'line' => 'Plans a check-up call a month later.', 'trigger' => 'closed', 'trigger_value' => null, 'conditions' => [], 'words' => ['finished', 'finish', 'complete', 'completed', 'engagement', 'work', 'closed', 'end', 'after', 'review'],
        'steps' => [$task('Thank {name} and ask who else we could help', 2), $wait(30, 'days'), $task('Phone {name}: is the result still there, and what is next?', 1)]],
];
