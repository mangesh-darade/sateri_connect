<?php
// Builds $navGroups for the sidebar (main layout). Needs $navCan and $inboxBadge.
$navGroups = [];

if (function_exists('can') && can('dashboard.view')) {
    $navGroups[] = [
        'title' => '',
        'items' => [[
            'label' => 'Dashboard',
            'icon' => 'layout-dashboard',
            'url' => site_url('dashboard'),
            'match' => ['dashboard'],
        ]],
    ];
}

// Inbox (External-like IA — first after dashboard)
$inboxItems = [];
if (function_exists('can') && can('chat.view')) {
    $settingsSvc = function_exists('service') ? service('settingsService') : null;
    $pageMsg = function_exists('service') ? service('pageMessaging') : null;
    $igReady = $settingsSvc && $pageMsg && $settingsSvc->isInstagramInboxEnabled() && $pageMsg->isConfigured();
    $fbReady = $settingsSvc && $pageMsg && $settingsSvc->isMessengerInboxEnabled() && $pageMsg->isConfigured();
    $teamChildren = [
        [
            'label' => 'WhatsApp',
            'icon' => 'message-circle',
            'url' => site_url('chat?channel=whatsapp'),
            'match' => ['chat'],
            'channel' => 'whatsapp',
        ],
    ];
    // Email (right under WhatsApp) shows when email is on: a provider is set up or replies are received
    $emailReady = $settingsSvc && ($settingsSvc->isEmailConfigured() || (new \App\Libraries\SesInboundService($settingsSvc))->domain() !== '');
    if ($emailReady) {
        $teamChildren[] = [
            'label' => 'Email',
            'icon' => 'mail',
            'url' => site_url('chat?channel=email'),
            'match' => ['chat'],
            'channel' => 'email',
        ];
    }
    // Messenger and Instagram show only when they are set up
    if ($fbReady) {
        $teamChildren[] = [
            'label' => 'Messenger',
            'icon' => 'send',
            'url' => site_url('chat?channel=messenger'),
            'match' => ['chat'],
            'channel' => 'messenger',
        ];
    }
    if ($igReady) {
        $teamChildren[] = [
            'label' => 'Instagram',
            'icon' => 'instagram',
            'url' => site_url('chat?channel=instagram'),
            'match' => ['chat'],
            'channel' => 'instagram',
        ];
    }
    $inboxItems[] = [
        'label' => 'Team Inbox',
        'icon' => 'message-circle',
        'url' => site_url('chat?channel=whatsapp'),
        'match' => ['chat'],
        'badge' => $inboxBadge,
        'children' => $teamChildren,
    ];
    $inboxItems[] = [
        'label' => 'Quick Replies',
        'icon' => 'zap',
        'url' => site_url('quick-replies'),
        'match' => ['quick-replies'],
    ];
}
if ($inboxItems !== []) {
    $navGroups[] = ['title' => 'Inbox', 'items' => $inboxItems];
}

$dataItems = [];
if (function_exists('can') && can('contacts.view')) {
    $dataItems[] = [
        'label' => 'Contacts',
        'icon' => 'users',
        'url' => site_url('contacts'),
        'match' => ['contacts', 'customer-groups', 'attributes', 'smart-forms'],
        'children' => [
            ['label' => 'All Contacts', 'icon' => 'users', 'url' => site_url('contacts'), 'match' => ['contacts']],
            ['label' => 'Customer Groups', 'icon' => 'tags', 'url' => site_url('customer-groups'), 'match' => ['customer-groups']],
            ['label' => 'Attributes', 'icon' => 'list-plus', 'url' => site_url('attributes'), 'match' => ['attributes']],
            ['label' => 'Smart Forms', 'icon' => 'clipboard-list', 'url' => site_url('smart-forms'), 'match' => ['smart-forms']],
        ],
    ];
}
if ($dataItems !== []) {
    $navGroups[] = ['title' => 'Data', 'items' => $dataItems];
}

