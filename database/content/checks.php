<?php

/*
 * Starting questions and points. They are drafts: a specialist approves the scoring in HQ before visitors can use it.
 * Points run from 0 (big gap) to 100 (no gap).
 */
$choice = fn (string $id, string $area, string $text, array $options, array $more = []): array => ['id' => $id, 'type' => 'choice', 'area' => $area, 'text' => $text, 'required' => true,
    'options' => array_map(fn (int $n): array => ['id' => chr(97 + $n), 'label' => $options[$n][0], 'points' => $options[$n][1]], array_keys($options)), ...$more];
$bands = fn (string $low, string $middle, string $good): array => [['from' => 0, 'label' => 'Act now', 'text' => $low], ['from' => 40, 'label' => 'Room to improve', 'text' => $middle], ['from' => 70, 'label' => 'In good shape', 'text' => $good]];

return [
    'S01' => [
        'intro' => 'About three minutes. See where price, discounts and cost may be taking money away.',
        'questions' => [
            $choice('raised', 'price', 'When did you last raise your prices?', [['In the last 12 months', 100], ['One to two years ago', 55], ['More than two years ago', 15], ['I am not sure', 20]]),
            $choice('discount', 'price', 'Who can give a customer a discount?', [['Anyone who sells', 10], ['A manager decides each time', 50], ['We have a clear written limit', 100]]),
            $choice('basis', 'value', 'How do you usually set a price?', [['We add a markup to our cost', 35], ['We follow competitors', 45], ['We start from what it is worth to the customer', 100], ['We use what we have always charged', 10]]),
            $choice('known', 'cost', 'Do you know the profit on each product or customer?', [['Yes, for all of them', 100], ['For most of them', 65], ['Only for the whole business', 25], ['No', 5]]),
            $choice('biggest', 'risk', 'How much of your sales comes from your biggest customer?', [['Less than 10%', 100], ['10% to 25%', 70], ['25% to 50%', 35], ['More than half', 10]]),
            $choice('agreement', 'risk', 'Is there a signed agreement with that customer?', [['Yes, for more than a year', 80], ['Yes, but it ends within a year', 45], ['No', 10]], ['showIf' => ['question' => 'biggest', 'options' => ['c', 'd']]]),
            $choice('variations', 'price', 'Do you price changes before you do the work?', [['Always', 100], ['Sometimes', 40], ['We sort it out afterwards', 5]], ['sectors' => ['construction']]),
            $choice('double', 'scale', 'If your sales doubled, what would happen to your profit?', [['It would more than double', 100], ['It would about double', 70], ['It would grow more slowly', 35], ['I do not know', 20]]),
            ['id' => 'margin', 'type' => 'slider', 'area' => 'cost', 'text' => 'What is your operating profit, as a share of sales?', 'help' => 'Profit before interest and tax. A good guess is fine.', 'required' => false, 'min' => 0, 'max' => 40, 'unit' => '%', 'bands' => [['from' => 0, 'points' => 10], ['from' => 5, 'points' => 35], ['from' => 10, 'points' => 65], ['from' => 15, 'points' => 90]]],
            ['id' => 'sales', 'type' => 'money', 'area' => '', 'text' => 'What are your yearly sales?', 'help' => 'We use this only to show a rand estimate. You can skip it.', 'required' => false, 'min' => 0, 'max' => 100000000000],
        ],
        'areas' => [
            'price' => ['weight' => 30, 'gap' => 'Your prices or discounts may be falling behind your costs.', 'action' => 'List your ten biggest customers, what each one pays and when that price last changed. Start with the oldest.'],
            'risk' => ['weight' => 15, 'gap' => 'Losing one customer could hurt you badly.', 'action' => 'Ask your biggest customer for a meeting about next year before they ask you for a lower price.'],
            'value' => ['weight' => 20, 'gap' => 'Your prices may say more about your costs than about what customers gain.', 'action' => 'Ask three good customers what would go wrong if you were not there. Write down what that would cost them.'],
            'cost' => ['weight' => 25, 'gap' => 'You may be busy with work that earns little.', 'action' => 'Take your five biggest products or customers and work out the profit on each one.'],
            'scale' => ['weight' => 10, 'gap' => 'Growing the way you work today may not grow your profit.', 'action' => 'Write down which costs would rise with every new sale, and which would not.'],
        ],
        'bands' => $bands('Several signs point to money leaving the business. Small changes could matter a lot.', 'The basics are there. One or two gaps are probably costing you money.', 'You manage price and profit well. Keep checking, because costs keep moving.'),
        'value' => ['kind' => 'percent', 'base' => 'sales', 'low' => 1, 'high' => 2, 'title' => 'What a 1% to 2% better price could add each year', 'text' => 'This is profit before tax, if you raise your average price by 1% to 2%.', 'assumptions' => ['You sell the same amount.', 'Your costs stay the same.', 'Your yearly sales figure is right.']],
    ],
    'S04' => [
        'intro' => 'About three minutes. See how healthy your project is and what its final cost could be.',
        'questions' => [
            $choice('changes', 'price', 'Are changes priced and approved before the work starts?', [['Always', 100], ['Mostly', 65], ['Sometimes', 30], ['Rarely', 5]]),
            $choice('risks', 'risk', 'Is there a list of the top risks, with a person for each one?', [['Yes, and we review it every month', 100], ['Yes, but it is old', 45], ['No', 5]]),
            $choice('moved', 'risk', 'Has the finish date moved?', [['No', 100], ['Once', 55], ['More than once', 15], ['Nobody is sure of the date', 5]]),
            $choice('cause', 'risk', 'Is the cause of the delay written down and agreed?', [['Yes, by everyone', 90], ['Written, but not agreed', 40], ['No', 5]], ['showIf' => ['question' => 'moved', 'options' => ['b', 'c']]]),
            $choice('compare', 'cost', 'How often do you compare money spent with work finished?', [['Every week or month', 100], ['Only when someone asks', 35], ['We look at money spent only', 15], ['Never', 0]]),
            $choice('finished', 'value', 'Does everyone agree what “finished” means?', [['Yes, in writing', 100], ['We think so', 50], ['No', 10]]),
            $choice('person', 'scale', 'Would the project stop if one person or supplier left?', [['No, we have a back-up', 100], ['It would slow down', 50], ['Yes', 10]]),
            $choice('certificates', 'cost', 'Are payment certificates checked against work on site?', [['Every time', 100], ['Sometimes', 40], ['No', 5]], ['sectors' => ['construction']]),
            ['id' => 'budget', 'type' => 'money', 'area' => '', 'text' => 'What is the approved budget?', 'help' => 'We use the next three numbers only to estimate the final cost. You can skip them.', 'required' => false, 'min' => 0, 'max' => 1000000000000],
            ['id' => 'spent', 'type' => 'slider', 'area' => '', 'text' => 'How much of the budget has been spent?', 'required' => false, 'min' => 0, 'max' => 150, 'unit' => '%'],
            ['id' => 'done', 'type' => 'slider', 'area' => '', 'text' => 'How much of the work is really finished?', 'help' => 'Count finished work only, not work that has started.', 'required' => false, 'min' => 0, 'max' => 100, 'unit' => '%'],
        ],
        'areas' => [
            'price' => ['weight' => 20, 'gap' => 'Changes may be adding cost that nobody has approved.', 'action' => 'List every change agreed by word of mouth. Price them and get a decision on each one.'],
            'risk' => ['weight' => 25, 'gap' => 'Problems may reach you before anyone is ready for them.', 'action' => 'Write down the five things most likely to stop you. Give each one a name and a date.'],
            'value' => ['weight' => 15, 'gap' => 'People may be working towards different endings.', 'action' => 'Write one page that says what must be true on the last day. Ask every party to sign it.'],
            'cost' => ['weight' => 25, 'gap' => 'You may be paying faster than the work is getting done.', 'action' => 'This week, compare three numbers: budget, money spent and work finished.'],
            'scale' => ['weight' => 15, 'gap' => 'The project leans on too few people or suppliers.', 'action' => 'Name a back-up for the one person or supplier you could not do without.'],
        ],
        'bands' => $bands('The project shows several warning signs. Act before the next payment.', 'The project can still finish well. Close the biggest gap first.', 'The project looks well run. Keep checking money against finished work.'),
        'value' => ['kind' => 'project', 'base' => 'budget', 'spent' => 'spent', 'done' => 'done', 'title' => 'The extra cost your numbers point to', 'text' => 'The lower figure assumes the remaining work goes to plan. The higher one assumes it costs as much as the work so far.', 'assumptions' => ['Your three numbers are right.', 'The scope does not change.', 'Nothing is done to correct it.']],
    ],
];
