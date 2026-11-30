<?php
declare(strict_types=1);

// Dieses Array sammelt die Werte aus dem Abschnitt environment im Stack.
// Der Datenbankdienst heißt db. ?: verwendet den Ersatzwert, wenn die Variable leer ist.
return [
    'datenbank' => [
        'dsn' => sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            getenv('DB_HOST') ?: 'db',
            getenv('DB_PORT') ?: '3306',
            getenv('DB_NAME') ?: 'mitarbeiter_login'
        ),
        'benutzer' => getenv('DB_USER') ?: 'login_app',
        'passwort' => (string) getenv('DB_PASSWORD'),
    ],
    // Das Startpasswort wird bei der Anlage des Demokontos gebraucht.
    'startpasswort' => (string) getenv('LOGIN_START_PASSWORT'),
];
