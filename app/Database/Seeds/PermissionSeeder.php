<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');

        $permissions = [
            // Dashboard
            ['name' => 'View Dashboard', 'slug' => 'dashboard.view', 'module' => 'dashboard', 'description' => 'Access the main dashboard'],
            // Contacts
            ['name' => 'View Contacts', 'slug' => 'contacts.view', 'module' => 'contacts', 'description' => 'View contact list and details'],
            ['name' => 'Create Contacts', 'slug' => 'contacts.create', 'module' => 'contacts', 'description' => 'Create new contacts'],
            ['name' => 'Edit Contacts', 'slug' => 'contacts.edit', 'module' => 'contacts', 'description' => 'Edit existing contacts'],
            ['name' => 'Delete Contacts', 'slug' => 'contacts.delete', 'module' => 'contacts', 'description' => 'Delete contacts'],
            ['name' => 'Import Contacts', 'slug' => 'contacts.import', 'module' => 'contacts', 'description' => 'Import contacts from CSV/Excel'],
            ['name' => 'Export Contacts', 'slug' => 'contacts.export', 'module' => 'contacts', 'description' => 'Export contacts'],
            // Campaigns
            ['name' => 'View Campaigns', 'slug' => 'campaigns.view', 'module' => 'campaigns', 'description' => 'View campaigns'],
            ['name' => 'Create Campaigns', 'slug' => 'campaigns.create', 'module' => 'campaigns', 'description' => 'Create new campaigns'],
            ['name' => 'Edit Campaigns', 'slug' => 'campaigns.edit', 'module' => 'campaigns', 'description' => 'Edit campaigns'],
            ['name' => 'Delete Campaigns', 'slug' => 'campaigns.delete', 'module' => 'campaigns', 'description' => 'Delete campaigns'],
            ['name' => 'Start Campaigns', 'slug' => 'campaigns.start', 'module' => 'campaigns', 'description' => 'Start, pause, or cancel campaigns'],
            // Emails
            ['name' => 'View Emails', 'slug' => 'emails.view', 'module' => 'emails', 'description' => 'Access Email Manager (builder, drips, verifier, campaigns, senders)'],
            ['name' => 'Send Emails', 'slug' => 'emails.send', 'module' => 'emails', 'description' => 'Manage and send email builder/drips/HTML campaigns'],
            ['name' => 'Delete Emails', 'slug' => 'emails.delete', 'module' => 'emails', 'description' => 'Delete email templates, drips, campaigns and senders'],
            // AI
            ['name' => 'Use AI Copilot', 'slug' => 'ai.use', 'module' => 'ai', 'description' => 'Use the AI Copilot assistant'],
            // Templates
            ['name' => 'View Templates', 'slug' => 'templates.view', 'module' => 'templates', 'description' => 'View message templates'],
            ['name' => 'Create Templates', 'slug' => 'templates.create', 'module' => 'templates', 'description' => 'Create templates'],
            ['name' => 'Edit Templates', 'slug' => 'templates.edit', 'module' => 'templates', 'description' => 'Edit templates'],
            ['name' => 'Delete Templates', 'slug' => 'templates.delete', 'module' => 'templates', 'description' => 'Delete templates'],
            ['name' => 'Sync Templates', 'slug' => 'templates.sync', 'module' => 'templates', 'description' => 'Sync templates from External'],
            // Chat
            ['name' => 'View Chat', 'slug' => 'chat.view', 'module' => 'chat', 'description' => 'Access inbox and conversations'],
            ['name' => 'Send Messages', 'slug' => 'chat.send', 'module' => 'chat', 'description' => 'Send chat messages'],
            ['name' => 'Assign Conversations', 'slug' => 'chat.assign', 'module' => 'chat', 'description' => 'Assign conversations to agents'],
            ['name' => 'Close Conversations', 'slug' => 'chat.close', 'module' => 'chat', 'description' => 'Close conversations'],
            // Automations
            ['name' => 'View Automations', 'slug' => 'automations.view', 'module' => 'automations', 'description' => 'View automations'],
            ['name' => 'Create Automations', 'slug' => 'automations.create', 'module' => 'automations', 'description' => 'Create automations'],
            ['name' => 'Edit Automations', 'slug' => 'automations.edit', 'module' => 'automations', 'description' => 'Edit automations'],
            ['name' => 'Delete Automations', 'slug' => 'automations.delete', 'module' => 'automations', 'description' => 'Delete automations'],
            // Sequences (multi-step drips)
            ['name' => 'View Sequences', 'slug' => 'sequences.view', 'module' => 'sequences', 'description' => 'View message sequences'],
            ['name' => 'Create Sequences', 'slug' => 'sequences.create', 'module' => 'sequences', 'description' => 'Create message sequences'],
            ['name' => 'Edit Sequences', 'slug' => 'sequences.edit', 'module' => 'sequences', 'description' => 'Edit sequences and enroll contacts'],
            ['name' => 'Delete Sequences', 'slug' => 'sequences.delete', 'module' => 'sequences', 'description' => 'Delete message sequences'],
            // Keywords
            ['name' => 'View Keywords', 'slug' => 'keywords.view', 'module' => 'keywords', 'description' => 'View keyword replies'],
            ['name' => 'Create Keywords', 'slug' => 'keywords.create', 'module' => 'keywords', 'description' => 'Create keyword replies'],
            ['name' => 'Edit Keywords', 'slug' => 'keywords.edit', 'module' => 'keywords', 'description' => 'Edit keyword replies'],
            ['name' => 'Delete Keywords', 'slug' => 'keywords.delete', 'module' => 'keywords', 'description' => 'Delete keyword replies'],
            // Reports / Analytics
            ['name' => 'View Reports', 'slug' => 'reports.view', 'module' => 'reports', 'description' => 'View reports and analytics'],
            ['name' => 'Export Reports', 'slug' => 'reports.export', 'module' => 'reports', 'description' => 'Export reports'],
            // Guides
            ['name' => 'View Guides', 'slug' => 'guide.view', 'module' => 'guide', 'description' => 'View setup and product guides'],
            // Settings
            ['name' => 'View Settings', 'slug' => 'settings.view', 'module' => 'settings', 'description' => 'View application settings'],
            ['name' => 'Edit Settings', 'slug' => 'settings.edit', 'module' => 'settings', 'description' => 'Update application settings'],
            // Users
            ['name' => 'View Users', 'slug' => 'users.view', 'module' => 'users', 'description' => 'View users'],
            ['name' => 'Create Users', 'slug' => 'users.create', 'module' => 'users', 'description' => 'Create users'],
            ['name' => 'Edit Users', 'slug' => 'users.edit', 'module' => 'users', 'description' => 'Edit users'],
            ['name' => 'Delete Users', 'slug' => 'users.delete', 'module' => 'users', 'description' => 'Delete users'],
            // Roles
            ['name' => 'View Roles', 'slug' => 'roles.view', 'module' => 'roles', 'description' => 'View roles and permissions'],
            ['name' => 'Create Roles', 'slug' => 'roles.create', 'module' => 'roles', 'description' => 'Create roles'],
            ['name' => 'Edit Roles', 'slug' => 'roles.edit', 'module' => 'roles', 'description' => 'Edit roles and assign permissions'],
            ['name' => 'Delete Roles', 'slug' => 'roles.delete', 'module' => 'roles', 'description' => 'Delete roles'],
            // Queue
            ['name' => 'View Queue', 'slug' => 'queue.view', 'module' => 'queue', 'description' => 'View message queue'],
            ['name' => 'Manage Queue', 'slug' => 'queue.manage', 'module' => 'queue', 'description' => 'Retry, cancel, or clear queue items'],
            // Social scheduler
            ['name' => 'View Social', 'slug' => 'social.view', 'module' => 'social', 'description' => 'View the social calendar and media library'],
            ['name' => 'Create Social Posts', 'slug' => 'social.create', 'module' => 'social', 'description' => 'Add Drive folders, schedule, reschedule and cancel social posts'],
            ['name' => 'Approve Social Posts', 'slug' => 'social.approve', 'module' => 'social', 'description' => 'Approve or reject social posts waiting for approval'],
            ['name' => 'View Tasks', 'slug' => 'tasks.view', 'module' => 'tasks', 'description' => 'View follow-up tasks'],
            ['name' => 'Manage Tasks', 'slug' => 'tasks.manage', 'module' => 'tasks', 'description' => 'Add, edit, complete and delete follow-up tasks'],
            ['name' => 'View Pipeline', 'slug' => 'pipeline.view', 'module' => 'pipeline', 'description' => 'View the sales pipeline'],
            ['name' => 'Manage Pipeline', 'slug' => 'pipeline.manage', 'module' => 'pipeline', 'description' => 'Add, edit, move and delete deals'],
            ['name' => 'Manage Social Accounts', 'slug' => 'social.accounts', 'module' => 'social', 'description' => 'Connect and disconnect Facebook and Instagram accounts'],
            // Ads
            ['name' => 'View Ads', 'slug' => 'ads.view', 'module' => 'ads', 'description' => 'View ad campaigns and their results'],
            ['name' => 'Create Ads', 'slug' => 'ads.create', 'module' => 'ads', 'description' => 'Create and edit ad campaign drafts with AI'],
            ['name' => 'Launch Ads', 'slug' => 'ads.activate', 'module' => 'ads', 'description' => 'Launch, pause and end ad campaigns (spends real money)'],
            ['name' => 'Manage Ad Settings', 'slug' => 'ads.accounts', 'module' => 'ads', 'description' => 'Connect ad accounts and set the maximum daily ad budget'],
            ['name' => 'Manage Ad Audiences', 'slug' => 'ads.audiences', 'module' => 'ads', 'description' => 'Create, edit and archive saved ad audiences'],
            ['name' => 'Approve Ads', 'slug' => 'ads.approve', 'module' => 'ads', 'description' => 'Approve or reject ad campaigns sent for approval'],
            ['name' => 'Manage Ad Rules', 'slug' => 'ads.rules', 'module' => 'ads', 'description' => 'Create, pause and delete ad alert rules'],
            ['name' => 'Export Ad Reports', 'slug' => 'ads.export', 'module' => 'ads', 'description' => 'Download ad reports as CSV, Excel or PDF'],
        ];

        $rows = [];
        foreach ($permissions as $permission) {
            $exists = $this->db->table('permissions')->where('slug', $permission['slug'])->countAllResults();
            if ($exists > 0) {
                continue;
            }
            $rows[] = array_merge($permission, [
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if ($rows !== []) {
            $this->db->table('permissions')->insertBatch($rows);
        }

        $allPermissions = $this->db->table('permissions')->get()->getResultArray();
        $permissionIds  = array_column($allPermissions, 'id', 'slug');

        $roles = $this->db->table('roles')->get()->getResultArray();
        $roleIds = array_column($roles, 'id', 'slug');

        $managerSlugs = [
            'dashboard.view',
            'contacts.view', 'contacts.create', 'contacts.edit', 'contacts.delete', 'contacts.import', 'contacts.export',
            'campaigns.view', 'campaigns.create', 'campaigns.edit', 'campaigns.delete', 'campaigns.start',
            'emails.view', 'emails.send', 'emails.delete',
            'ai.use',
            'templates.view', 'templates.create', 'templates.edit', 'templates.delete', 'templates.sync',
            'chat.view', 'chat.send', 'chat.assign', 'chat.close',
            'automations.view', 'automations.create', 'automations.edit', 'automations.delete',
            'sequences.view', 'sequences.create', 'sequences.edit', 'sequences.delete',
            'keywords.view', 'keywords.create', 'keywords.edit', 'keywords.delete',
            'reports.view', 'reports.export',
            'guide.view',
            'settings.view',
            'queue.view', 'queue.manage',
            'social.view', 'social.create',
            'tasks.view', 'tasks.manage',
            'pipeline.view', 'pipeline.manage',
            'ads.view', 'ads.create',
        ];

        $agentSlugs = [
            'dashboard.view',
            'contacts.view',
            'campaigns.view',
            'emails.view',
            'chat.view', 'chat.send', 'chat.close',
            'templates.view',
            'automations.view',
            'sequences.view',
            'keywords.view',
            'reports.view',
            'guide.view',
            'social.view',
        ];

        // Only re-sync built-in roles. Custom roles keep their existing grants.
        $systemRoleSlugs = ['super-admin', 'admin', 'manager', 'agent'];
        $systemRoleIds   = [];
        foreach ($systemRoleSlugs as $roleSlug) {
            if (isset($roleIds[$roleSlug])) {
                $systemRoleIds[] = (int) $roleIds[$roleSlug];
            }
        }

        $matrix = [
            'super-admin' => array_keys($permissionIds),
            'admin'       => array_keys($permissionIds),
            'manager'     => $managerSlugs,
            'agent'       => $agentSlugs,
        ];

        $assignments = [];
        foreach ($matrix as $roleSlug => $slugs) {
            if (! isset($roleIds[$roleSlug])) {
                continue;
            }
            $roleId = (int) $roleIds[$roleSlug];
            foreach ($slugs as $slug) {
                if (! isset($permissionIds[$slug])) {
                    continue;
                }
                $assignments[] = [
                    'role_id'       => $roleId,
                    'permission_id' => $permissionIds[$slug],
                ];
            }
        }

        if ($systemRoleIds !== [] && $assignments !== []) {
            $this->db->table('role_permissions')->whereIn('role_id', $systemRoleIds)->delete();
            $this->db->table('role_permissions')->insertBatch($assignments);
        }
    }
}
