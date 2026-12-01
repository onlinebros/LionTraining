<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Company owners
    |--------------------------------------------------------------------------
    |
    | The top position (Quantum 3 Solution) collects its own lines and all
    | breakage; after the launch special is paid out of it, the rest is split
    | among these owners by share, as earnings on their own accounts. Decided
    | by the owners 2026-10-27. The operations reserve is never split.
    |
    | Also who can be picked as the person owed for an operating expense.
    |
    */

    'owners' => [
        ['email' => 'john@allinmotive.com',          'share' => 0.225],
        ['email' => 'michaelstern333@gmail.com',     'share' => 0.225],
        ['email' => 'chuckhansonpro@gmail.com',      'share' => 0.225],
        ['email' => 'larrynapier888@gmail.com',      'share' => 0.225],
        ['email' => 'thomasgallagher66@icloud.com',  'share' => 0.10],
    ],

    'expense_categories' => [
        'Software and hosting', 'Legal and accounting', 'Marketing', 'Travel',
        'Payment and bank fees', 'Equipment', 'Contractors', 'Other',
    ],

];
