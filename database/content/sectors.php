<?php

use Illuminate\Support\Str;

$s = fn (string $name, string $summary, array $signs, array $services, array $extra = []): array => ['slug' => Str::slug(explode(',', $name)[0]), 'name' => $name, 'summary' => $summary, 'content' => ['signs' => $signs, 'services' => $services] + $extra];

return [
    $s('Construction', 'For developers, contractors and property owners. Keep cost, time and claims under control while there is still time to act.',
        ['Money is leaving faster than the work is moving', 'Variations are agreed on site and argued about later', 'Payment arrives long after the cost', 'Delays have no agreed cause'],
        ['S04', 'S01', 'S05', 'S06', 'S09'],
        ['full' => true,
            'stages' => [
                ['title' => 'Before you start', 'text' => 'Test the estimate, the contract price and the cash you will need.', 'services' => ['S01', 'S09']],
                ['title' => 'While you build', 'text' => 'See the likely final cost and date early, and price every change.', 'services' => ['S04', 'S06']],
                ['title' => 'When there is a dispute', 'text' => 'Know how strong your records are before you spend on a fight.', 'services' => ['S05']],
                ['title' => 'After handover', 'text' => 'Compare the result with the plan, and use it on the next project.', 'services' => ['S04', 'S08']],
            ],
            'asks' => ['What was the approved budget, and what has been spent?', 'How much of the work is really finished?', 'Which changes are agreed but not yet priced?', 'Who owns each of the biggest risks?', 'What would the finish date be if nothing changed?'],
        ]),
    $s('Manufacturing', 'For factories and processors. Protect margin when materials, energy and demand keep moving.', ['Material costs change faster than your prices', 'Some products sell well but earn little', 'Breakdowns stop the line', 'Waste is accepted as normal'], ['S01', 'S08', 'S06', 'S03']),
    $s('Mining and quarrying', 'For mines, quarries and the businesses that serve them. Put money where it returns most, and deliver projects that hold.', ['Projects compete for the same budget', 'Contractor cost is hard to control', 'Equipment downtime is expensive', 'Price swings change the plan'], ['S04', 'S08', 'S06', 'S02']),
    $s('Energy, gas and water', 'For energy, water and utility providers. Keep essential services running while you upgrade them.', ['Old equipment must last longer', 'Large projects run late', 'Repairs are mostly emergencies', 'Costs rise faster than tariffs'], ['S08', 'S04', 'S06', 'S09']),
    $s('Agriculture, forestry and fishing', 'For farms, processors and growers. Earn more from what you already produce, and be ready when funding is needed.', ['Prices are set by the buyer', 'Cash comes once or twice a year', 'You want to process or export', 'Input costs keep climbing'], ['S09', 'S01', 'S02', 'S06']),
    $s('Trade, hospitality and accommodation', 'For shops, wholesalers, restaurants and hotels. Turn busy days into real profit.', ['Discounts are needed to move stock', 'Busy months do not show in the bank', 'Staff cost is hard to match to demand', 'You do not know which items earn most'], ['S01', 'S06', 'S10', 'S07']),
    $s('Transport, storage and communication', 'For transport, warehouse and telecoms operators. Move more, waste less and price each job properly.', ['Some routes or contracts lose money', 'Vehicles stand still too often', 'Fuel and tolls are hard to recover', 'Planning is done by phone and memory'], ['S01', 'S07', 'S08', 'S06']),
    $s('Finance, property and business services', 'For financial, property and professional firms. Grow without adding cost at the same speed.', ['Your best people do routine work', 'Fees are agreed case by case', 'Growth depends on a few people', 'Clients ask for more at the same price'], ['S10', 'S07', 'S01', 'S02']),
    $s('Community, health and education services', 'For schools, health and social organisations. Do more good with the money you have, and show funders the result.', ['Income depends on a few funders', 'Reports take time away from people', 'Demand grows but budgets do not', 'Projects end before the benefit is proved'], ['S09', 'S10', 'S07', 'S04']),
    // The tenth group in the national classification is a leftover category, so it has no public page.
    $s('Other activities', 'Activities that are not classified elsewhere.', [], [], ['hidden' => true]),
];
