<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    /* WhatsApp Business : « log » en local et dans les tests (rien n'est envoyé), « meta » en production. */
    /*
     * Site vitrine de l'École : prévenu (message signé) dès qu'une équipe, un programme, un membre ou un doctorant change.
     */
    'site_vitrine' => [
        'url' => env('SITE_VITRINE_URL'),
    ],

    /*
    | Cloudflare Turnstile (anti-robot des formulaires publics). Inactif tant que les deux clés ne sont pas renseignées.
    */
    'turnstile' => [
        'cle_site' => env('TURNSTILE_CLE_SITE'),
        'cle_secrete' => env('TURNSTILE_CLE_SECRETE'),
        'hotes' => array_filter(array_map('trim', explode(',', (string) env('TURNSTILE_HOTES', '')))),
        'si_indisponible' => env('TURNSTILE_SI_INDISPONIBLE', 'accepter'),
        /* Connexion : vérification demandée seulement après ce nombre d'échecs pour un même identifiant (15 min), 0 = toujours */
        'connexion_apres_echecs' => (int) env('TURNSTILE_CONNEXION_APRES_ECHECS', 3),
        /* ... par adresse IP, plus haut : un campus partage la même adresse */
        'connexion_apres_echecs_ip' => (int) env('TURNSTILE_CONNEXION_APRES_ECHECS_IP', 10),
        /* ... ou pour tout le monde quand le site entier reçoit ce nombre d'échecs en 10 min (attaque répartie) */
        'connexion_alerte_globale' => (int) env('TURNSTILE_CONNEXION_ALERTE_GLOBALE', 30),
    ],

    /*
    | SMS : « log » en local et dans les tests (rien n'est envoyé), « mapi » en production (https://mapi.mg).
    | La clé (msk_...) reste dans le .env du serveur : elle permet de dépenser les SMS du compte.
    */
    'sms' => [
        'pilote' => env('SMS_PILOTE', 'log'),
        'cle' => env('MAPI_CLE'),
        'url' => env('MAPI_URL', 'https://messaging.mapi.mg/api'),
    ],

    'whatsapp' => [
        'pilote' => env('WHATSAPP_PILOTE', 'log'),
        'jeton' => env('WHATSAPP_JETON'),
        'numero_id' => env('WHATSAPP_NUMERO_ID'),
        'version' => env('WHATSAPP_VERSION', 'v21.0'),
        'langue' => env('WHATSAPP_LANGUE', 'fr'),
        'modele_code' => env('WHATSAPP_MODELE_CODE', 'code_verification'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
