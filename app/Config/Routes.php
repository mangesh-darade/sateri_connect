<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

$routes->get('/', 'Home::index');

/*
 * --------------------------------------------------------------------
 * Installer (public)
 * --------------------------------------------------------------------
 */
$routes->group('install', static function ($routes) {
    $routes->get('/', 'Install::index');
    $routes->get('requirements', 'Install::requirements');
    $routes->match(['get', 'post'], 'database', 'Install::database');
    $routes->match(['get', 'post'], 'migrate', 'Install::migrate');
    $routes->match(['get', 'post'], 'admin', 'Install::admin');
    $routes->match(['get', 'post'], 'cheerio', 'Install::cheerio');
    $routes->match(['get', 'post'], 'meta', 'Install::cheerio'); // legacy alias
    $routes->match(['get', 'post'], 'finish', 'Install::finish');
});

/*
 * --------------------------------------------------------------------
 * Auth (public, CSRF on POST)
 * --------------------------------------------------------------------
 */
$routes->match(['get', 'post'], 'login', 'Auth::login', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'login/2fa', 'Auth::twoFactor', ['filter' => 'csrf']);
$routes->match(['get', 'post'], 'signup', 'Auth::signup', ['filter' => ['csrf', 'rateLimit:20,600']]);
$routes->get('verify-email/(:segment)', 'Auth::verifyEmail/$1');
$routes->match(['get', 'post'], 'resend-verification', 'Auth::resendVerification', ['filter' => ['csrf', 'rateLimit:20,600']]);
$routes->match(['get', 'post'], 'logout', 'Auth::logout');
$routes->post('elintom/sso', 'ElintOmSso::open', ['filter' => 'rateLimit:10,60']);
$routes->match(['get', 'post'], 'forgot-password', 'Auth::forgotPassword', ['filter' => ['csrf', 'rateLimit:20,600']]);
$routes->match(['get', 'post'], 'reset-password/otp', 'Auth::resetPasswordOtp', ['filter' => ['csrf', 'rateLimit:20,600']]);
$routes->match(['get', 'post'], 'reset-password/(:segment)', 'Auth::resetPassword/$1', ['filter' => 'csrf']);

/*
 * --------------------------------------------------------------------
 * Meta Platform Compliance & Public Legal Pages
 * --------------------------------------------------------------------
 */
$routes->get('privacy-policy', 'Home::privacyPolicy');
$routes->get('terms', 'Home::terms');
$routes->match(['get', 'post'], 'data-deletion', 'Home::dataDeletion');

// Public Email Tracking & Unsubscribe
$routes->get('emails/track/open/(:num)', 'Emails::trackOpen/$1');
$routes->get('emails/track/click/(:num)', 'Emails::trackClick/$1');
$routes->match(['get', 'post'], 'emails/unsubscribe', 'Emails::unsubscribe');

// Amazon SES bounce / complaint notifications via SNS (public, signature-verified)
$routes->post('webhooks/razorpay', 'RazorpayWebhook::receive');
$routes->post('webhooks/mswipe', 'MswipeWebhook::receive');
$routes->get('social/media/(:segment)', 'SocialMedia::show/$1');
$routes->match(['GET', 'HEAD'], 'media/sample/(:segment)', 'Media::sample/$1');
$routes->post('webhooks/automation/(:segment)', 'AutomationWebhook::receive/$1', ['filter' => 'rateLimit:60,60']);
$routes->post('hooks/in/(:segment)', 'AutomationWebhook::receive/$1', ['filter' => 'rateLimit:60,60']);
$routes->match(['GET', 'HEAD'], 'media/public/(:segment)', 'Media::publicFile/$1', ['filter' => 'rateLimit:120,60']);
$routes->match(['GET', 'HEAD'], 'email-image/(:segment)', 'Media::emailImage/$1');
$routes->get('files/(:segment)', 'PublicFiles::show/$1');
$routes->post('webhooks/store/(:segment)', 'StoreWebhook::receive/$1');
$routes->post('webhooks/store/(:segment)/(:segment)', 'StoreWebhook::receive/$1/$2');
$routes->post('webhooks/voice-agent', 'VoiceAgentWebhook::receive');
$routes->post('webhooks/voice-agent/(:segment)', 'VoiceAgentWebhook::receive/$1');
$routes->post('webhooks/ses', 'SesWebhook::receive');
$routes->post('webhooks/ses/(:segment)', 'SesWebhook::receive/$1');

/*
 * --------------------------------------------------------------------
 * Platform super admin (all clients)
 * --------------------------------------------------------------------
 */
