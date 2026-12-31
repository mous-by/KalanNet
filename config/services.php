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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Support de Computer Service Barry (CSB) : les utilisateurs ouvrent et suivent leurs tickets depuis KalanNet.
    // Jeton créé dans l'administration du site CSB (Tickets → Applications connectées). Vides = menu masqué.
    'csb_support' => [
        'url' => env('CSB_SUPPORT_URL'),
        'token' => env('CSB_SUPPORT_TOKEN'),
    ],

    // WhatsApp aux parents (élève absent à un appel d'épreuve). WHATSAPP_DRIVER vide = désactivé.
    //  - meta : API WhatsApp Business de Meta (Cloud API). Message à partir d'un modèle approuvé par Meta, 5 variables :
    //    {{1}} élève, {{2}} statut, {{3}} appel, {{4}} date, {{5}} école.
    //  - ultramsg : passerelle UltraMsg (texte libre, compte WhatsApp relié par QR code).
    'whatsapp' => [
        'driver' => env('WHATSAPP_DRIVER'),
        'meta' => [
            'token' => env('WHATSAPP_META_TOKEN'),
            'phone_number_id' => env('WHATSAPP_META_PHONE_NUMBER_ID'),
            'template' => env('WHATSAPP_META_TEMPLATE', 'absence_eleve'),
            // Formation modulaire : résultat d'un module (paramètres : apprenant, module, session, résultat, école).
            'template_module' => env('WHATSAPP_META_TEMPLATE_MODULE', 'resultat_module'),
            // Compte d'un enseignant (paramètres : nom, école, identifiant, mot de passe temporaire, lien, heures de validité).
            'template_compte' => env('WHATSAPP_META_TEMPLATE_COMPTE', 'compte_kalannet'),
            'langue' => env('WHATSAPP_META_LANGUE', 'fr'),
            'version' => env('WHATSAPP_META_VERSION', 'v21.0'),
        ],
        'ultramsg' => [
            'instance' => env('WHATSAPP_ULTRAMSG_INSTANCE'),
            'token' => env('WHATSAPP_ULTRAMSG_TOKEN'),
        ],
    ],

    'abonnements' => [
        'orange_money' => [
            'endpoint' => env('ABONNEMENT_ORANGE_MONEY_ENDPOINT'),
            'token' => env('ABONNEMENT_ORANGE_MONEY_TOKEN'),
            'webhook_secret' => env('ABONNEMENT_ORANGE_MONEY_WEBHOOK_SECRET'),
        ],
        'mobile_money' => [
            'endpoint' => env('ABONNEMENT_MOBILE_MONEY_ENDPOINT'),
            'token' => env('ABONNEMENT_MOBILE_MONEY_TOKEN'),
            'webhook_secret' => env('ABONNEMENT_MOBILE_MONEY_WEBHOOK_SECRET'),
        ],
        'mobicash' => [
            'endpoint' => env('ABONNEMENT_MOBICASH_ENDPOINT'),
            'token' => env('ABONNEMENT_MOBICASH_TOKEN'),
            'webhook_secret' => env('ABONNEMENT_MOBICASH_WEBHOOK_SECRET'),
        ],
        'wave' => [
            'endpoint' => env('ABONNEMENT_WAVE_ENDPOINT', 'https://api.wave.com/v1/checkout/sessions'),
            'token' => env('ABONNEMENT_WAVE_API_KEY', env('ABONNEMENT_WAVE_TOKEN')),
            'signing_secret' => env('ABONNEMENT_WAVE_SIGNING_SECRET'),
            'webhook_secret' => env('ABONNEMENT_WAVE_WEBHOOK_SECRET'),
            'aggregated_merchant_id' => env('ABONNEMENT_WAVE_AGGREGATED_MERCHANT_ID'),
        ],
    ],

    'assistant' => [
        'provider' => env('ASSISTANT_PROVIDER', 'gemini'),
        'timeout' => (int) env('ASSISTANT_TIMEOUT', 20),
        'max_history' => (int) env('ASSISTANT_MAX_HISTORY', 8),
        'gemini' => [
            'key' => env('GEMINI_API_KEY'),
            'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
            'endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta'),
        ],
        'groq' => [
            'key' => env('GROQ_API_KEY'),
            'model' => env('GROQ_MODEL', 'llama3-8b-8192'),
            'endpoint' => env('GROQ_ENDPOINT', 'https://api.groq.com/openai/v1/chat/completions'),
        ],
        'openrouter' => [
            'key' => env('OPENROUTER_API_KEY'),
            'model' => env('OPENROUTER_MODEL', 'mistralai/mistral-7b-instruct:free'),
            'endpoint' => env('OPENROUTER_ENDPOINT', 'https://openrouter.ai/api/v1/chat/completions'),
        ],
        'ollama' => [
            'model' => env('OLLAMA_MODEL', 'llama3'),
            'endpoint' => env('OLLAMA_ENDPOINT', 'http://127.0.0.1:11434/api/chat'),
        ],
    ],


    // Notifications sur les appareils (application mobile et site installé), même KalanNet fermé.
    'push' => [
        'actif' => env('PUSH_ACTIF', true),
        // Facultatif : jeton d'accès Expo si la « sécurité renforcée des notifications » est activée chez Expo.
        'expo_access_token' => env('EXPO_PUSH_ACCESS_TOKEN'),
    ],

    // Clés VAPID du Web Push : « php artisan kalannet:push-cles » les crée.
    'webpush' => [
        'public_key' => env('WEBPUSH_PUBLIC_KEY'),
        'private_key' => env('WEBPUSH_PRIVATE_KEY'),
        'subject' => env('WEBPUSH_SUBJECT', env('APP_URL', 'https://kalannet.com')),
    ],

];
