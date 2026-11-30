<?php
declare(strict_types=1);

function starteDatenbank(array $config): PDO
{
    $datenbank = $config['datenbank'];
    // PDO öffnet die Verbindung. Bei einem Datenbankfehler löst PHP eine Exception aus.
    $db = new PDO(
        $datenbank['dsn'],
        $datenbank['benutzer'],
        $datenbank['passwort'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    // Mitarbeiterdaten aus dem Fall von Tag 04. Die ID ist eindeutig.
    // Der optionale Fremdschlüssel vorgesetzter_id verweist zurück auf dieselbe Tabelle.
    // ON DELETE RESTRICT schützt die referenzierte Zeile, solange ein Verweis auf sie besteht.
    $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS mitarbeiter (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            mitarbeiter_nummer VARCHAR(20) NOT NULL UNIQUE,
            vorname VARCHAR(50) NOT NULL,
            nachname VARCHAR(50) NOT NULL,
            abteilung VARCHAR(50) NOT NULL,
            eintritts_datum DATE NOT NULL,
            vorgesetzter_id INT UNSIGNED NULL,
            austritts_datum DATE NULL,
            gehalt DECIMAL(10,2) NULL,
            stundenlohn DECIMAL(7,2) NULL,
            wochenstunden SMALLINT UNSIGNED NULL,
            ist_geloescht BOOLEAN NOT NULL DEFAULT FALSE,
            CONSTRAINT fk_mitarbeiter_vorgesetzter
                FOREIGN KEY (vorgesetzter_id) REFERENCES mitarbeiter (id)
                ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL
    );

    // Ältere Docker-Volumes erhalten die neuen Spalten. Bestehende Zeilen bleiben erhalten.
    $spalten = $db->query(<<<'SQL'
        SHOW COLUMNS FROM mitarbeiter
        WHERE Field IN ('austritts_datum', 'gehalt', 'stundenlohn',
                        'wochenstunden', 'ist_geloescht')
        SQL
    )->fetchAll();
    if (count($spalten) !== 5) {
        // Das Umbenennen übernimmt auch bereits gesetzte Löschmarkierungen.
        $db->exec(<<<'SQL'
            ALTER TABLE mitarbeiter
                CHANGE COLUMN IF EXISTS ist_gelaescht ist_geloescht
                    BOOLEAN NOT NULL DEFAULT FALSE
            SQL
        );
        $db->exec(<<<'SQL'
            ALTER TABLE mitarbeiter
                ADD COLUMN IF NOT EXISTS austritts_datum DATE NULL,
                ADD COLUMN IF NOT EXISTS gehalt DECIMAL(10,2) NULL,
                ADD COLUMN IF NOT EXISTS stundenlohn DECIMAL(7,2) NULL,
                ADD COLUMN IF NOT EXISTS wochenstunden SMALLINT UNSIGNED NULL,
                ADD COLUMN IF NOT EXISTS ist_geloescht BOOLEAN NOT NULL DEFAULT FALSE
            SQL
        );
    }

    // Das Konto braucht einen verknüpften Mitarbeitereintrag (NOT NULL und FOREIGN KEY).
    // UNIQUE auf mitarbeiter_id erlaubt höchstens ein Konto pro Mitarbeiter.
    $db->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS mitarbeiter_konto (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            mitarbeiter_id INT UNSIGNED NOT NULL UNIQUE,
            benutzername VARCHAR(60) NOT NULL UNIQUE,
            passwort_hash VARCHAR(255) NOT NULL,
            CONSTRAINT fk_konto_mitarbeiter
                FOREIGN KEY (mitarbeiter_id) REFERENCES mitarbeiter (id)
                ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        SQL
    );

    $anzahl = (int) $db->query(<<<'SQL'
        SELECT COUNT(*) FROM mitarbeiter
        WHERE mitarbeiter_nummer IN ('MA-001', 'MA-002', 'MA-003', 'MA-004', 'MA-005')
        SQL
    )->fetchColumn();
    if ($anzahl !== 5) {
        legeBeispieldatenAn($db);
    }

    // Ein vorhandenes Konto behält seine Verknüpfung und sein Passwort.
    if ($db->query('SELECT 1 FROM mitarbeiter_konto LIMIT 1')->fetchColumn() === false) {
        legeDemokontoAn($db, $config['startpasswort']);
    }

    return $db;
}

function legeBeispieldatenAn(PDO $db): void
{
    // Vorgesetzte stehen vor den Personen, die auf sie verweisen.
    // Sarah ist im Ausgangsbestand bereits als gelöscht markiert.
    $beispiele = [
        ['MA-001', 'Max', 'Mustermann-Schulz', 'IT-Strategie', '2023-01-01',
         null, '6500.00', null, null, 0, null],
        ['MA-002', 'Erika', 'Schmidt', 'Personalwesen', '2023-02-15',
         '2026-12-31', '4800.00', null, null, 0, 'MA-001'],
        ['MA-003', 'Alex', 'Meyer', 'IT-Support', '2023-05-01',
         null, null, '30.00', 40, 0, 'MA-001'],
        ['MA-004', 'Sarah', 'König', 'Marketing', '2023-08-10',
         null, '4500.00', null, null, 1, null],
        ['MA-005', 'Thomas', 'Bauer', 'Marketing', '2023-11-20',
         null, null, '24.50', 35, 0, 'MA-003'],
    ];

    // Bei einer vorhandenen Nummer bleiben die Daten bestehen. Wir lesen nur ihre ID aus.
    $einfuegen = $db->prepare(<<<'SQL'
        INSERT INTO mitarbeiter (
            mitarbeiter_nummer, vorname, nachname, abteilung, eintritts_datum,
            austritts_datum, gehalt, stundenlohn, wochenstunden, ist_geloescht,
            vorgesetzter_id
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)
        SQL
    );

    $db->beginTransaction();
    try {
        $ids = [];
        foreach ($beispiele as $daten) {
            $vorgesetzter = array_pop($daten);
            $einfuegen->execute([...$daten, $vorgesetzter === null ? null : $ids[$vorgesetzter]]);
            $ids[$daten[0]] = (int) $db->lastInsertId();
        }
        $db->commit();
    } catch (PDOException $fehler) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $fehler;
    }
}

function legeDemokontoAn(PDO $db, string $passwort): void
{
    // PASSWORD_DEFAULT verwendet in PHP 8.4 bcrypt.
    if (strlen($passwort) < 12 || strlen($passwort) > 72 || str_contains($passwort, "\0")) {
        throw new InvalidArgumentException(
            'MITARBEITER_START_PASSWORT muss 12 bis 72 Bytes lang sein.'
        );
    }

    // Ein Hash ist ein Prüfwert für das Passwort. Gespeichert wird nur dieser Wert.
    $hash = password_hash($passwort, PASSWORD_DEFAULT);
    // Bei einer frischen Einrichtung gehört das Konto zum aktiven Beispiel Alex Meyer.
    $konto = $db->prepare(<<<'SQL'
        INSERT INTO mitarbeiter_konto (mitarbeiter_id, benutzername, passwort_hash)
        SELECT id, 'demo', ? FROM mitarbeiter
        WHERE mitarbeiter_nummer = 'MA-003' AND ist_geloescht = FALSE
        ON DUPLICATE KEY UPDATE id = mitarbeiter_konto.id
        SQL
    );
    $konto->execute([$hash]);
}
