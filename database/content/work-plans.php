<?php

/* Starting work plans. "all" is used for every service, and each service adds its own lines. HQ can change them. */
$i = fn (string $stage, string $kind, string $title, bool $client = false): array => compact('stage', 'kind', 'title', 'client');

return [
    'all' => [
        $i('setup', 'task', 'Hold the first meeting and agree who does what', true),
        $i('setup', 'task', 'Ask the client for the information we need', true),
        $i('setup', 'approval', 'The starting numbers and how we will measure the result', true),
        $i('diagnose', 'task', 'Speak to the people who do the work'),
        $i('diagnose', 'milestone', 'The real cause is clear and checked', true),
        $i('disrupt', 'task', 'Compare at least three options'),
        $i('disrupt', 'approval', 'The option we will take forward', true),
        $i('design', 'milestone', 'The plan is ready, with an owner for each action', true),
        $i('design', 'approval', 'The plan and its dates', true),
        $i('deploy', 'task', 'Meet each week to clear what is in the way', true),
        $i('deploy', 'milestone', 'The plan is in daily use', true),
        $i('drive', 'task', 'Measure the result against the starting numbers', true),
        $i('drive', 'milestone', 'The team can keep it going without us', true),
    ],
    'S01' => [$i('diagnose', 'task', 'Map profit by customer, product and discount'), $i('design', 'task', 'Write the price and discount rule'), $i('deploy', 'task', 'Train the people who quote prices', true)],
    'S02' => [$i('diagnose', 'task', 'Show where the business makes money today'), $i('design', 'task', 'Turn the choices into a 90-day plan')],
    'S03' => [$i('diagnose', 'task', 'Test demand with real customers'), $i('design', 'task', 'Build the business case and the go or stop points')],
    'S04' => [$i('diagnose', 'task', 'Forecast the final cost and finish date'), $i('diagnose', 'task', 'List the top ten risks, each with an owner'), $i('design', 'task', 'Write the recovery plan')],
    'S05' => [$i('diagnose', 'task', 'Build the timeline of events from the records'), $i('design', 'task', 'Brief the qualified partner on the position')],
    'S06' => [$i('diagnose', 'task', 'Group the spend and find the top 20 items'), $i('design', 'task', 'Plan the talks with the main suppliers')],
    'S07' => [$i('diagnose', 'task', 'Check the quality of the data we need'), $i('design', 'task', 'Run a small test with a clear pass mark'), $i('deploy', 'task', 'Agree who checks what the system decides', true)],
    'S08' => [$i('diagnose', 'task', 'Rank the equipment by what a stop would cost'), $i('design', 'task', 'Plan the care for the most important items')],
    'S09' => [$i('diagnose', 'task', 'Check what a funder will ask for'), $i('design', 'task', 'Build the funding pack and the numbers')],
    'S10' => [$i('diagnose', 'task', 'List the roles that matter most and who can fill them'), $i('design', 'task', 'Agree the new roles and the order of change')],
    'S11' => [$i('diagnose', 'task', 'List the contracts and the countries involved'), $i('design', 'task', 'Brief the qualified partner on the questions')],
];
