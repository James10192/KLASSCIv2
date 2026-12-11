<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    |--------------------------------------------------------------------------
    | KLASSCI Master API Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration pour l'API Master qui gère le paywall centralisé.
    | L'API Master vérifie les quotas d'abonnement et les limites d'usage
    | pour tous les tenants (établissements scolaires).
    |
    | Cache: 5 minutes pour limiter les appels API
    | Fallback: Système local si API Master indisponible
    |
    */
    'master' => [
        'api_url' => env('MASTER_API_URL'),
        'api_token' => env('MASTER_API_TOKEN'),
        // KLASSCI Care : identifiant dedie, porte (support:create, support:read).
        // Jamais MASTER_API_TOKEN, qui n'a ni portee ni revocation.
        'support_token' => env('MASTER_SUPPORT_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Browserless.io Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration pour Browserless.io - Service cloud Chrome headless
    | pour génération PDF avec support CSS Grid complet.
    |
    | En développement local: utilise Puppeteer local (enabled=false)
    | En production: utilise Browserless.io (enabled=true)
    |
    */
    'browserless' => [
        'enabled' => env('BROWSERLESS_ENABLED', false),
        'api_key' => env('BROWSERLESS_API_KEY'),
        'endpoint' => env('BROWSERLESS_ENDPOINT', 'https://production-sfo.browserless.io'),
    ],

    'group_sso' => [
        'secret' => env('GROUP_SSO_SHARED_SECRET'),
    ],

    // Secret partage avec le site klassci.com pour l'export de reinscription.
    // Distinct du secret SSO : une fuite de l'un ne compromet pas l'autre, et
    // les deux canaux se revoquent separement.
    'reinscription_portal' => [
        'secret' => env('REINSCRIPTION_PORTAL_SECRET'),
    ],

    'mailpulse' => [
        'announcement_webhook_secret' => env('MAILPULSE_ANNOUNCEMENT_WEBHOOK_SECRET'),
        // Internal reservation only. Keep OFF until worker, rights and retention are validated.
        'announcement_retry_reservation_enabled' => env('MAILPULSE_ANNOUNCEMENT_RETRY_RESERVATION_ENABLED', false),
        // No producer or scheduler until v3 reconciliation, retention and permissions are complete.
        'announcement_retry_dispatch_enabled' => env('MAILPULSE_ANNOUNCEMENT_RETRY_DISPATCH_ENABLED', false),
        'announcement_retry_enqueue_enabled' => env('MAILPULSE_ANNOUNCEMENT_RETRY_ENQUEUE_ENABLED', false),
        'announcement_retry_operator_enabled' => env('MAILPULSE_ANNOUNCEMENT_RETRY_OPERATOR_ENABLED', false),
        'announcement_retry_batch_enabled' => env('MAILPULSE_ANNOUNCEMENT_RETRY_BATCH_ENABLED', false),
        'announcement_retry_campaign_hourly_limit' => env('MAILPULSE_ANNOUNCEMENT_RETRY_CAMPAIGN_HOURLY_LIMIT', 10),
        'announcement_retry_reconcile_enabled' => env('MAILPULSE_ANNOUNCEMENT_RETRY_RECONCILE_ENABLED', false),
        'announcement_attempt_key_id' => env('MAILPULSE_ANNOUNCEMENT_ATTEMPT_KEY_ID'),
        'announcement_attempt_key' => env('MAILPULSE_ANNOUNCEMENT_ATTEMPT_KEY'),
        'announcement_attempt_previous_keys' => env('MAILPULSE_ANNOUNCEMENT_ATTEMPT_PREVIOUS_KEYS', '{}'),
        // A crashed announcement worker is quarantined, NEVER silently resent.
        'announcement_stale_minutes' => (int) env('MAILPULSE_ANNOUNCEMENT_STALE_MINUTES', 30),
        'enabled' => env('MAILPULSE_ENABLED', true),
        'base_url' => env('MAILPULSE_BASE_URL', 'https://mailpulse-two.vercel.app'),
        'api_key' => env('MAILPULSE_API_KEY'),
        'timeout' => (int) env('MAILPULSE_TIMEOUT', 20),
        'contacts_endpoint' => env('MAILPULSE_CONTACTS_ENDPOINT', '/api/v1/contacts'),
        'messages_endpoint' => env('MAILPULSE_MESSAGES_ENDPOINT', '/api/v1/messages'),
        // External-application rail: carries the parent chatbot conversation.
        // Notifications keep using the api_key rail above.
        'external_application_key' => env('MAILPULSE_EXTERNAL_APPLICATION_KEY'),
        'external_organization_id' => env('MAILPULSE_EXTERNAL_ORGANIZATION_ID'),
        'external_command_key_id' => env('MAILPULSE_EXTERNAL_COMMAND_KEY_ID'),
        'external_command_secret' => env('MAILPULSE_EXTERNAL_COMMAND_SECRET'),
        'external_callback_key_id' => env('MAILPULSE_EXTERNAL_CALLBACK_KEY_ID'),
        'external_callback_secret' => env('MAILPULSE_EXTERNAL_CALLBACK_SECRET'),
        'parent_chatbot_service_secret' => env('MAILPULSE_PARENT_CHATBOT_SERVICE_SECRET'),
        'parent_chatbot_webhook_secret' => env('MAILPULSE_PARENT_CHATBOT_WEBHOOK_SECRET'),
        'parent_chatbot_code_pepper' => env('MAILPULSE_PARENT_CHATBOT_CODE_PEPPER'),
        'parent_chatbot_phone_hash_key' => env('MAILPULSE_PARENT_CHATBOT_PHONE_HASH_KEY'),
        'parent_chatbot_signature_ttl' => (int) env('MAILPULSE_PARENT_CHATBOT_SIGNATURE_TTL', 300),
        'parent_chatbot_link_code_ttl' => (int) env('MAILPULSE_PARENT_CHATBOT_LINK_CODE_TTL', 15),
        'parent_chatbot_report_card_ttl_hours' => (int) env('MAILPULSE_PARENT_CHATBOT_REPORT_CARD_TTL_HOURS', 48),
        'parent_chatbot_inbound_response_retention_hours' => (int) env('MAILPULSE_PARENT_CHATBOT_INBOUND_RESPONSE_RETENTION_HOURS', 168),
        'parent_chatbot_link_template_name' => env('MAILPULSE_PARENT_CHATBOT_LINK_TEMPLATE_NAME'),
        'parent_chatbot_link_template_language' => env('MAILPULSE_PARENT_CHATBOT_LINK_TEMPLATE_LANGUAGE', 'fr'),
        // Batch activation invitation (UTILITY category, no code inside).
        // MailPulse resolves the real Meta template name from the
        // parent_chatbot.invitation operation, so this value is only an
        // operator confirmation that the approved template exists.
        'parent_chatbot_invitation_template_name' => env('MAILPULSE_PARENT_CHATBOT_INVITATION_TEMPLATE_NAME'),
        'parent_chatbot_invitation_template_language' => env('MAILPULSE_PARENT_CHATBOT_INVITATION_TEMPLATE_LANGUAGE', 'fr'),
        'sender_email' => env('MAILPULSE_SENDER_EMAIL'),
        'sender_name' => env('MAILPULSE_SENDER_NAME', 'KLASSCI'),
        // Plafond du mailer `mailpulse` par minute et par instance, au mieux :
        // MailPulse refuse en 429 au-delà de 60 par organisation, tous flux
        // confondus. 30 laisse la place aux notifications et aux convocations.
        'mail_per_minute' => (int) env('MAILPULSE_MAIL_PER_MINUTE', 30),
        // WhatsApp via MailPulse / Evolution / Baileys : activation contrôlée
        // après validation du cache partagé et du worker. Ce n'est pas un
        // quota officiel WhatsApp : il faut aussi limiter à la passerelle.
        'whatsapp_pacing_enabled' => env('MAILPULSE_WHATSAPP_PACING_ENABLED', false),
        'whatsapp_per_minute' => (int) env('MAILPULSE_WHATSAPP_PER_MINUTE', 6),
        'whatsapp_per_hour' => (int) env('MAILPULSE_WHATSAPP_PER_HOUR', 120),
        'whatsapp_per_recipient_hour' => (int) env('MAILPULSE_WHATSAPP_PER_RECIPIENT_HOUR', 6),
        'whatsapp_min_spacing_seconds' => (int) env('MAILPULSE_WHATSAPP_MIN_SPACING_SECONDS', 8),
        'default_language' => env('MAILPULSE_DEFAULT_LANGUAGE', 'fr'),
        'real_workflows_enabled' => env('MAILPULSE_REAL_WORKFLOWS_ENABLED', false),
        // Activate ONLY after running the workflow-intents migration and
        // validating schedule:run each minute on the cPanel tenant.
        'workflow_intents_outbox_enabled' => env('MAILPULSE_WORKFLOW_INTENTS_OUTBOX_ENABLED', false),
        'test_api_secret' => env('TEST_API_SECRET'),
        'test_notification_email' => env('TEST_NOTIFICATION_EMAIL'),
        'test_notification_phone' => env('TEST_NOTIFICATION_PHONE'),
        'test_notification_phones' => env('TEST_NOTIFICATION_PHONES'),
    ],

    /*
    | WhatsApp (Meta Cloud API) et SMS, lus par WhatsAppService, SmsService et
    | NotificationService. Les défauts sont ceux qu'écrivaient ces classes avec
    | env() avant que la configuration puisse être mise en cache.
    */
    'whatsapp' => [
        'enabled' => env('WHATSAPP_ENABLED', false),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
    ],

    'sms' => [
        'enabled' => env('SMS_ENABLED', false),
        'provider' => env('SMS_PROVIDER', 'orange'),
        'api_key' => env('SMS_API_KEY'),
        'sender_id' => env('SMS_SENDER_ID', 'KLASSCI'),
        'sender_number' => env('SMS_SENDER_NUMBER', ''),
    ],

    'orange' => [
        'client_id' => env('ORANGE_CLIENT_ID'),
        'client_secret' => env('ORANGE_CLIENT_SECRET'),
    ],

];