$marketingItems = [];
if (function_exists('can') && can('campaigns.view')) {
    $marketingItems[] = [
        'label' => 'Broadcasts',
        'icon' => 'megaphone',
        'url' => site_url('campaigns'),
        'match' => ['campaigns'],
    ];
}
$emailQuery = ['channel' => ['email']];
$marketingItems[] = [
    'label' => 'Email Manager',
    'icon' => 'mail',
    'url' => site_url('email-manager'),
    'match' => ['email-manager', 'emails'],
    'children' => [
        ['label' => 'Email Manager', 'icon' => 'mail-open', 'url' => site_url('email-manager'), 'match' => ['email-manager'], 'perm' => 'emails.view'],
        ['label' => 'Email Templates', 'icon' => 'mail', 'url' => site_url('templates?channel=email'), 'match' => ['templates'], 'query' => $emailQuery, 'perm' => 'templates.view'],
        ['label' => 'Email Workflows (Auto Drips)', 'icon' => 'workflow', 'url' => site_url('automations?channel=email'), 'match' => ['automations'], 'query' => ['channel' => ['email', 'drips']], 'perm' => 'automations.view'],
        ['label' => 'Email Settings', 'icon' => 'mail', 'url' => site_url('settings/email'), 'match' => ['settings/email'], 'perm' => 'settings.view'],
    ],
];
$marketingItems[] = [
    'label' => 'Template Library',
    'icon' => 'sparkles',
    'url' => site_url('templates'),
    'match' => ['templates'],
    'not_query' => $emailQuery,
    'perm' => 'templates.view',
];
if ($marketingItems !== []) {
    $navGroups[] = ['title' => 'Marketing', 'items' => $marketingItems];
}

$automationItems = [];
if (function_exists('can') && can('automations.view')) {
    $automationItems[] = [
        'label' => 'Workflows',
        'icon' => 'bot',
        'url' => site_url('automations'),
        'match' => ['automations'],
        'not_query' => ['channel' => ['email', 'drips']],
    ];
}
if (function_exists('can') && can('sequences.view')) {
    $automationItems[] = [
        'label' => 'Sequences',
        'icon' => 'list-ordered',
        'url' => site_url('sequences'),
        'match' => ['sequences'],
    ];
}
if (function_exists('can') && can('pipeline.view')) {
    $automationItems[] = [
        'label' => 'Pipeline',
        'icon' => 'kanban',
        'url' => site_url('pipeline'),
        'match' => ['pipeline'],
    ];
}
if (function_exists('can') && can('tasks.view')) {
    $automationItems[] = [
        'label' => 'Tasks',
        'icon' => 'list-checks',
        'url' => site_url('tasks'),
        'match' => ['tasks'],
    ];
}
if (function_exists('can') && can('keywords.view')) {
    $automationItems[] = [
        'label' => 'Keywords',
        'icon' => 'key-round',
        'url' => site_url('keywords'),
        'match' => ['keywords'],
    ];
}
if (function_exists('can') && can('queue.view')) {
    $automationItems[] = [
        'label' => 'Queue',
        'icon' => 'clock-3',
        'url' => site_url('queue'),
        'match' => ['queue'],
    ];
}
if ($automationItems !== []) {
    $navGroups[] = ['title' => 'Automation', 'items' => $automationItems];
}

// Social scheduler: calendar, media library (Google Drive) and connected accounts.
$socialItems = [[
    'label'    => 'Social Scheduler',
    'icon'     => 'calendar-days',
    'url'      => site_url('social'),
    'match'    => ['=social', 'social/library', 'social/accounts', 'social/planner'],
    'children' => [
        ['label' => 'Calendar', 'icon' => 'calendar', 'url' => site_url('social'), 'match' => ['=social'], 'perm' => 'social.view'],
        ['label' => 'AI Content Planner', 'icon' => 'wand-sparkles', 'url' => site_url('social/planner'), 'match' => ['social/planner'], 'perm' => 'social.view'],
        ['label' => 'Media Library', 'icon' => 'folder-open', 'url' => site_url('social/library'), 'match' => ['social/library'], 'perm' => 'social.view'],
    ],
]];
$navGroups[] = ['title' => 'Social', 'items' => $socialItems];