$routes->group('platform', ['filter' => 'platformAuth'], static function ($routes) {
    // Scheduler tick while a platform page is open (cart reminders for the admin's clients)
    $routes->post('sync/tick', 'PlatformSync::tick', ['filter' => 'csrf']);
    $routes->get('clients', 'PlatformClients::index');
    $routes->get('clients/all', 'PlatformClients::all');
    $routes->post('clients/refresh-stats', 'PlatformClients::refreshStats', ['filter' => 'csrf']);
    $routes->get('clients/create', 'PlatformClients::create');
    $routes->post('clients', 'PlatformClients::store', ['filter' => 'csrf']);
    $routes->get('meta-tech', 'PlatformClients::metaTech');
    $routes->post('meta-tech', 'PlatformClients::saveMetaTech', ['filter' => 'csrf']);
    $routes->post('meta-tech/test', 'PlatformClients::testMetaTech', ['filter' => 'csrf']);
    $routes->get('meta-tech/client/(:segment)', 'PlatformClients::clientWhatsAppStatus/$1');
    $routes->post('meta-tech/connect', 'PlatformClients::connectEmbeddedSignup', ['filter' => 'csrf']);
    $routes->get('mcp', 'PlatformMcpConnect::index');
    $routes->post('mcp/token', 'PlatformMcpConnect::makeToken', ['filter' => 'csrf']);
    $routes->post('mcp/token/revoke', 'PlatformMcpConnect::revokeToken', ['filter' => 'csrf']);
    $routes->get('mcp/oauth/authorize', 'PlatformOAuth::authorize');
    $routes->post('mcp/oauth/authorize', 'PlatformOAuth::decide', ['filter' => 'csrf']);
    $routes->get('admins', 'PlatformAdmins::index');
    $routes->get('admins/data', 'PlatformAdmins::data');
    $routes->post('admins', 'PlatformAdmins::store', ['filter' => 'csrf']);
    $routes->get('settings', 'PlatformClients::settings');
    $routes->post('settings', 'PlatformClients::saveSettings', ['filter' => 'csrf']);
    $routes->get('bigdaddy', 'PlatformBigDaddy::index');
    $routes->get('bigdaddy/data/(:segment)', 'PlatformBigDaddy::data/$1');
    $routes->get('bigdaddy/tool/(:segment)', 'PlatformBigDaddy::tool/$1');
    $routes->get('bigdaddy/report/(:segment)/(:segment)', 'PlatformBigDaddy::report/$1/$2');
    $routes->post('bigdaddy/website/ga4', 'PlatformBigDaddy::addWebsite', ['filter' => 'csrf']);
    $routes->post('bigdaddy/ga4/property', 'PlatformBigDaddy::useGa4Property', ['filter' => 'csrf']);
    $routes->post('bigdaddy/discover/(:segment)', 'PlatformBigDaddy::useFound/$1', ['filter' => 'csrf']);
    $routes->get('bigdaddy/websites', 'PlatformBigDaddy::websites');
    $routes->post('bigdaddy/websites/add', 'PlatformBigDaddy::websiteAdd', ['filter' => 'csrf']);
    $routes->post('bigdaddy/websites/gsc', 'PlatformBigDaddy::websiteGsc', ['filter' => 'csrf']);
    $routes->post('bigdaddy/websites/gtm', 'PlatformBigDaddy::websiteGtm', ['filter' => 'csrf']);
    $routes->post('bigdaddy/websites/remove', 'PlatformBigDaddy::websiteRemove', ['filter' => 'csrf']);
    $routes->post('bigdaddy/websites/import', 'PlatformBigDaddy::websiteImport', ['filter' => 'csrf']);
    $routes->get('bigdaddy/websites/check/(:segment)', 'PlatformBigDaddy::websiteCheck/$1');
    $routes->get('bigdaddy/client-report', 'PlatformBigDaddy::clientReport');
    $routes->post('bigdaddy/client-report/share', 'PlatformBigDaddy::clientShare', ['filter' => 'csrf']);
    $routes->post('bigdaddy/client-report/alert-email', 'PlatformBigDaddy::alertEmailSave', ['filter' => 'csrf']);
    $routes->post('bigdaddy/client-report/limits', 'PlatformBigDaddy::clientLimitsSave', ['filter' => 'csrf']);
    $routes->get('bigdaddy/clients', 'PlatformBigDaddy::clients');
    $routes->post('bigdaddy/clients/auto', 'PlatformBigDaddy::clientAutoSetup', ['filter' => 'csrf']);
    $routes->get('bigdaddy/clients/numbers/(:segment)', 'PlatformBigDaddy::clientNumbers/$1');
    $routes->post('bigdaddy/clients/add', 'PlatformBigDaddy::clientAdd', ['filter' => 'csrf']);
    $routes->post('bigdaddy/clients/remove', 'PlatformBigDaddy::clientRemove', ['filter' => 'csrf']);
    $routes->post('bigdaddy/clients/switch', 'PlatformBigDaddy::clientSwitch', ['filter' => 'csrf']);
    $routes->get('bigdaddy/(:segment)', 'PlatformBigDaddy::pillar/$1');
    $routes->post('bigdaddy/connection/(:segment)', 'PlatformBigDaddy::save/$1', ['filter' => 'csrf']);
    $routes->post('bigdaddy/connection/(:segment)/test', 'PlatformBigDaddy::test/$1', ['filter' => 'csrf']);
    $routes->get('guide', 'Guide::index');
    $routes->get('guide/(:segment)', 'Guide::show/$1');
    $routes->get('api-usage', 'PlatformApiUsage::index');
    $routes->get('api-usage/data', 'PlatformApiUsage::clientsData');
    $routes->get('api-usage/(:segment)/calls', 'PlatformApiUsage::calls/$1');
    $routes->get('api-usage/(:segment)/export', 'PlatformApiUsage::export/$1');
    $routes->get('api-usage/(:segment)', 'PlatformApiUsage::client/$1');
    $routes->get('schema', 'PlatformSchema::index');
    $routes->post('schema/(:segment)/check', 'PlatformSchema::check/$1', ['filter' => 'csrf']);
    $routes->post('schema/(:segment)/repair', 'PlatformSchema::repair/$1', ['filter' => 'csrf']);
    $routes->get('clients/(:segment)/settings', 'PlatformClients::clientSettings/$1');
    $routes->post('clients/(:segment)/settings/save', 'PlatformClients::clientSettingsAction/$1/save', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/test-smtp', 'PlatformClients::clientSettingsAction/$1/test-smtp', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/test-email', 'PlatformClients::clientSettingsAction/$1/test-email', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/test-cheerio', 'PlatformClients::clientSettingsAction/$1/test-cheerio', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/test-meta', 'PlatformClients::clientSettingsAction/$1/test-meta', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/embedded-signup', 'PlatformClients::clientSettingsAction/$1/embedded-signup', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/test-page-messaging', 'PlatformClients::clientSettingsAction/$1/test-page-messaging', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/fb-login', 'PlatformClients::clientSettingsAction/$1/fb-login', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/fb-accounts', 'PlatformClients::clientSettingsAction/$1/fb-accounts', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/fb-pages', 'PlatformClients::clientSettingsAction/$1/fb-pages', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/fb-connect', 'PlatformClients::clientSettingsAction/$1/fb-connect', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/fb-pages-list', 'PlatformClients::clientSettingsAction/$1/fb-pages-list', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/fb-pages-check', 'PlatformClients::clientSettingsAction/$1/fb-pages-check', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/fb-remove-page', 'PlatformClients::clientSettingsAction/$1/fb-remove-page', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/test-elintom', 'PlatformClients::clientSettingsAction/$1/test-elintom', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/sync-elintom', 'PlatformClients::clientSettingsAction/$1/sync-elintom', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/remove-elintom', 'PlatformClients::clientSettingsAction/$1/remove-elintom', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/test-voice-agent', 'PlatformClients::clientSettingsAction/$1/test-voice-agent', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/test-whatsapp', 'PlatformClients::clientSettingsAction/$1/test-whatsapp', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/setup-webhook', 'PlatformClients::clientSettingsAction/$1/setup-webhook', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/test-ai', 'PlatformClients::clientSettingsAction/$1/test-ai', ['filter' => 'csrf']);
    $routes->get('clients/(:segment)/settings/cart-reminders/data', 'PlatformClients::clientSettingsAction/$1/cart-reminders-data');
    $routes->post('clients/(:segment)/settings/cart-reminders', 'PlatformClients::clientSettingsAction/$1/cart-reminders', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/cart-reminders/(:num)/send', 'PlatformClients::clientSettingsCartSend/$1/$2', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/cart-reminders/rotate', 'PlatformClients::clientSettingsAction/$1/cart-reminders-rotate', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/api-tokens/generate', 'PlatformClients::clientSettingsAction/$1/api-tokens-generate', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/api-tokens/(:num)/delete', 'PlatformClients::clientSettingsDeleteToken/$1/$2', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/settings/api-tokens/(:num)/sync', 'PlatformClients::clientSettingsTokenSync/$1/$2', ['filter' => 'csrf']);
    // AI voice agent (main platform admin): connection, agent script and server settings
    $routes->get('voice-agent', 'PlatformVoiceAgent::index');
    $routes->get('voice-agent/load', 'PlatformVoiceAgent::load');
    $routes->post('voice-agent/connection', 'PlatformVoiceAgent::saveConnection', ['filter' => 'csrf']);
    $routes->post('voice-agent/ping', 'PlatformVoiceAgent::ping', ['filter' => 'csrf']);
    $routes->post('voice-agent/agent', 'PlatformVoiceAgent::saveAgent', ['filter' => 'csrf']);
    $routes->post('voice-agent/settings', 'PlatformVoiceAgent::saveSettings', ['filter' => 'csrf']);
    $routes->post('voice-agent/leads-key', 'PlatformVoiceAgent::generateKey', ['filter' => 'csrf']);
    $routes->post('voice-agent/client-account', 'PlatformVoiceAgent::createAccount', ['filter' => 'csrf']);
    $routes->post('voice-agent/sip-setup', 'PlatformVoiceAgent::sipSetup', ['filter' => 'csrf']);
    $routes->post('voice-agent/test-webhook', 'PlatformVoiceAgent::testWebhook', ['filter' => 'csrf']);
    $routes->get('payments', 'PlatformPayments::index');
    $routes->post('payments', 'PlatformPayments::save', ['filter' => 'csrf']);
    $routes->post('payments/test', 'PlatformPayments::test', ['filter' => 'csrf']);
    $routes->post('payments/mswipe', 'PlatformPayments::saveMswipe', ['filter' => 'csrf']);
    $routes->post('payments/mswipe/test', 'PlatformPayments::testMswipe', ['filter' => 'csrf']);
    $routes->get('wallet-report', 'PlatformWallet::report');
    $routes->get('wallet-report/csv', 'PlatformWallet::reportCsv');
    $routes->get('wallet-report/transactions', 'PlatformWallet::reportTransactions');
    $routes->get('wallet-report/clients', 'PlatformWallet::reportClients');
    $routes->get('wa-rates/data', 'PlatformWallet::ratesData');
    $routes->get('wa-rates/locks', 'PlatformWallet::currencyLocks');
    $routes->get('wa-rates', 'PlatformWallet::rates');
    $routes->post('wa-rates', 'PlatformWallet::saveRate', ['filter' => 'csrf']);
    $routes->post('wa-rates/import', 'PlatformWallet::importRates', ['filter' => 'csrf']);
    $routes->post('wa-rates/bulk', 'PlatformWallet::saveRatesBulk', ['filter' => 'csrf']);
    $routes->post('wa-rates/fx', 'PlatformWallet::saveFx', ['filter' => 'csrf']);
    $routes->post('wa-rates/currency', 'PlatformWallet::saveCurrency', ['filter' => 'csrf']);
    $routes->post('wa-rates/fx/refresh', 'PlatformWallet::refreshFx', ['filter' => 'csrf']);
    $routes->post('wa-rates/(:segment)/delete', 'PlatformWallet::deleteRate/$1', ['filter' => 'csrf']);
    $routes->get('clients/(:segment)/wallet', 'PlatformWallet::client/$1');
    $routes->get('clients/(:segment)/wallet/transactions', 'PlatformWallet::transactionsData/$1');
    $routes->post('clients/(:segment)/wallet', 'PlatformWallet::action/$1', ['filter' => 'csrf']);
    $routes->get('clients/(:segment)', 'PlatformClients::show/$1');
    $routes->post('clients/(:segment)/meta', 'PlatformClients::saveMeta/$1', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/login', 'PlatformClients::saveLogin/$1', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/limits', 'PlatformClients::saveLimits/$1', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/database', 'PlatformClients::saveDatabase/$1', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/owner','PlatformClients::saveOwner/$1', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/country', 'PlatformClients::saveCountry/$1', ['filter' => 'csrf']);
    $routes->post('clients/(:segment)/enter', 'PlatformClients::enter/$1', ['filter' => 'csrf']);
});

/*
 * --------------------------------------------------------------------
 * WhatsApp Webhooks (public — no auth, no CSRF; WhatsApp-shaped payload via Cheerio)
 * --------------------------------------------------------------------
 */
$routes->match(['get', 'post'], 'webhooks', 'Webhooks::index');
$routes->match(['get', 'post'], 'webhook', 'Webhooks::index');

/*
 * --------------------------------------------------------------------
 * Authenticated panel
 * --------------------------------------------------------------------
 */
$routes->get('f/(:segment)', 'SmartForms::showPublic/$1');
$routes->post('f/(:segment)', 'SmartForms::submitPublic/$1', ['filter' => 'rateLimit:20,600']);

$routes->group('', ['filter' => 'auth'], static function ($routes) {
    $routes->get('dashboard', 'Dashboard::index');
    $routes->get('guide', 'Guide::index');
    $routes->get('guide/(:segment)', 'Guide::show/$1');

    $routes->get('wallet', 'Wallet::index');
    $routes->get('wallet/transactions', 'Wallet::transactionsData');
    $routes->get('wallet/payments', 'Wallet::paymentsData');
    $routes->post('wallet/recharge/order', 'Wallet::rechargeOrder', ['filter' => 'csrf']);
    $routes->post('wallet/recharge/verify', 'Wallet::rechargeVerify', ['filter' => 'csrf']);
    $routes->get('wallet/recharge/return', 'Wallet::rechargeReturn');
    $routes->get('wallet/invoice/(:num)', 'Wallet::invoice/$1');

    // Settings
    // The client-side Settings screen is gone: the platform admin edits a client under /platform/clients/<key>/settings.
    $routes->get('settings', static fn () => redirect()->to(site_url('dashboard'))->with('error', 'Settings are managed by your platform administrator.'));
    $routes->get('settings/email', 'Settings::email');
    $routes->post('settings/save', 'Settings::save', ['filter' => 'csrf']);
    $routes->post('settings/test-smtp', 'Settings::testSmtp', ['filter' => 'csrf']);
    $routes->post('settings/test-email', 'Settings::testEmail', ['filter' => 'csrf']);
    $routes->post('settings/test-cheerio', 'Settings::testCheerio', ['filter' => 'csrf']);
    $routes->post('settings/test-meta', 'Settings::testMeta', ['filter' => 'csrf']);
    $routes->post('settings/embedded-signup', 'Settings::embeddedSignup', ['filter' => 'csrf']);
    $routes->post('settings/test-page-messaging', 'Settings::testPageMessaging', ['filter' => 'csrf']);
    $routes->post('settings/fb-login', 'Settings::fbLogin', ['filter' => 'csrf']);
    $routes->post('settings/fb-accounts', 'Settings::fbAccounts', ['filter' => 'csrf']);
    $routes->post('settings/fb-pages', 'Settings::fbPages', ['filter' => 'csrf']);
    $routes->post('settings/fb-connect', 'Settings::fbConnect', ['filter' => 'csrf']);
    $routes->post('settings/fb-pages-list', 'Settings::fbPagesList', ['filter' => 'csrf']);
    $routes->post('settings/fb-pages-check', 'Settings::fbPagesCheck', ['filter' => 'csrf']);
    $routes->post('settings/fb-remove-page', 'Settings::fbRemovePage', ['filter' => 'csrf']);
    $routes->post('settings/test-elintom', 'Settings::testElintOm', ['filter' => 'csrf']);
    $routes->post('settings/sync-elintom', 'Settings::syncElintOm', ['filter' => 'csrf']);
    $routes->post('settings/remove-elintom', 'Settings::removeElintOm', ['filter' => 'csrf']);
    $routes->post('settings/test-voice-agent', 'Settings::testVoiceAgent', ['filter' => 'csrf']);
    $routes->post('settings/test-whatsapp', 'Settings::testCheerio', ['filter' => 'csrf']); // active provider via UI uses specific buttons
    $routes->post('settings/setup-webhook', 'Settings::setupWebhook', ['filter' => 'csrf']);
    $routes->post('settings/test-ai', 'Settings::testAi', ['filter' => 'csrf']);
    $routes->get('settings/cart-reminders/data', 'Settings::cartRemindersData');
    $routes->post('settings/cart-reminders', 'Settings::saveCartReminders', ['filter' => 'csrf']);
    $routes->post('settings/cart-reminders/(:num)/send', 'Settings::sendCartReminder/$1', ['filter' => 'csrf']);
    $routes->post('settings/cart-reminders/rotate', 'Settings::rotateCartSecret', ['filter' => 'csrf']);
    $routes->post('settings/api-tokens/generate', 'Settings::generateApiToken', ['filter' => 'csrf']);
    $routes->post('settings/api-tokens/(:num)/delete', 'Settings::deleteApiToken/$1', ['filter' => 'csrf']);
    $routes->post('settings/api-tokens/(:num)/sync', 'Settings::toggleApiTokenSync/$1', ['filter' => 'csrf']);
    $routes->get('settings/mcp-server', 'Settings::mcpServer');
    $routes->post('copilot/ask', 'AiCopilot::ask', ['filter' => 'csrf']);
    $routes->get('copilot/history', 'AiCopilot::history');

    // Contacts
    $routes->get('contacts', 'Contacts::index');
    $routes->get('contacts/create', 'Contacts::create');
    $routes->post('contacts', 'Contacts::store', ['filter' => 'csrf']);
    $routes->get('contacts/search', 'Contacts::search');
    $routes->get('contacts/duplicates', 'Contacts::detectDuplicates');
    $routes->match(['get', 'post'], 'contacts/import', 'Contacts::importCsv', ['filter' => 'csrf']);
    $routes->post('contacts/import/preview', 'Contacts::importPreview', ['filter' => 'csrf']);
    $routes->post('contacts/import/commit', 'Contacts::importCommit', ['filter' => 'csrf']);
    $routes->post('contacts/import/batch-preview', 'Contacts::importBatchPreview', ['filter' => 'csrf']);
    $routes->post('contacts/import/batch-commit', 'Contacts::importBatchCommit', ['filter' => 'csrf']);
    $routes->get('contacts/export', 'Contacts::exportCsv');
    $routes->post('contacts/bulk-delete', 'Contacts::bulkDelete', ['filter' => 'csrf']);
    $routes->post('contacts/bulk-archive', 'Contacts::bulkArchive', ['filter' => 'csrf']);
    $routes->post('contacts/bulk-tags', 'Contacts::bulkTags', ['filter' => 'csrf']);
    $routes->post('contacts/(:num)/erase', 'Contacts::erase/$1', ['filter' => 'csrf']);
    $routes->post('contacts/bulk-attribute', 'Contacts::bulkAttribute', ['filter' => 'csrf']);
    $routes->post('contacts/bulk-consent', 'Contacts::bulkConsent', ['filter' => 'csrf']);
    $routes->post('contacts/(:num)/consent', 'Contacts::consent/$1', ['filter' => 'csrf']);
    $routes->post('contacts/sync-cheerio', 'Contacts::syncFromCheerio', ['filter' => 'csrf']);
    $routes->post('contacts/sync-elintom', 'Contacts::syncFromElintOm', ['filter' => 'csrf']);
    $routes->get('contacts/(:num)', 'Contacts::show/$1');
    $routes->get('contacts/(:num)/edit', 'Contacts::edit/$1');
    $routes->post('contacts/(:num)', 'Contacts::update/$1', ['filter' => 'csrf']);
    $routes->post('contacts/(:num)/delete', 'Contacts::delete/$1', ['filter' => 'csrf']);

    $routes->get('smart-forms', 'SmartForms::index');
    $routes->get('smart-forms/data', 'SmartForms::data');
    $routes->post('smart-forms/captcha', 'SmartForms::saveCaptcha', ['filter' => 'csrf']);
    $routes->get('smart-forms/create', 'SmartForms::create');
    $routes->post('smart-forms/import', 'SmartForms::import', ['filter' => 'csrf']);
    $routes->get('smart-forms/export', 'SmartForms::exportMany');
    $routes->post('smart-forms/delete', 'SmartForms::deleteMany', ['filter' => 'csrf']);
    $routes->get('smart-forms/(:num)/export', 'SmartForms::export/$1');
    $routes->get('smart-forms/(:num)/responses-export', 'SmartForms::exportResponses/$1');
    $routes->post('smart-forms', 'SmartForms::store', ['filter' => 'csrf']);
    $routes->get('smart-forms/(:num)/edit', 'SmartForms::edit/$1');
    $routes->post('smart-forms/(:num)', 'SmartForms::update/$1', ['filter' => 'csrf']);
    $routes->post('smart-forms/(:num)/delete', 'SmartForms::delete/$1', ['filter' => 'csrf']);
    $routes->post('smart-forms/(:num)/bookings/(:num)/cancel', 'SmartForms::cancelBooking/$1/$2', ['filter' => 'csrf']);

    // Contact attribute definitions + inbox quick replies
    $routes->get('attributes', 'Attributes::index');
    $routes->get('attributes/data', 'Attributes::data');
    $routes->post('attributes/elintom-mapping', 'Attributes::saveElintOmMapping', ['filter' => 'csrf']);
    $routes->post('attributes', 'Attributes::store', ['filter' => 'csrf']);
    $routes->post('attributes/(:num)', 'Attributes::update/$1', ['filter' => 'csrf']);
    $routes->post('attributes/(:num)/delete', 'Attributes::delete/$1', ['filter' => 'csrf']);
    $routes->get('quick-replies', 'QuickReplies::index');
    $routes->get('quick-replies/data', 'QuickReplies::data');
    $routes->post('quick-replies', 'QuickReplies::store', ['filter' => 'csrf']);
    $routes->post('quick-replies/(:num)', 'QuickReplies::update/$1', ['filter' => 'csrf']);
    $routes->post('quick-replies/(:num)/delete', 'QuickReplies::delete/$1', ['filter' => 'csrf']);

    // Outgoing webhooks (events sent to the client's own systems)
    $routes->get('webhook-endpoints', 'WebhookEndpoints::index');
    $routes->post('webhook-endpoints', 'WebhookEndpoints::store', ['filter' => 'csrf']);
    $routes->post('webhook-endpoints/(:num)', 'WebhookEndpoints::update/$1', ['filter' => 'csrf']);
    $routes->post('webhook-endpoints/(:num)/rotate', 'WebhookEndpoints::rotate/$1', ['filter' => 'csrf']);
    $routes->post('webhook-endpoints/(:num)/test', 'WebhookEndpoints::test/$1', ['filter' => 'csrf']);
    $routes->post('webhook-endpoints/(:num)/delete', 'WebhookEndpoints::delete/$1', ['filter' => 'csrf']);

    // AI knowledge base (FAQ the bot answers from)
    $routes->get('knowledge-base', 'KnowledgeBaseEntries::index');
    $routes->get('knowledge-base/data', 'KnowledgeBaseEntries::data');
    $routes->post('knowledge-base', 'KnowledgeBaseEntries::store', ['filter' => 'csrf']);
    $routes->post('knowledge-base/(:num)', 'KnowledgeBaseEntries::update/$1', ['filter' => 'csrf']);
    $routes->post('knowledge-base/(:num)/delete', 'KnowledgeBaseEntries::delete/$1', ['filter' => 'csrf']);

    // Customer Groups (campaign audience lists — backed by tags)
    $routes->get('customer-groups', 'CustomerGroups::index');
    $routes->get('customer-groups/data', 'CustomerGroups::data');
    $routes->post('customer-groups', 'CustomerGroups::store', ['filter' => 'csrf']);
    $routes->post('customer-groups/create', 'CustomerGroups::createGroup', ['filter' => 'csrf']);
    $routes->post('customer-groups/bulk-delete', 'CustomerGroups::bulkDelete', ['filter' => 'csrf']);
    $routes->get('customer-groups/export', 'CustomerGroups::export');
    $routes->get('customer-groups/(:num)', 'CustomerGroups::show/$1');
    $routes->get('customer-groups/(:num)/export', 'CustomerGroups::export/$1');
    $routes->post('customer-groups/(:num)/delete', 'CustomerGroups::delete/$1', ['filter' => 'csrf']);
    $routes->post('customer-groups/(:num)/contacts/(:num)/remove', 'CustomerGroups::removeContact/$1/$2', ['filter' => 'csrf']);

    // Email Manager (builder, drips, verifier, HTML campaigns, sender/domain)
    $routes->get('email-manager', 'EmailManager::index');
    $routes->get('email-verifier', static fn () => redirect()->to(site_url('email-manager?tab=verifier')));
    $routes->get('email-manager/group-emails/(:num)', 'EmailManager::getGroupEmails/$1');
    $routes->post('email-manager/builders', 'EmailManager::saveBuilder', ['filter' => 'csrf']);
    $routes->post('email-manager/upload-image', 'EmailManager::uploadImage', ['filter' => 'csrf']);
    $routes->post('email-manager/builders/(:num)/delete', 'EmailManager::deleteBuilder/$1', ['filter' => 'csrf']);
    $routes->post('email-manager/drips', 'EmailManager::saveDrip', ['filter' => 'csrf']);
    $routes->post('email-manager/drips/(:num)/delete', 'EmailManager::deleteDrip/$1', ['filter' => 'csrf']);
    $routes->post('email-manager/drips/(:num)/duplicate', 'EmailManager::duplicateDrip/$1', ['filter' => 'csrf']);
    $routes->post('email-manager/drips/send-step', 'EmailManager::sendDripStep', ['filter' => 'csrf']);
    $routes->post('email-manager/verify', 'EmailManager::verifyEmails', ['filter' => 'csrf']);
    $routes->get('email-manager/campaigns-data', 'EmailManager::campaignsData');
    $routes->get('email-manager/campaigns/(:num)', 'EmailManager::showCampaign/$1');
    $routes->post('email-manager/campaigns', 'EmailManager::saveCampaign', ['filter' => 'csrf']);
    $routes->post('email-manager/campaigns/(:num)/send', 'EmailManager::sendCampaign/$1', ['filter' => 'csrf']);
    $routes->post('email-manager/campaigns/(:num)/delete', 'EmailManager::deleteCampaign/$1', ['filter' => 'csrf']);
    $routes->post('email-manager/senders', 'EmailManager::saveSender', ['filter' => 'csrf']);
    $routes->post('email-manager/senders/(:num)/delete', 'EmailManager::deleteSender/$1', ['filter' => 'csrf']);
    $routes->post('email-manager/ses-identities', 'EmailManager::sesConfigure', ['filter' => 'csrf']);
    $routes->post('email-manager/ses-identities/check', 'EmailManager::sesCheck', ['filter' => 'csrf']);
    $routes->post('email-manager/ses-senders', 'EmailManager::sesAddSender', ['filter' => 'csrf']);
    $routes->get('email-manager/ses-bounce-tracking', 'EmailManager::sesBounceStatus');
    $routes->post('email-manager/ses-bounce-tracking', 'EmailManager::sesBounceConnect', ['filter' => 'csrf']);
    $routes->get('email-manager/ses-inbound', 'EmailManager::sesInboundStatus');
    $routes->post('email-manager/ses-inbound', 'EmailManager::sesInboundConnect', ['filter' => 'csrf']);
    $routes->post('email-manager/ses-inbound/delete', 'EmailManager::sesInboundDisconnect', ['filter' => 'csrf']);
    $routes->post('email-manager/ses-senders/(:num)/default', 'EmailManager::sesDefaultSender/$1', ['filter' => 'csrf']);

    // Emails (single + bulk via active email provider)
    $routes->get('emails', 'Emails::index');
    $routes->get('emails/send', 'Emails::single');
    $routes->get('emails/single', 'Emails::single');
    $routes->post('emails/send', 'Emails::sendSingle', ['filter' => 'csrf']);
    $routes->post('emails/single', 'Emails::sendSingle', ['filter' => 'csrf']);
    $routes->get('emails/bulk', 'Emails::bulk');
    $routes->post('emails/bulk', 'Emails::sendBulk', ['filter' => 'csrf']);
    $routes->post('emails/ai-write', 'Emails::aiWrite', ['filter' => 'csrf']);
    $routes->get('emails/logs/(:num)/recipients', 'Emails::logRecipients/$1');

    // Global Analytics (WhatsApp + Email)
    $routes->get('analytics', 'Analytics::index');
    $routes->get('analytics/data', 'Analytics::data');

    // Campaigns
    $routes->get('campaigns', 'Campaigns::index');
    $routes->get('campaigns/create', 'Campaigns::create');
    $routes->get('campaigns/wizard-data', 'Campaigns::wizardData');
    $routes->post('campaigns/audience-preview', 'Campaigns::audiencePreview', ['filter' => 'csrf']);
    $routes->post('campaigns/health/acknowledge', 'Campaigns::acknowledgeHealth', ['filter' => 'csrf']);
    $routes->post('campaigns/labels', 'Campaigns::createLabel', ['filter' => 'csrf']);
    $routes->post('campaigns/wizard', 'Campaigns::wizardStore', ['filter' => 'csrf']);
    $routes->post('campaigns/wizard/(:segment)/(:num)/run', 'Campaigns::wizardRun/$1/$2', ['filter' => 'csrf']);
    $routes->post('campaigns/wizard/(:segment)/(:num)/schedule', 'Campaigns::wizardSchedule/$1/$2', ['filter' => 'csrf']);
    $routes->post('campaigns', 'Campaigns::store', ['filter' => 'csrf']);
    $routes->get('campaigns/data', 'Campaigns::data');
    $routes->get('campaigns/(:num)/recipients-data', 'Campaigns::recipientsData/$1');
    $routes->get('campaigns/email/(:num)/recipients-data', 'Campaigns::emailRecipientsData/$1');
    $routes->get('campaigns/email/(:num)', 'Campaigns::showEmail/$1');
    $routes->get('campaigns/(:num)', 'Campaigns::show/$1');
    $routes->get('campaigns/(:num)/edit', 'Campaigns::edit/$1');
    $routes->post('campaigns/(:num)', 'Campaigns::update/$1', ['filter' => 'csrf']);
    $routes->post('campaigns/(:num)/preview', 'Campaigns::preview/$1', ['filter' => 'csrf']);
    $routes->post('campaigns/(:num)/schedule', 'Campaigns::schedule/$1', ['filter' => 'csrf']);
    $routes->post('campaigns/(:num)/send-now', 'Campaigns::sendNow/$1', ['filter' => 'csrf']);
    $routes->post('campaigns/(:num)/pause', 'Campaigns::pause/$1', ['filter' => 'csrf']);
    $routes->post('campaigns/(:num)/resume', 'Campaigns::resume/$1', ['filter' => 'csrf']);
    $routes->post('campaigns/(:num)/cancel', 'Campaigns::cancel/$1', ['filter' => 'csrf']);
    $routes->post('campaigns/(:num)/delete', 'Campaigns::delete/$1', ['filter' => 'csrf']);
    $routes->get('campaigns/(:num)/analytics', 'Campaigns::analytics/$1');
    $routes->get('campaigns/(:num)/queue-status', 'Campaigns::queueStatus/$1');
    $routes->get('campaigns/(:num)/progress', 'Campaigns::progress/$1');

    // Templates
    $routes->get('templates', 'Templates::index');
    $routes->get('templates/create', 'Templates::create');
    $routes->post('templates', 'Templates::store', ['filter' => 'csrf']);
    $routes->post('templates/header-media', 'Templates::uploadHeaderMedia', ['filter' => 'csrf']);
    $routes->post('templates/sync', 'Templates::sync', ['filter' => 'csrf']);
    $routes->post('templates/bulk-delete', 'Templates::bulkDelete', ['filter' => 'csrf']);
    $routes->post('templates/bulk-restore', 'Templates::bulkRestore', ['filter' => 'csrf']);
    $routes->post('templates/migrate-old', 'Templates::migrateOld', ['filter' => 'csrf']);
    $routes->get('templates/(:num)','Templates::show/$1');
    $routes->get('templates/(:num)/preview', 'Templates::preview/$1');
    $routes->post('templates/(:num)/send-test', 'Templates::sendTest/$1', ['filter' => 'csrf']);
    $routes->post('templates/(:num)/delete', 'Templates::delete/$1', ['filter' => 'csrf']);

    // Global search (topbar)
    $routes->get('search', 'Search::index');

    // Chat
    $routes->get('chat', 'Chat::index');
    $routes->get('chat/conversations', 'Chat::conversations');
    $routes->get('chat/messages/(:num)', 'Chat::messages/$1');
    $routes->post('chat/send', 'Chat::send', ['filter' => 'csrf']);
    $routes->post('chat/messages/(:num)/edit', 'Chat::edit/$1', ['filter' => 'csrf']);
    $routes->post('chat/mark-read', 'Chat::markRead', ['filter' => 'csrf']);
    $routes->post('chat/mark-unread', 'Chat::markUnread', ['filter' => 'csrf']);
    $routes->post('chat/note', 'Chat::addNote', ['filter' => 'csrf']);
    $routes->post('chat/assign', 'Chat::assign', ['filter' => 'csrf']);
    $routes->post('chat/status', 'Chat::setStatus', ['filter' => 'csrf']);
    $routes->get('chat/search', 'Chat::search');
    $routes->post('chat/payment-link', 'PaymentLinks::create', ['filter' => 'csrf']);
    $routes->get('chat/contact/(:num)', 'Chat::contactPanel/$1');
    $routes->post('chat/ai-suggest', 'Chat::aiSuggest', ['filter' => 'csrf']);
    $routes->post('chat/ai-summary', 'Chat::aiSummary', ['filter' => 'csrf']);
    $routes->post('chat/contact-attribute', 'Chat::saveContactAttribute', ['filter' => 'csrf']);
    $routes->post('chat/contact-tag', 'Chat::contactTag', ['filter' => 'csrf']);
    $routes->get('chat/quick-replies', 'Chat::quickReplies');
    $routes->get('chat/transfer/export', 'InboxTransfer::export');
    $routes->get('chat/transfer/sample', 'InboxTransfer::sample');
    $routes->post('chat/transfer/preview', 'InboxTransfer::preview', ['filter' => 'csrf']);
    $routes->post('chat/transfer/import', 'InboxTransfer::commit', ['filter' => 'csrf']);
    $routes->get('chat/transfer/backup', 'InboxTransfer::backup');
    $routes->post('chat/transfer/restore/upload', 'InboxTransfer::restoreUpload', ['filter' => 'csrf']);
    $routes->post('chat/transfer/restore', 'InboxTransfer::restore', ['filter' => 'csrf']);

    // Live notifications (header bell + browser alerts)
    $routes->get('notifications/poll', 'Notifications::poll');
    $routes->post('notifications/(:num)/read', 'Notifications::markRead/$1', ['filter' => 'csrf']);
    $routes->post('notifications/read-all', 'Notifications::markAllRead', ['filter' => 'csrf']);

    // Meta WhatsApp identity (verified name / phone / profile pic)
    $routes->get('wa-identity/avatar', 'WaIdentity::avatar');
    $routes->get('wa-identity/refresh', 'WaIdentity::refresh');
    $routes->post('wa-identity/refresh', 'WaIdentity::refresh', ['filter' => 'csrf']);

    // Background sync on app open (contacts, ElintOm customers, templates)
    $routes->post('sync/auto', 'AutoSync::run', ['filter' => 'csrf']);
    $routes->post('sync/tick', 'AutoSync::tick', ['filter' => 'csrf']);

    // Automations
    $routes->get('automations', 'Automations::index');
    $routes->get('automations/data', 'Automations::data');
    $routes->get('automations/drips-data', 'Automations::dripsData');
    $routes->post('automations/facebook/login', 'Automations::facebookLogin', ['filter' => 'csrf']);
    $routes->post('automations/facebook/accounts', 'Automations::facebookAccounts', ['filter' => 'csrf']);
    $routes->post('automations/facebook/pages', 'Automations::facebookPages', ['filter' => 'csrf']);
    $routes->post('automations/facebook/connect', 'Automations::facebookConnect', ['filter' => 'csrf']);
    $routes->post('automations/facebook/test-lead', 'Automations::facebookTestLead', ['filter' => 'csrf']);
    $routes->get('automations/export', 'Automations::export');
    $routes->post('automations/import', 'Automations::import', ['filter' => 'csrf']);
    $routes->post('automations/delete-many', 'Automations::deleteMany', ['filter' => 'csrf']);
    $routes->get('automations/create', 'Automations::create');
    $routes->post('automations', 'Automations::store', ['filter' => 'csrf']);
    $routes->get('automations/(:num)/edit', 'Automations::edit/$1');
    $routes->post('automations/(:num)', 'Automations::update/$1', ['filter' => 'csrf']);
    $routes->post('automations/(:num)/json', 'Automations::updateFromJson/$1', ['filter' => 'csrf']);
    $routes->post('automations/(:num)/delete', 'Automations::delete/$1', ['filter' => 'csrf']);
    $routes->post('automations/(:num)/duplicate', 'Automations::duplicate/$1', ['filter' => 'csrf']);
    $routes->post('automations/(:num)/toggle', 'Automations::toggle/$1', ['filter' => 'csrf']);
    $routes->post('automations/sync-cheerio', 'Automations::syncFromCheerio', ['filter' => 'csrf']);
    $routes->get('automations/(:num)/builder', 'Automations::builderPage/$1');
    $routes->post('automations/(:num)/builder', 'Automations::builder/$1', ['filter' => 'csrf']);

    // Sequences (multi-step drips)
    $routes->get('sequences', 'Sequences::index');
    $routes->get('sequences/data', 'Sequences::data');
    $routes->get('sequences/create', 'Sequences::create');
    $routes->post('sequences', 'Sequences::store', ['filter' => 'csrf']);
    $routes->get('sequences/(:num)/edit', 'Sequences::edit/$1');
    $routes->post('sequences/(:num)', 'Sequences::update/$1', ['filter' => 'csrf']);
    $routes->post('sequences/(:num)/enroll', 'Sequences::enroll/$1', ['filter' => 'csrf']);
    $routes->post('sequences/(:num)/delete', 'Sequences::delete/$1', ['filter' => 'csrf']);

    // Two-factor login (own account)
    $routes->get('account/2fa', 'TwoFactor::index');
    $routes->post('account/2fa/start', 'TwoFactor::start', ['filter' => 'csrf']);
    $routes->post('account/2fa/enable', 'TwoFactor::enable', ['filter' => 'csrf']);
    $routes->post('account/2fa/disable', 'TwoFactor::disable', ['filter' => 'csrf']);

    // Sales pipeline
    $routes->get('pipeline', 'Pipeline::index');
    $routes->get('pipeline/board', 'Pipeline::board');
    $routes->post('pipeline', 'Pipeline::store', ['filter' => 'csrf']);
    $routes->post('pipeline/(:num)', 'Pipeline::update/$1', ['filter' => 'csrf']);
    $routes->post('pipeline/(:num)/move', 'Pipeline::move/$1', ['filter' => 'csrf']);
    $routes->post('pipeline/(:num)/delete', 'Pipeline::delete/$1', ['filter' => 'csrf']);

    // Follow-up tasks
    $routes->get('tasks', 'Tasks::index');
    $routes->get('tasks/data', 'Tasks::data');
    $routes->post('tasks', 'Tasks::store', ['filter' => 'csrf']);
    $routes->post('tasks/(:num)', 'Tasks::update/$1', ['filter' => 'csrf']);
    $routes->post('tasks/(:num)/done', 'Tasks::done/$1', ['filter' => 'csrf']);
    $routes->post('tasks/(:num)/delete', 'Tasks::delete/$1', ['filter' => 'csrf']);

    // Social scheduler
    $routes->get('social', 'Social::index');
    $routes->get('social/calendar-data', 'Social::calendarData');
    $routes->get('social/library', 'Social::library');
    $routes->get('social/library/file/(:num)', 'Social::mediaFile/$1');
    $routes->get('social/library/thumb/(:num)', 'Social::mediaThumb/$1');
    $routes->post('social/folders', 'Social::addFolder', ['filter' => 'csrf']);
    $routes->post('social/folders/(:num)/scan', 'Social::scanFolder/$1', ['filter' => 'csrf']);
    $routes->post('social/folders/(:num)/delete', 'Social::removeFolder/$1', ['filter' => 'csrf']);
    $routes->post('social/schedule', 'Social::schedule', ['filter' => 'csrf']);
    $routes->post('social/ai/captions', 'Social::captions', ['filter' => 'csrf']);
    $routes->post('social/ai/file-captions', 'Social::fileCaptions', ['filter' => 'csrf']);
    $routes->post('social/ai/script', 'Social::reelScript', ['filter' => 'csrf']);
    $routes->post('social/ai/rewrite', 'Social::rewriteCaption', ['filter' => 'csrf']);
    $routes->get('social/planner', 'SocialPlanner::index');
    $routes->post('social/planner', 'SocialPlanner::create', ['filter' => 'csrf']);
    $routes->post('social/planner/quick', 'SocialPlanner::quick', ['filter' => 'csrf']);
    $routes->get('social/planner/(:num)/data', 'SocialPlanner::data/$1');
    $routes->post('social/planner/(:num)/approve', 'SocialPlanner::approve/$1', ['filter' => 'csrf']);
    $routes->get('social/planner/items/(:num)/image', 'SocialPlanner::image/$1');
    $routes->post('social/planner/items/(:num)/image', 'SocialPlanner::makeImage/$1', ['filter' => 'csrf']);
    $routes->post('social/planner/items/(:num)/update', 'SocialPlanner::updateItem/$1', ['filter' => 'csrf']);
    $routes->post('social/planner/items/(:num)/reject', 'SocialPlanner::rejectItem/$1', ['filter' => 'csrf']);
    $routes->post('social/text-post', 'Social::textPost', ['filter' => 'csrf']);
    $routes->post('social/targets/(:num)/cancel', 'Social::cancel/$1', ['filter' => 'csrf']);
    $routes->post('social/targets/(:num)/reschedule', 'Social::reschedule/$1', ['filter' => 'csrf']);
    $routes->post('social/targets/(:num)/retry', 'Social::retry/$1', ['filter' => 'csrf']);
    $routes->post('social/targets/(:num)/publish-now', 'Social::publishNow/$1', ['filter' => 'csrf']);
    $routes->post('social/posts/(:num)/approve', 'Social::approve/$1', ['filter' => 'csrf']);
    $routes->post('social/posts/(:num)/reject', 'Social::reject/$1', ['filter' => 'csrf']);
    $routes->post('social/targets/(:num)/delete', 'Social::delete/$1', ['filter' => 'csrf']);
    // Ads (Click-to-WhatsApp): permissions are checked inside the controller
    $routes->get('ads', 'Ads::index');
    $routes->get('ads/new', 'Ads::create');
    $routes->post('ads/brief', 'Ads::brief', ['filter' => 'csrf']);
    $routes->post('ads/generate', 'Ads::generate', ['filter' => 'csrf']);
    $routes->post('ads/draft', 'Ads::saveDraft', ['filter' => 'csrf']);
    $routes->get('ads/lead-cost', 'Ads::leadCost');
    $routes->get('ads/settings', 'Ads::settings');
    $routes->post('ads/settings', 'Ads::saveSettings', ['filter' => 'csrf']);
    $routes->post('ads/settings/capi', 'Ads::saveCapi', ['filter' => 'csrf']);
    $routes->get('ads/audiences', 'Ads::audiences');
    $routes->get('ads/audiences/(:num)', 'Ads::audience/$1');
    $routes->get('ads/areas', 'Ads::areas', ['filter' => 'rateLimit:120,60']);
    $routes->post('ads/audiences/save', 'Ads::saveAudience', ['filter' => 'csrf']);
    $routes->post('ads/audiences/(:num)/duplicate', 'Ads::duplicateAudience/$1', ['filter' => 'csrf']);
    $routes->post('ads/audiences/(:num)/archive', 'Ads::archiveAudience/$1', ['filter' => 'csrf']);
    $routes->get('ads/targeting/search', 'Ads::targetingSearch', ['filter' => 'rateLimit:60,60']);
    $routes->post('ads/connect/login', 'Ads::connectLogin', ['filter' => ['csrf', 'rateLimit:20,60']]);
    $routes->post('ads/connect/accounts', 'Ads::connectAccounts', ['filter' => 'csrf']);
    $routes->post('ads/connect/assets', 'Ads::connectAssets', ['filter' => 'csrf']);
    $routes->post('ads/connect/save', 'Ads::connectSave', ['filter' => 'csrf']);
    $routes->post('ads/connect/test', 'Ads::connectTest', ['filter' => ['csrf', 'rateLimit:20,60']]);
    $routes->post('ads/connect/remove', 'Ads::connectRemove', ['filter' => 'csrf']);
    $routes->get('ads/builder', 'Ads::builder');
    $routes->get('ads/builder/(:num)', 'Ads::builder/$1');
    $routes->post('ads/builder/save', 'Ads::builderSave', ['filter' => 'csrf']);
    $routes->post('ads/builder/upload', 'Ads::builderUpload', ['filter' => ['csrf', 'rateLimit:30,60']]);
    $routes->get('ads/builder/image/(:segment)', 'Ads::builderImage/$1');
    $routes->post('ads/(:num)/duplicate', 'Ads::duplicate/$1', ['filter' => 'csrf']);
    $routes->post('ads/(:num)/submit', 'Ads::submit/$1', ['filter' => 'csrf']);
    $routes->post('ads/(:num)/approve', 'Ads::approve/$1', ['filter' => 'csrf']);
    $routes->post('ads/(:num)/reject', 'Ads::reject/$1', ['filter' => 'csrf']);
    $routes->get('ads/(:num)/history', 'Ads::history/$1');
    $routes->get('ads/leads', 'Ads::leads');
    $routes->get('ads/reports', 'Ads::reports', ['filter' => 'rateLimit:30,60']);
    $routes->get('ads/rules', 'Ads::rules');
    $routes->post('ads/rules/save', 'Ads::ruleSave', ['filter' => 'csrf']);
    $routes->post('ads/rules/(:num)/toggle', 'Ads::ruleToggle/$1', ['filter' => 'csrf']);
    $routes->post('ads/rules/(:num)/delete', 'Ads::ruleDelete/$1', ['filter' => 'csrf']);
    $routes->get('ads/tracking', 'Ads::tracking');
    $routes->get('ads/lead-forms', 'Ads::leadForms', ['filter' => 'rateLimit:20,60']);
    $routes->get('ads/(:num)/summary', 'Ads::summary/$1');
    $routes->post('ads/(:num)/launch', 'Ads::launch/$1', ['filter' => 'csrf']);
    $routes->post('ads/(:num)/pause', 'Ads::pause/$1', ['filter' => 'csrf']);
    $routes->post('ads/(:num)/end', 'Ads::end/$1', ['filter' => 'csrf']);
    $routes->get('settings/connections', 'Connections::index');
    $routes->post('settings/connections/facebook/save', 'Connections::save', ['filter' => ['csrf', 'rateLimit:10,60']]);
    $routes->post('settings/connections/facebook/logout', 'Connections::logout', ['filter' => 'csrf']);
    $routes->get('social/setup', 'SocialSetup::index');
    $routes->post('social/setup', 'SocialSetup::save', ['filter' => 'csrf']);
    $routes->post('social/setup/approval', 'SocialSetup::saveApproval', ['filter' => 'csrf']);
    $routes->post('social/setup/check/(:segment)', 'SocialSetup::check/$1', ['filter' => 'csrf']);
    $routes->get('social/accounts', 'SocialAccounts::index');
    $routes->post('social/accounts/token', 'SocialAccounts::connectToken', ['filter' => 'csrf']);
    $routes->post('social/accounts/youtube-token', 'SocialAccounts::connectYouTubeToken', ['filter' => 'csrf']);
    $routes->get('social/accounts/connect/(:segment)', 'SocialAccounts::connect/$1');
    $routes->get('social/accounts/callback/(:segment)', 'SocialAccounts::callback/$1');
    $routes->post('social/accounts/(:num)/disconnect', 'SocialAccounts::disconnect/$1', ['filter' => 'csrf']);

    // Keywords
    $routes->get('keywords', 'Keywords::index');
    $routes->get('keywords/data', 'Keywords::data');
    $routes->get('keywords/create', 'Keywords::create');
    $routes->post('keywords', 'Keywords::store', ['filter' => 'csrf']);
    $routes->get('keywords/(:num)/edit', 'Keywords::edit/$1');
    $routes->post('keywords/(:num)', 'Keywords::update/$1', ['filter' => 'csrf']);
    $routes->post('keywords/(:num)/delete', 'Keywords::delete/$1', ['filter' => 'csrf']);
    $routes->post('keywords/reorder', 'Keywords::reorder', ['filter' => 'csrf']);

    // Reports
    $routes->get('reports', 'Reports::index');
    $routes->get('reports/transactions', 'Reports::transactions');
    $routes->get('reports/transactions/export', 'Reports::transactionsExport');
    $routes->get('reports/deposits', 'Reports::deposits');
    $routes->get('reports/deposits/export', 'Reports::depositsExport');
    $routes->get('reports/templates', 'Reports::templates');
    $routes->get('reports/templates/export', 'Reports::templatesExport');
    $routes->get('reports/agents', 'Reports::agents');
    $routes->get('reports/ctwa', 'Reports::ctwa');
    $routes->get('reports/cart-reminders', 'Reports::cartReminders');
    $routes->get('reports/cart-reminders/export', 'Reports::cartRemindersExport');
    $routes->get('reports/email', 'Reports::email');
    $routes->get('reports/campaigns', 'Reports::campaigns');
    $routes->post('reports/campaigns/retarget', 'Reports::retarget', ['filter' => 'csrf']);
    $routes->get('reports/delivery', 'Reports::delivery');
    $routes->get('reports/campaign-contacts', 'Reports::campaignContacts');
    $routes->get('reports/export-pdf', 'Reports::exportPdf');
    $routes->get('reports/export-excel', 'Reports::exportExcel');
    // Server-side DataTables JSON (permission reports.view checked in the controller, like the pages)
    $routes->get('reports/campaigns/data', 'Reports::campaignsData');
    $routes->get('reports/campaigns/recipients-data', 'Reports::recipientsData');
    $routes->get('reports/email/campaigns-data', 'Reports::emailCampaignsData');
    $routes->get('reports/email/logs-data', 'Reports::emailLogsData');
    $routes->get('reports/templates/data', 'Reports::templatesData');
    $routes->get('reports/deposits/data', 'Reports::depositsData');
    $routes->get('reports/transactions/data', 'Reports::transactionsData');

    // Activity Logs
    $routes->get('activity-logs', 'ActivityLogs::index');
    $routes->get('activity-logs/data', 'ActivityLogs::data');
    $routes->get('activity-logs/export', 'ActivityLogs::export');

    // Queue
    $routes->get('queue', 'Queue::index');
    $routes->get('queue/data', 'Queue::data');
    $routes->get('queue/stats', 'Queue::stats');
    $routes->post('queue/process', 'Queue::process', ['filter' => 'csrf']);
    $routes->post('queue/retry-all', 'Queue::retryAll', ['filter' => 'csrf']);
    $routes->post('queue/(:num)/retry', 'Queue::retry/$1', ['filter' => 'csrf']);
    $routes->post('queue/(:num)/cancel', 'Queue::cancel/$1', ['filter' => 'csrf']);

    // Users
    $routes->get('users', 'Users::index');
    $routes->get('users/data', 'Users::data');
    $routes->get('users/create', 'Users::create');
    $routes->post('users', 'Users::store', ['filter' => 'csrf']);
    $routes->get('users/(:num)/edit', 'Users::edit/$1');
    $routes->post('users/(:num)', 'Users::update/$1', ['filter' => 'csrf']);
    $routes->post('users/(:num)/delete', 'Users::delete/$1', ['filter' => 'csrf']);

    // Roles
    $routes->get('roles', 'Roles::index');
    $routes->post('roles', 'Roles::store', ['filter' => 'csrf']);
    $routes->post('roles/update', 'Roles::update', ['filter' => 'csrf']);
    $routes->post('roles/(:num)/delete', 'Roles::delete/$1', ['filter' => 'csrf']);

    // Media
    $routes->post('media/upload', 'Media::upload', ['filter' => 'csrf']);
    $routes->get('media/serve/(:segment)', 'Media::serve/$1');
});

/*
 * --------------------------------------------------------------------
 * REST API
 * --------------------------------------------------------------------
 */
$routes->group('api', ['namespace' => 'App\Controllers\Api'], static function ($routes) {
    $routes->post('auth/login', 'Auth::login', ['filter' => 'rateLimit:10,60']);

    // Optional API webhook (no JWT — signature validated inside)
    $routes->post('webhooks', 'Webhooks::receive');

    $routes->group('', ['filter' => 'apiAuth'], static function ($routes) {
        $routes->get('auth/me', 'Auth::me');

        $routes->get('contacts', 'Contacts::index', ['filter' => 'permission:contacts.view']);
        $routes->post('contacts', 'Contacts::create', ['filter' => 'permission:contacts.create']);
        $routes->post('contacts/upsert', 'Contacts::upsert', ['filter' => 'permission:contacts.create']);
        $routes->post('contacts/bulk-upsert', 'Contacts::bulkUpsert', ['filter' => 'permission:contacts.create']);
        $routes->get('contacts/(:num)', 'Contacts::show/$1', ['filter' => 'permission:contacts.view']);
        $routes->put('contacts/(:num)', 'Contacts::update/$1', ['filter' => 'permission:contacts.edit']);
        $routes->delete('contacts/(:num)', 'Contacts::delete/$1', ['filter' => 'permission:contacts.delete']);

        $routes->get('customer-groups', 'CustomerGroups::index', ['filter' => 'permission:contacts.view']);
        $routes->post('customer-groups', 'CustomerGroups::create', ['filter' => 'permission:contacts.create']);
        $routes->get('customer-groups/(:num)', 'CustomerGroups::show/$1', ['filter' => 'permission:contacts.view']);
        $routes->put('customer-groups/(:num)', 'CustomerGroups::update/$1', ['filter' => 'permission:contacts.edit']);
        $routes->delete('customer-groups/(:num)', 'CustomerGroups::delete/$1', ['filter' => 'permission:contacts.delete']);
        $routes->post('customer-groups/(:num)/contacts', 'CustomerGroups::addContact/$1', ['filter' => 'permission:contacts.create']);
        $routes->delete('customer-groups/(:num)/contacts/(:num)', 'CustomerGroups::removeContact/$1/$2', ['filter' => 'permission:contacts.edit']);

        $routes->get('campaigns', 'Campaigns::index', ['filter' => 'permission:campaigns.view']);
        $routes->post('campaigns', 'Campaigns::create', ['filter' => 'permission:campaigns.create']);
        $routes->get('campaigns/email/(:num)', 'Campaigns::showEmail/$1', ['filter' => 'permission:campaigns.view']);
        $routes->get('campaigns/(:num)', 'Campaigns::show/$1', ['filter' => 'permission:campaigns.view']);
        $routes->post('campaigns/(:num)/pause', 'Campaigns::pause/$1', ['filter' => 'permission:campaigns.edit']);
        $routes->post('campaigns/(:num)/resume', 'Campaigns::resume/$1', ['filter' => 'permission:campaigns.edit']);

        $routes->get('messages', 'Messages::index', ['filter' => 'permission:chat.view']);
        $routes->post('messages/send', 'Messages::send', ['filter' => 'permission:chat.send']);
        $routes->post('messages/text', 'Messages::sendText', ['filter' => 'permission:chat.send']);
        $routes->post('messages/template', 'Messages::sendTemplate', ['filter' => 'permission:chat.send']);

        $routes->get('templates', 'Templates::index', ['filter' => 'permission:templates.view']);
        $routes->post('templates/sync', 'Templates::sync', ['filter' => 'permission:templates.sync']);

        $routes->get('whatsapp/templates', 'WhatsAppTemplates::index', ['filter' => 'permission:templates.view']);
        $routes->get('whatsapp/templates/(:segment)', 'WhatsAppTemplates::index/$1', ['filter' => 'permission:templates.view']);
        $routes->post('whatsapp/templates/sync', 'WhatsAppTemplates::sync', ['filter' => 'permission:templates.sync']);
        $routes->post('whatsapp/templates/(:segment)/sync', 'WhatsAppTemplates::sync/$1', ['filter' => 'permission:templates.sync']);
        $routes->post('whatsapp/templates/(:num)/send-test', 'WhatsAppTemplates::sendTest/$1', ['filter' => 'permission:chat.send']);

        $routes->get('reports/stats', 'Reports::stats', ['filter' => 'permission:reports.view']);
    });
});

/*
 * --------------------------------------------------------------------
 * Public REST API v1 & Developer Documentation
 * --------------------------------------------------------------------
 */
$routes->get('api/docs', 'Api\V1\DocsController::index');
$routes->get('api/v1/spec', 'Api\V1\DocsController::spec');
$routes->get('api/v1/postman', 'Api\V1\DocsController::postman');

// Platform MCP OAuth (claude.ai / ChatGPT sign in instead of a pasted token)
$routes->get('.well-known/oauth-protected-resource/api/v1/platform/mcp', 'PlatformOAuth::protectedResource');
$routes->get('.well-known/oauth-authorization-server/platform-oauth', 'PlatformOAuth::metadata');
$routes->get('.well-known/openid-configuration/platform-oauth', 'PlatformOAuth::metadata');
// Same metadata under the issuer path: clients on a host without root rewrite (URLs with index.php) fall back to this.
$routes->get('platform-oauth/.well-known/openid-configuration', 'PlatformOAuth::metadata');
$routes->get('platform-oauth/.well-known/oauth-authorization-server', 'PlatformOAuth::metadata');
$routes->post('platform-oauth/register', 'PlatformOAuth::register', ['filter' => 'rateLimit:20,60']);
$routes->post('platform-oauth/token', 'PlatformOAuth::token', ['filter' => 'rateLimit:30,60']);

// BigDaddy read only client report, opened with a secret link code
$routes->get('client-view/(:segment)', 'BigDaddyClientView::show/$1', ['filter' => 'rateLimit:60,60']);
$routes->post('client-view/(:segment)/website/add', 'BigDaddyClientView::websiteAdd/$1', ['filter' => 'rateLimit:30,60']);
$routes->post('client-view/(:segment)/website/edit', 'BigDaddyClientView::websiteEdit/$1', ['filter' => 'rateLimit:30,60']);

// Platform MCP (all clients of a platform admin, read or update tokens): Bearer pm_ token made on Platform > AI connect (MCP).
// Defined before the api/v1 group on purpose: it checks its own pm_ token, not the apiAuth client key.
$routes->post('api/v1/platform/mcp', 'PlatformMcp::handle', ['filter' => 'rateLimit:' . max(1, (int) env('platform.mcpIpRatePerMinute', 3000)) . ',60']);
$routes->get('api/v1/platform/mcp', 'PlatformMcp::stream');

// OAuth 2.1 + discovery for URL-based MCP clients (ChatGPT etc.); the MCP endpoint itself is under apiAuth below.
$routes->get('.well-known/oauth-protected-resource', 'OAuth::protectedResource');
$routes->get('.well-known/oauth-authorization-server', 'OAuth::metadata');
$routes->get('.well-known/openid-configuration', 'OAuth::metadata');
$routes->post('oauth/register', 'OAuth::register', ['filter' => 'rateLimit:20,60']);
$routes->get('oauth/authorize', 'OAuth::authorize');
$routes->post('oauth/authorize', 'OAuth::decide', ['filter' => 'csrf']);
$routes->post('oauth/token', 'OAuth::token', ['filter' => 'rateLimit:30,60']);
$routes->options('api/v1/(:any)', static function () {
    return service('response')
        ->setStatusCode(200)
        ->setHeader('Access-Control-Allow-Origin', '*')
        ->setHeader('Access-Control-Allow-Headers', 'X-API-Key, Authorization, Content-Type, Accept')
        ->setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
});

$routes->group('api/v1', ['namespace' => 'App\Controllers\Api\V1', 'filter' => 'apiAuth'], static function ($routes) {
    // Customer Contacts
    $routes->post('contacts/upsert', 'ContactsController::upsert');
    $routes->post('contacts/(:segment)/consent', 'ContactsController::consent/$1');
    $routes->get('contacts/search', 'ContactsController::search');
    $routes->get('contacts/tags', 'ContactsController::tags');
    $routes->get('lms/leads', 'LmsController::leads');
    $routes->get('contacts/(:segment)', 'ContactsController::show/$1');

    // Direct, Template & Media WhatsApp Messages
    $routes->post('messages/send-text', 'MessagesController::sendText');
    $routes->post('messages/send-template', 'MessagesController::sendTemplate');
    $routes->post('messages/send-media', 'MessagesController::sendMedia');
    $routes->get('messages', 'MessagesController::index');
    $routes->get('messages/(:segment)/status', 'MessagesController::status/$1');

    // WhatsApp Templates Discovery
    $routes->get('templates', 'TemplatesController::index');
    $routes->post('templates', 'TemplatesController::create');
    $routes->get('campaigns', 'CampaignsController::index');
    $routes->post('campaigns', 'CampaignsController::create');
    $routes->get('campaigns/(:num)', 'CampaignsController::show/$1');
    $routes->post('campaigns/(:num)/(start|schedule|pause|resume|cancel)', 'CampaignsController::act/$1/$2');
    $routes->get('templates/(:segment)', 'TemplatesController::show/$1');

    // Automations & Webhooks
    $routes->post('automations/trigger', 'AutomationsController::trigger');
    $routes->get('automations/schema', 'AutomationsController::schema');
    $routes->post('automations/validate', 'AutomationsController::validateGraph');
    // AI voice ordering (AVO) tools: menu and caller lookup backed by ElintOm POS
    $routes->get('voice/menu', 'VoiceOrdersController::menu');
    $routes->post('voice/customer', 'VoiceOrdersController::customer');
    $routes->post('voice/order', 'VoiceOrdersController::order');
    $routes->get('files', 'FilesController::index');
    $routes->post('files', 'FilesController::upload');
    $routes->post('files/([a-f0-9]{40}\.[a-z0-9]+)/delete', 'FilesController::delete/$1');
    $routes->get('forms', 'SmartFormsController::index');
    $routes->post('forms', 'SmartFormsController::create');
    $routes->get('forms/(:num)', 'SmartFormsController::show/$1');
    $routes->get('forms/(:num)/responses', 'SmartFormsController::responses/$1');
    $routes->get('knowledge-base', 'KnowledgeController::index');
    $routes->post('knowledge-base', 'KnowledgeController::create');
    $routes->post('knowledge-base/(:num)', 'KnowledgeController::update/$1');
    $routes->get('automations/agents', 'AutomationsController::agents');
    $routes->get('automations', 'AutomationsController::index');
    $routes->post('automations', 'AutomationsController::create');
    $routes->get('automations/(:num)', 'AutomationsController::show/$1');
    $routes->post('automations/(:num)', 'AutomationsController::update/$1');
    $routes->post('automations/(:num)/duplicate', 'AutomationsController::duplicate/$1');
    $routes->post('automations/(:num)/toggle', 'AutomationsController::toggle/$1');

    // Email sending identities (Amazon SES domain / sender onboarding)
    $routes->post('email/identities', 'EmailIdentitiesController::create');
    $routes->get('email/identities', 'EmailIdentitiesController::index');
    $routes->get('email/identities/(:segment)/dns-records', 'EmailIdentitiesController::dnsRecords/$1');
    $routes->get('email/identities/(:segment)', 'EmailIdentitiesController::show/$1');

    // Social scheduler (Claude MCP connector)
    $routes->get('social/accounts', 'SocialController::accounts');
    $routes->get('social/library', 'SocialController::library');
    $routes->get('social/posts', 'SocialController::posts');
    $routes->post('social/media', 'SocialController::uploadMedia');
    $routes->post('social/ai/image', 'SocialController::aiImage');
    $routes->post('social/publish', 'SocialController::publish');
    $routes->post('mcp', 'McpController::handle');
    $routes->get('mcp', 'McpController::stream');
    $routes->post('social/plans', 'SocialController::createPlan');
    $routes->get('social/plans/(:num)', 'SocialController::showPlan/$1');
    $routes->post('social/plans/items/(:num)/image', 'SocialController::planImage/$1');
    $routes->post('social/plans/(:num)/approve', 'SocialController::approvePlan/$1');
    $routes->get('reports/summary', 'InsightsController::summary');
    $routes->get('ads', 'InsightsController::ads');
    $routes->post('ads', 'InsightsController::createAd');
    $routes->get('ads/(:num)/summary', 'InsightsController::adSummary/$1');
    $routes->post('ads/(:num)/launch', 'InsightsController::launchAd/$1');
    $routes->post('ads/(:num)/pause', 'InsightsController::pauseAd/$1');
    $routes->get('ads/audiences', 'AdsController::audiences');
    $routes->get('ads/audiences/(:num)', 'AdsController::audience/$1');
    $routes->post('ads/audiences', 'AdsController::saveAudience');
    $routes->post('ads/audiences/(:num)/archive', 'AdsController::archiveAudience/$1');
    $routes->get('ads/targeting', 'AdsController::targeting', ['filter' => 'rateLimit:60,60']);
    $routes->get('ads/areas', 'AdsController::areas', ['filter' => 'rateLimit:120,60']);
    $routes->get('ads/posts', 'AdsController::posts');
    $routes->get('ads/lead-forms', 'AdsController::leadForms', ['filter' => 'rateLimit:20,60']);
    $routes->get('ads/report', 'AdsController::report', ['filter' => 'rateLimit:30,60']);
    $routes->get('ads/lead-cost', 'AdsController::leadCost');
    $routes->get('ads/rules', 'AdsController::rules');
    $routes->post('ads/rules', 'AdsController::saveRule');
    $routes->post('ads/rules/(:num)/toggle', 'AdsController::toggleRule/$1');
    $routes->post('ads/rules/(:num)/delete', 'AdsController::deleteRule/$1');
    $routes->post('ads/builder', 'AdsController::save');
    $routes->get('ads/(:num)', 'AdsController::show/$1');
    $routes->get('ads/(:num)/history', 'AdsController::history/$1');
    $routes->post('ads/(:num)/duplicate', 'AdsController::duplicate/$1');
    $routes->post('ads/(:num)/submit', 'AdsController::submit/$1');
    $routes->post('ads/(:num)/end', 'AdsController::end/$1');
    $routes->post('social/text-post', 'SocialController::textPost');
    $routes->post('social/schedule', 'SocialController::schedule');
    $routes->post('social/ai/captions', 'SocialController::captions');
    $routes->post('social/targets/(:num)/(cancel|retry|delete|reschedule)', 'SocialController::target/$1/$2');

    // Account & Health Diagnostics
    $routes->get('team/members', 'AgentController::members');
    $routes->post('agent/report', 'AgentController::saveReport');
    $routes->get('inbox/conversations', 'InboxController::conversations');
    $routes->get('inbox/(:num)/messages', 'InboxController::messages/$1');
    $routes->post('inbox/(:num)/(read|assign|status|note|reply)', 'InboxController::act/$1/$2');
    $routes->get('customer-groups', 'WorkspaceController::groups');
    $routes->post('customer-groups', 'WorkspaceController::createGroup');
    $routes->get('attributes', 'WorkspaceController::attributes');
    $routes->post('attributes', 'WorkspaceController::createAttribute');
    $routes->get('quick-replies', 'WorkspaceController::quickReplies');
    $routes->post('quick-replies', 'WorkspaceController::createQuickReply');
    $routes->get('keywords', 'WorkspaceController::keywords');
    $routes->post('keywords', 'WorkspaceController::createKeyword');
    $routes->get('account', 'AccountController::index');
    $routes->get('account/wallet', 'AccountController::wallet');
    $routes->get('health', 'AccountController::health');
});