// Ads: campaigns, the guided wizard and the budget limit.
if (function_exists('can') && can('ads.view')) {
    $navGroups[] = ['title' => 'Ads', 'items' => [[
        'label'    => 'Ads',
        'icon'     => 'megaphone',
        'url'      => site_url('ads'),
        'match'    => ['=ads', 'ads/new', 'ads/settings', 'ads/audiences', 'ads/lead-cost', 'ads/builder', 'ads/reports', 'ads/rules', 'ads/tracking'],
        'children' => [
            ['label' => 'Campaigns', 'icon' => 'list', 'url' => site_url('ads'), 'match' => ['=ads'], 'perm' => 'ads.view'],
            ['label' => 'New campaign', 'icon' => 'wand-sparkles', 'url' => site_url('ads/new'), 'match' => ['ads/new'], 'perm' => 'ads.create'],
            ['label' => 'Audiences', 'icon' => 'users-round', 'url' => site_url('ads/audiences'), 'match' => ['ads/audiences'], 'perm' => 'ads.view'],
            ['label' => 'Lead cost', 'icon' => 'chart-line', 'url' => site_url('ads/lead-cost'), 'match' => ['ads/lead-cost'], 'perm' => 'ads.view'],
            ['label' => 'Reports', 'icon' => 'chart-column', 'url' => site_url('ads/reports'), 'match' => ['ads/reports'], 'perm' => 'ads.view'],
            ['label' => 'Rules', 'icon' => 'bell-ring', 'url' => site_url('ads/rules'), 'match' => ['ads/rules'], 'perm' => 'ads.view'],
            ['label' => 'Tracking', 'icon' => 'activity', 'url' => site_url('ads/tracking'), 'match' => ['ads/tracking'], 'perm' => 'ads.accounts'],
            ['label' => 'Ad settings', 'icon' => 'settings-2', 'url' => site_url('ads/settings'), 'match' => ['ads/settings'], 'perm' => 'ads.accounts'],
        ],
    ]]];
}

// Analytics: the overview page with the WhatsApp and Email tabs.
if (function_exists('can') && can('reports.view')) {
    $navGroups[] = ['title' => 'Analytics', 'items' => [[
        'label' => 'Analytics',
        'icon' => 'bar-chart-3',
        'url' => site_url('analytics'),
        'match' => ['analytics'],
    ]]];
}

// Reports: one page per report.
$reportItems = [];
if (function_exists('can') && can('reports.view')) {
    $reportItems[] = [
        'label' => 'Reports',
        'icon' => 'file-bar-chart',
        'url' => site_url('reports/transactions'),
        'match' => ['reports'],
        'children' => [
            ['label' => 'Transaction Report', 'icon' => 'receipt', 'url' => site_url('reports/transactions'), 'match' => ['reports/transactions'], 'perm' => 'reports.view'],
            ['label' => 'Campaign Report', 'icon' => 'megaphone', 'url' => site_url('reports/campaigns'), 'match' => ['reports/campaigns'], 'perm' => 'reports.view'],
            ['label' => 'WhatsApp Template Report', 'icon' => 'message-square-text', 'url' => site_url('reports/templates'), 'match' => ['reports/templates'], 'perm' => 'reports.view'],
            ['label' => 'Agent Performance', 'icon' => 'users', 'url' => site_url('reports/agents'), 'match' => ['reports/agents'], 'perm' => 'reports.view'],
            ['label' => 'Cart Reminders Report', 'icon' => 'shopping-cart', 'url' => site_url('reports/cart-reminders'), 'match' => ['reports/cart-reminders'], 'perm' => 'reports.view'],
            ['label' => 'CTWA Ads Report', 'icon' => 'megaphone', 'url' => site_url('reports/ctwa'), 'match' => ['reports/ctwa'], 'perm' => 'reports.view'],
            ['label' => 'Email Report', 'icon' => 'mail', 'url' => site_url('reports/email'), 'match' => ['reports/email'], 'perm' => 'reports.view'],
        ],
    ];
}
if ($reportItems !== []) {
    $navGroups[] = ['title' => 'Reports', 'items' => $reportItems];
}

$systemItems = [];
if (function_exists('can') && can('users.view')) {
    $systemItems[] = ['label' => 'Users', 'icon' => 'users', 'url' => site_url('users'), 'match' => ['users']];
}
if (function_exists('can') && can('roles.view')) {
    $systemItems[] = ['label' => 'Roles', 'icon' => 'shield', 'url' => site_url('roles'), 'match' => ['roles']];
}
if ($systemItems !== []) {
    $navGroups[] = ['title' => 'System', 'items' => $systemItems];
}

// Hide items/children the user cannot open (must match each controller's requirePermission); drop empty parents/groups.
foreach ($navGroups as $gi => $group) {
    $visibleItems = [];
    foreach ($group['items'] as $item) {
        if (! $navCan($item)) {
            continue;
        }
        if (isset($item['children'])) {
            $item['children'] = array_values(array_filter($item['children'], $navCan));
            if ($item['children'] === []) {
                continue;
            }
            if (! isset($item['perm'])) {
                $item['url'] = $item['children'][0]['url'];
            }
        }
        $visibleItems[] = $item;
    }
    if ($visibleItems === []) {
        unset($navGroups[$gi]);
        continue;
    }
    $navGroups[$gi]['items'] = $visibleItems;
}
